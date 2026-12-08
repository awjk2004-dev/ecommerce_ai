import json
import logging
import os
import re
import secrets
import urllib.error
import urllib.parse
import urllib.request
import uuid
from contextlib import asynccontextmanager
from dataclasses import dataclass
from decimal import Decimal
from io import BytesIO
from pathlib import Path
from typing import Annotated, Any

import bcrypt
import jwt
from fastapi import (
    APIRouter,
    Depends,
    FastAPI,
    File,
    Form,
    HTTPException,
    Query,
    Request,
    UploadFile,
)
from fastapi.exceptions import RequestValidationError
from fastapi.middleware.cors import CORSMiddleware
from fastapi.responses import JSONResponse
from fastapi.security import HTTPAuthorizationCredentials, HTTPBearer
from dotenv import load_dotenv
from fastapi.staticfiles import StaticFiles
from PIL import Image, UnidentifiedImageError
from pydantic import ValidationError
from sqlalchemy import func, or_, select
from sqlalchemy.exc import IntegrityError
from sqlalchemy.orm import Session, selectinload
from starlette.exceptions import HTTPException as StarletteHTTPException
from starlette.status import HTTP_401_UNAUTHORIZED

from .database import ROOT_DIR, create_database, session_dependency
from .models import Base, Order, OrderItem, Product, Review, User
from .schemas import (
    CreateOrderRequest,
    CreateReviewRequest,
    LoginRequest,
    OrderStatusRequest,
    ProductIdRequest,
    RegisterRequest,
)


load_dotenv(ROOT_DIR / ".env")
logger = logging.getLogger(__name__)
API_PREFIX = "/api/v1"
MAX_IMAGE_BYTES = 5 * 1024 * 1024
MAX_UPLOAD_REQUEST_BYTES = 6 * 1024 * 1024
MAX_IMAGE_PIXELS = 25_000_000
JWT_ALGORITHM = "HS256"
JWT_SECRET = os.getenv("JWT_SECRET")
if not JWT_SECRET:
    if os.getenv("APP_ENV", "development").strip().lower() == "production":
        raise RuntimeError("JWT_SECRET must be set in production")
    JWT_SECRET = secrets.token_urlsafe(48)
JWT_EXPIRE_MINUTES = max(1, int(os.getenv("JWT_EXPIRE_MINUTES", "60")))
UPLOAD_DIR = ROOT_DIR / "backend" / "uploads"
UPLOAD_DIR.mkdir(parents=True, exist_ok=True)
bearer_scheme = HTTPBearer(auto_error=False)


@dataclass(frozen=True)
class Settings:
    app_env: str

    @classmethod
    def from_environment(cls) -> "Settings":
        return cls(app_env=os.getenv("APP_ENV", "development").strip().lower())

    @property
    def demo_payments_enabled(self) -> bool:
        if self.app_env == "production":
            return False
        explicit = os.getenv("ENABLE_DEMO_PAYMENTS", "").strip().lower()
        if explicit in {"0", "false", "no", "off"}:
            return False
        if self.app_env in {"local", "development"}:
            return True
        return self.app_env == "demo" and explicit in {"1", "true", "yes", "on"}


SAMPLE_PRODUCTS = [
    {
        "name": "هاتف ذكي Galaxy S23",
        "description": "هاتف بشاشة 6.8 بوصة، كاميرا 200 ميجابكسل، معالج قوي، بطارية 5000 مللي",
        "price": Decimal("2999.99"),
        "quantity": 15,
        "image_url": "/assets/uploads/galaxy.jpg",
    },
    {
        "name": "آيفون 15 Pro",
        "description": "هاتف بشاشة 6.1 بوصة، كاميرا 48 ميجابكسل، شريحة A17 Pro، تصاميم جديدة",
        "price": Decimal("4999.99"),
        "quantity": 10,
        "image_url": "/assets/uploads/iphone.jpg",
    },
    {
        "name": "ساعة ذكية Apple Watch",
        "description": "ساعة بميزات صحية، تتبع النوم، GPS، مقاومة للماء",
        "price": Decimal("1499.99"),
        "quantity": 20,
        "image_url": "/assets/uploads/watch.jpg",
    },
    {
        "name": "سماعة لاسلكية Sony",
        "description": "سماعة بتقنية إلغاء الضوضاء، عمر بطارية 30 ساعة، صوت عالي الجودة",
        "price": Decimal("899.99"),
        "quantity": 25,
        "image_url": "/assets/uploads/headphone.jpg",
    },
    {
        "name": "لابتوب Dell XPS",
        "description": "لابتوب بشاشة 15 بوصة، معالج i7، رام 16 جيجا، تخزين 512 SSD",
        "price": Decimal("5999.99"),
        "quantity": 8,
        "image_url": "/assets/uploads/laptop.jpg",
    },
    {
        "name": "تابلت Samsung Tab",
        "description": "تابلت بشاشة 10.5 بوصة، قلم S-Pen، بطارية تدوم طويلاً",
        "price": Decimal("1299.99"),
        "quantity": 12,
        "image_url": "/assets/uploads/tablet.jpg",
    },
    {
        "name": "كاميرا Canon EOS",
        "description": "كاميرا احترافية بدقة 32 ميجابكسل، تصوير 4K، عدسة قابلة للتبديل",
        "price": Decimal("3999.99"),
        "quantity": 5,
        "image_url": "/assets/uploads/camera.jpg",
    },
    {
        "name": "سماعة أذن AirPods",
        "description": "سماعة لاسلكية، مقاومة للعرق، عمر بطارية 24 ساعة",
        "price": Decimal("749.99"),
        "quantity": 30,
        "image_url": "/assets/uploads/airpods.jpg",
    },
]


def _safe_error_code(status_code: int) -> str:
    return {
        400: "bad_request",
        401: "unauthorized",
        403: "forbidden",
        404: "not_found",
        409: "conflict",
        413: "payload_too_large",
        422: "validation_error",
        503: "service_unavailable",
    }.get(status_code, "request_failed" if status_code < 500 else "server_error")


def _product_dict(product: Product, average_rating: float | None = None) -> dict[str, Any]:
    result = {
        "id": product.id,
        "name": product.name,
        "description": product.description,
        "price": float(product.price),
        "quantity": product.quantity,
        "stock": product.quantity,
        "image_url": product.image_url,
        "image": product.image_url,
        "created_at": product.created_at.isoformat() if product.created_at else None,
    }
    if average_rating is not None:
        result["average_rating"] = round(average_rating, 2)
    return result


def _review_dict(review: Review) -> dict[str, Any]:
    return {
        "id": review.id,
        "user_id": review.user_id,
        "name": review.user.name if review.user else None,
        "rating": review.rating,
        "comment": review.comment,
        "sentiment": review.sentiment,
        "created_at": review.created_at.isoformat() if review.created_at else None,
    }


def _order_dict(order: Order) -> dict[str, Any]:
    return {
        "id": order.id,
        "user_id": order.user_id,
        "total_amount": float(order.total_amount),
        "status": order.status,
        "payment_status": order.payment_status,
        "payment_method": "demo" if order.payment_status == "demo_paid" else None,
        "created_at": order.created_at.isoformat() if order.created_at else None,
        "items": [
            {
                "id": item.id,
                "product_id": item.product_id,
                "product_name": item.product_name,
                "quantity": item.quantity,
                "unit_price": float(item.unit_price),
                "subtotal": float(item.unit_price * item.quantity),
            }
            for item in order.items
        ],
    }


def _seed_products(db: Session) -> None:
    existing = set(db.scalars(select(Product.name)).all())
    for data in SAMPLE_PRODUCTS:
        if data["name"] not in existing:
            db.add(Product(**data))
    db.commit()


def _bootstrap_admin(db: Session) -> None:
    email = os.getenv("BOOTSTRAP_ADMIN_EMAIL")
    password = os.getenv("BOOTSTRAP_ADMIN_PASSWORD")
    if not email and not password:
        return
    if not email or not password:
        raise RuntimeError(
            "Both BOOTSTRAP_ADMIN_EMAIL and BOOTSTRAP_ADMIN_PASSWORD are required"
        )
    email = email.strip().lower()
    if not re.fullmatch(r"[^@\s]+@[^@\s]+\.[^@\s]+", email):
        raise RuntimeError("BOOTSTRAP_ADMIN_EMAIL must be a valid email address")
    if len(password) < 12 or len(password.encode("utf-8")) > 72:
        raise RuntimeError(
            "BOOTSTRAP_ADMIN_PASSWORD must be at least 12 characters and at most 72 UTF-8 bytes"
        )

    existing = db.scalar(select(User).where(User.email == email))
    if existing:
        if existing.role != "admin":
            raise RuntimeError("Bootstrap admin email already belongs to a non-admin account")
        return
    db.add(
        User(
            name=os.getenv("BOOTSTRAP_ADMIN_NAME", "Administrator")[:100],
            email=email,
            password_hash=_hash_password(password),
            role="admin",
        )
    )
    db.commit()


def _hash_password(password: str) -> str:
    return bcrypt.hashpw(password.encode("utf-8"), bcrypt.gensalt(rounds=12)).decode("ascii")


def _verify_password(password: str, password_hash: str) -> bool:
    try:
        return bcrypt.checkpw(password.encode("utf-8"), password_hash.encode("ascii"))
    except (ValueError, TypeError, UnicodeEncodeError):
        return False


def _issue_token(user: User) -> str:
    from datetime import datetime, timedelta, timezone

    now = datetime.now(timezone.utc)
    claims = {
        "sub": str(user.id),
        "iat": now,
        "exp": now + timedelta(minutes=JWT_EXPIRE_MINUTES),
    }
    return jwt.encode(claims, JWT_SECRET, algorithm=JWT_ALGORITHM)


def _user_dict(user: User) -> dict[str, Any]:
    return {"id": user.id, "name": user.name, "email": user.email, "role": user.role}


def _gemini_generate(prompt: str, timeout: float = 10.0) -> str:
    api_key = os.getenv("GEMINI_API_KEY")
    if not api_key or api_key.lower().startswith("your_"):
        raise RuntimeError("Gemini is not configured")
    endpoint = (
        "https://generativelanguage.googleapis.com/v1beta/models/"
        "gemini-1.5-flash:generateContent?"
        + urllib.parse.urlencode({"key": api_key})
    )
    body = json.dumps(
        {"contents": [{"parts": [{"text": prompt}]}]},
        ensure_ascii=False,
    ).encode("utf-8")
    request = urllib.request.Request(
        endpoint, data=body, headers={"Content-Type": "application/json"}, method="POST"
    )
    with urllib.request.urlopen(request, timeout=timeout) as response:
        payload = json.loads(response.read(256 * 1024))
    return payload["candidates"][0]["content"]["parts"][0]["text"].strip()


def _review_sentiment(comment: str) -> str:
    if not os.getenv("GEMINI_API_KEY"):
        return "neutral"
    try:
        result = _gemini_generate(
            "Classify the sentiment of this product review. Reply with exactly one "
            "word: positive, neutral, or negative.\n\nReview:\n" + comment,
            timeout=5.0,
        ).lower()
        return result if result in {"positive", "neutral", "negative"} else "neutral"
    except (OSError, ValueError, KeyError, RuntimeError, urllib.error.URLError):
        return "neutral"


def _demo_payment_is_enabled() -> bool:
    return Settings.from_environment().demo_payments_enabled


def _save_validated_image(contents: bytes) -> str:
    if not contents:
        raise HTTPException(status_code=400, detail="Uploaded image is empty")
    if len(contents) > MAX_IMAGE_BYTES:
        raise HTTPException(status_code=413, detail="Image exceeds the 5 MB limit")

    try:
        with Image.open(BytesIO(contents)) as image:
            image_format = image.format
            width, height = image.size
            if image_format not in {"JPEG", "PNG", "WEBP"}:
                raise HTTPException(status_code=400, detail="Only JPEG, PNG, and WebP images are allowed")
            if width < 1 or height < 1 or width * height > MAX_IMAGE_PIXELS:
                raise HTTPException(status_code=400, detail="Image dimensions are not allowed")
            image.verify()
    except HTTPException:
        raise
    except (UnidentifiedImageError, OSError, Image.DecompressionBombError, Image.DecompressionBombWarning):
        raise HTTPException(status_code=400, detail="Uploaded file is not a valid image") from None

    extension = {"JPEG": "jpg", "PNG": "png", "WEBP": "webp"}[image_format]
    filename = f"{uuid.uuid4().hex}.{extension}"
    (UPLOAD_DIR / filename).write_bytes(contents)
    return f"/uploads/{filename}"


async def _read_image(image: UploadFile | None) -> str | None:
    if image is None:
        return None
    contents = await image.read(MAX_IMAGE_BYTES + 1)
    await image.close()
    return _save_validated_image(contents)


def _remove_uploaded_image(image_url: str | None) -> None:
    if not image_url or not image_url.startswith("/uploads/"):
        return
    filename = image_url.removeprefix("/uploads/")
    if not re.fullmatch(r"[a-f0-9]{32}\.(?:jpg|png|webp)", filename):
        return
    (UPLOAD_DIR / filename).unlink(missing_ok=True)


class _UploadTooLarge(Exception):
    pass


class UploadSizeLimitMiddleware:
    def __init__(self, app):
        self.app = app

    async def __call__(self, scope, receive, send):
        if scope["type"] != "http" or not (
            (scope["method"] == "POST" and scope["path"] == f"{API_PREFIX}/admin/products")
            or (
                scope["method"] == "PUT"
                and re.fullmatch(rf"{API_PREFIX}/admin/products/\d+", scope["path"])
            )
        ):
            await self.app(scope, receive, send)
            return

        headers = dict(scope.get("headers", []))
        try:
            content_length = int(headers.get(b"content-length", b"0"))
        except ValueError:
            content_length = 0
        if content_length > MAX_UPLOAD_REQUEST_BYTES:
            response = JSONResponse(
                status_code=413,
                content={
                    "error": {
                        "code": "payload_too_large",
                        "message": "Upload request exceeds the 6 MB limit",
                    }
                },
            )
            await response(scope, receive, send)
            return

        consumed = 0
        response_started = False

        async def limited_receive():
            nonlocal consumed
            message = await receive()
            if message["type"] == "http.request":
                consumed += len(message.get("body", b""))
                if consumed > MAX_UPLOAD_REQUEST_BYTES:
                    raise _UploadTooLarge
            return message

        async def tracked_send(message):
            nonlocal response_started
            if message["type"] == "http.response.start":
                response_started = True
            await send(message)

        try:
            await self.app(scope, limited_receive, tracked_send)
        except _UploadTooLarge:
            if response_started:
                raise
            response = JSONResponse(
                status_code=413,
                content={
                    "error": {
                        "code": "payload_too_large",
                        "message": "Upload request exceeds the 6 MB limit",
                    }
                },
            )
            await response(scope, receive, send)


def create_app(database_url: str | None = None) -> FastAPI:
    engine, session_factory = create_database(database_url)
    get_db = session_dependency(session_factory)

    @asynccontextmanager
    async def lifespan(_app: FastAPI):
        Base.metadata.create_all(bind=engine)
        with session_factory() as db:
            _seed_products(db)
            _bootstrap_admin(db)
        try:
            yield
        finally:
            engine.dispose()

    app = FastAPI(
        title="Ecommerce AI API",
        version="1.0.0",
        description="Product catalog, authentication, orders, reviews, and administration API.",
        docs_url="/docs",
        redoc_url="/redoc",
        openapi_url="/openapi.json",
        lifespan=lifespan,
    )
    app.state.engine = engine
    app.state.session_factory = session_factory
    app.state.settings = Settings.from_environment()
    app.add_middleware(
        CORSMiddleware,
        allow_origins=[
            origin.strip()
            for origin in os.getenv(
                "CORS_ORIGINS", "http://localhost:3000,http://localhost:5173"
            ).split(",")
            if origin.strip()
        ],
        allow_credentials=True,
        allow_methods=["*"],
        allow_headers=["*"],
    )
    app.add_middleware(UploadSizeLimitMiddleware)

    @app.exception_handler(StarletteHTTPException)
    async def http_error_handler(
        _request: Request, exc: StarletteHTTPException
    ) -> JSONResponse:
        message = exc.detail if isinstance(exc.detail, str) else "Request failed"
        return JSONResponse(
            status_code=exc.status_code,
            content={
                "error": {
                    "code": _safe_error_code(exc.status_code),
                    "message": message,
                }
            },
            headers=exc.headers,
        )

    @app.exception_handler(Exception)
    async def unexpected_error_handler(_request: Request, _exc: Exception) -> JSONResponse:
        logger.exception("Unhandled API error")
        return JSONResponse(
            status_code=500,
            content={"error": {"code": "server_error", "message": "An unexpected error occurred"}},
        )

    @app.exception_handler(ValidationError)
    async def pydantic_error_handler(_request: Request, _exc: ValidationError) -> JSONResponse:
        return JSONResponse(
            status_code=422,
            content={
                "error": {
                    "code": "validation_error",
                    "message": "Request validation failed",
                }
            },
        )

    @app.exception_handler(RequestValidationError)
    async def request_validation_error_handler(
        _request: Request, _exc: RequestValidationError
    ) -> JSONResponse:
        return JSONResponse(
            status_code=422,
            content={
                "error": {
                    "code": "validation_error",
                    "message": "Request validation failed",
                }
            },
        )

    api = APIRouter(prefix=API_PREFIX)

    def current_user(
        credentials: Annotated[
            HTTPAuthorizationCredentials | None, Depends(bearer_scheme)
        ],
        db: Session = Depends(get_db),
    ) -> User:
        if credentials is None or credentials.scheme.lower() != "bearer":
            raise HTTPException(
                status_code=HTTP_401_UNAUTHORIZED,
                detail="Authentication required",
                headers={"WWW-Authenticate": "Bearer"},
            )
        try:
            claims = jwt.decode(
                credentials.credentials, JWT_SECRET, algorithms=[JWT_ALGORITHM]
            )
            user_id = int(claims["sub"])
        except (jwt.InvalidTokenError, KeyError, TypeError, ValueError):
            raise HTTPException(
                status_code=HTTP_401_UNAUTHORIZED,
                detail="Invalid or expired access token",
                headers={"WWW-Authenticate": "Bearer"},
            ) from None
        user = db.get(User, user_id)
        if user is None:
            raise HTTPException(
                status_code=HTTP_401_UNAUTHORIZED,
                detail="Invalid or expired access token",
                headers={"WWW-Authenticate": "Bearer"},
            )
        return user

    def admin_user(user: User = Depends(current_user)) -> User:
        if user.role != "admin":
            raise HTTPException(status_code=403, detail="Administrator access required")
        return user

    @api.get("/health")
    def api_health(db: Session = Depends(get_db)) -> dict[str, str]:
        try:
            db.execute(select(1))
        except Exception:
            raise HTTPException(status_code=503, detail="Database unavailable") from None
        return {"status": "ok", "database": "ok"}

    @api.get("/config")
    def public_config() -> dict[str, bool]:
        return {"demo_payment_enabled": Settings.from_environment().demo_payments_enabled}

    @api.get("/products")
    def list_products(
        q: str | None = Query(None, max_length=200),
        sort: str = Query("newest", pattern="^(newest|price_asc|price_desc|name_asc|name_desc)$"),
        min_price: Decimal | None = Query(None, ge=0),
        max_price: Decimal | None = Query(None, ge=0),
        stock: bool | None = None,
        limit: int = Query(100, ge=1, le=100),
        offset: int = Query(0, ge=0),
        db: Session = Depends(get_db),
    ) -> dict[str, Any]:
        if min_price is not None and max_price is not None and min_price > max_price:
            raise HTTPException(status_code=422, detail="min_price cannot exceed max_price")
        query = select(Product)
        if q and q.strip():
            term = f"%{q.strip()}%"
            query = query.where(or_(Product.name.ilike(term), Product.description.ilike(term)))
        if min_price is not None:
            query = query.where(Product.price >= min_price)
        if max_price is not None:
            query = query.where(Product.price <= max_price)
        if stock is True:
            query = query.where(Product.quantity > 0)
        elif stock is False:
            query = query.where(Product.quantity == 0)

        total = db.scalar(select(func.count()).select_from(query.subquery())) or 0
        sort_columns = {
            "newest": (Product.created_at.desc(), Product.id.desc()),
            "price_asc": (Product.price.asc(), Product.id.asc()),
            "price_desc": (Product.price.desc(), Product.id.desc()),
            "name_asc": (Product.name.asc(),),
            "name_desc": (Product.name.desc(),),
        }
        products = db.scalars(
            query.order_by(*sort_columns[sort]).offset(offset).limit(limit)
        ).all()
        return {"items": [_product_dict(product) for product in products], "total": total}

    @api.get("/products/{product_id}")
    def get_product(product_id: int, db: Session = Depends(get_db)) -> dict[str, Any]:
        product = db.scalar(
            select(Product)
            .options(selectinload(Product.reviews).selectinload(Review.user))
            .where(Product.id == product_id)
        )
        if product is None:
            raise HTTPException(status_code=404, detail="Product not found")
        average = (
            db.scalar(select(func.avg(Review.rating)).where(Review.product_id == product_id))
            or 0
        )
        result = _product_dict(product, float(average))
        result["reviews"] = [_review_dict(review) for review in product.reviews]
        result["review_count"] = len(product.reviews)
        return result

    @api.post("/auth/register", status_code=201)
    def register(payload: RegisterRequest, db: Session = Depends(get_db)) -> dict[str, Any]:
        if db.scalar(select(User.id).where(User.email == payload.email)):
            raise HTTPException(status_code=409, detail="Email is already registered")
        user = User(
            name=payload.name,
            email=payload.email,
            password_hash=_hash_password(payload.password),
            role="customer",
        )
        db.add(user)
        try:
            db.commit()
        except IntegrityError:
            db.rollback()
            raise HTTPException(status_code=409, detail="Email is already registered") from None
        db.refresh(user)
        return _user_dict(user)

    @api.post("/auth/login")
    def login(payload: LoginRequest, db: Session = Depends(get_db)) -> dict[str, Any]:
        user = db.scalar(select(User).where(User.email == payload.email))
        if user is None or not _verify_password(payload.password, user.password_hash):
            raise HTTPException(status_code=401, detail="Email or password is incorrect")
        return {
            "access_token": _issue_token(user),
            "token_type": "bearer",
            "user": _user_dict(user),
        }

    @api.get("/auth/me")
    def get_me(user: User = Depends(current_user)) -> dict[str, Any]:
        return _user_dict(user)

    @api.get("/orders")
    def list_my_orders(
        user: User = Depends(current_user), db: Session = Depends(get_db)
    ) -> list[dict[str, Any]]:
        orders = db.scalars(
            select(Order)
            .options(selectinload(Order.items))
            .where(Order.user_id == user.id)
            .order_by(Order.created_at.desc(), Order.id.desc())
        ).all()
        return [_order_dict(order) for order in orders]

    @api.post("/orders", status_code=201)
    def create_order(
        payload: CreateOrderRequest,
        user: User = Depends(current_user),
        db: Session = Depends(get_db),
    ) -> dict[str, Any]:
        quantities: dict[int, int] = {}
        for line in payload.items:
            quantities[line.product_id] = quantities.get(line.product_id, 0) + line.quantity

        products = db.scalars(
            select(Product)
            .where(Product.id.in_(sorted(quantities)))
            .order_by(Product.id)
            .with_for_update()
        ).all()
        by_id = {product.id: product for product in products}
        missing_ids = set(quantities) - set(by_id)
        if missing_ids:
            raise HTTPException(status_code=404, detail="One or more products were not found")

        total = Decimal("0.00")
        order_items = []
        for product_id, quantity in quantities.items():
            product = by_id[product_id]
            if product.quantity < quantity:
                raise HTTPException(
                    status_code=409,
                    detail=f"Insufficient stock for product {product_id}",
                )
            total += product.price * quantity
            order_items.append(
                OrderItem(
                    product_id=product.id,
                    product_name=product.name,
                    quantity=quantity,
                    unit_price=product.price,
                )
            )
        order = Order(
            user_id=user.id,
            total_amount=total,
            status="pending",
            payment_status="unpaid",
            items=order_items,
        )
        db.add(order)
        db.commit()
        db.refresh(order)
        return _order_dict(order)

    @api.post("/orders/{order_id}/demo-payment")
    def demo_payment(
        order_id: int,
        user: User = Depends(current_user),
        db: Session = Depends(get_db),
    ) -> dict[str, Any]:
        if not _demo_payment_is_enabled():
            raise HTTPException(
                status_code=503,
                detail="Demo payments are disabled; no real payment provider is configured",
            )
        order = db.scalar(
            select(Order)
            .options(selectinload(Order.items))
            .where(Order.id == order_id)
            .with_for_update()
        )
        if order is None:
            raise HTTPException(status_code=404, detail="Order not found")
        if order.user_id != user.id and user.role != "admin":
            raise HTTPException(status_code=403, detail="You cannot pay for this order")
        if order.payment_status == "demo_paid" and order.inventory_committed:
            return {
                "order": _order_dict(order),
                "payment_notice": "Demo payment recorded; no real payment was processed.",
            }
        product_ids = [item.product_id for item in order.items if item.product_id is not None]
        products = db.scalars(
            select(Product)
            .where(Product.id.in_(sorted(set(product_ids))))
            .order_by(Product.id)
            .with_for_update()
        ).all()
        by_id = {product.id: product for product in products}
        unavailable = [
            item
            for item in order.items
            if item.product_id is None or item.product_id not in by_id
        ]
        if unavailable:
            raise HTTPException(
                status_code=409,
                detail="One or more ordered products are no longer available",
            )
        for item in order.items:
            product = by_id[item.product_id]
            if product.quantity < item.quantity:
                raise HTTPException(
                    status_code=409,
                    detail=f"Insufficient stock for product {product.id}",
                )
        for item in order.items:
            by_id[item.product_id].quantity -= item.quantity
        order.payment_status = "demo_paid"
        order.status = "processing"
        order.inventory_committed = True
        db.commit()
        db.refresh(order)
        return {
            "order": _order_dict(order),
            "payment_notice": "Demo payment recorded; no real payment was processed.",
        }

    @api.post("/products/{product_id}/reviews", status_code=201)
    def create_review(
        product_id: int,
        payload: CreateReviewRequest,
        user: User = Depends(current_user),
        db: Session = Depends(get_db),
    ) -> dict[str, Any]:
        if db.get(Product, product_id) is None:
            raise HTTPException(status_code=404, detail="Product not found")
        review = Review(
            user_id=user.id,
            product_id=product_id,
            rating=payload.rating,
            comment=payload.comment,
            sentiment=_review_sentiment(payload.comment),
        )
        db.add(review)
        try:
            db.commit()
        except IntegrityError:
            db.rollback()
            raise HTTPException(
                status_code=409, detail="You have already reviewed this product"
            ) from None
        db.refresh(review)
        review.user = user
        return _review_dict(review)

    @api.get("/admin/summary")
    def admin_summary(
        _user: User = Depends(admin_user), db: Session = Depends(get_db)
    ) -> dict[str, Any]:
        order_count = db.scalar(select(func.count(Order.id))) or 0
        revenue = db.scalar(
            select(func.coalesce(func.sum(Order.total_amount), 0)).where(
                Order.payment_status == "demo_paid"
            )
        )
        return {
            "products": db.scalar(select(func.count(Product.id))) or 0,
            "users": db.scalar(select(func.count(User.id))) or 0,
            "orders": order_count,
            "demo_revenue": float(revenue or 0),
            "demo_revenue_notice": "Demo payments are not real revenue.",
            "pending_orders": db.scalar(
                select(func.count(Order.id)).where(Order.status == "pending")
            )
            or 0,
            "low_stock_products": db.scalar(
                select(func.count(Product.id)).where(Product.quantity <= 5)
            )
            or 0,
        }

    @api.get("/admin/orders")
    def admin_orders(
        _user: User = Depends(admin_user),
        db: Session = Depends(get_db),
        limit: int = Query(100, ge=1, le=100),
        offset: int = Query(0, ge=0),
    ) -> dict[str, Any]:
        total = db.scalar(select(func.count(Order.id))) or 0
        orders = db.scalars(
            select(Order)
            .options(selectinload(Order.items))
            .order_by(Order.created_at.desc(), Order.id.desc())
            .offset(offset)
            .limit(limit)
        ).all()
        return {"items": [_order_dict(order) for order in orders], "total": total}

    @api.patch("/admin/orders/{order_id}")
    def update_order_status(
        order_id: int,
        payload: OrderStatusRequest,
        _user: User = Depends(admin_user),
        db: Session = Depends(get_db),
    ) -> dict[str, Any]:
        order = db.scalar(
            select(Order)
            .options(selectinload(Order.items))
            .where(Order.id == order_id)
            .with_for_update()
        )
        if order is None:
            raise HTTPException(status_code=404, detail="Order not found")
        order.status = payload.status
        db.commit()
        db.refresh(order)
        return _order_dict(order)

    @api.post("/admin/products", status_code=201)
    async def create_product(
        name: Annotated[str, Form(min_length=1, max_length=200)],
        price: Annotated[Decimal, Form(gt=0)],
        description: Annotated[str, Form()] = "",
        quantity: Annotated[int | None, Form(ge=0)] = None,
        stock: Annotated[int | None, Form(ge=0)] = None,
        image: UploadFile | None = File(None),
        _user: User = Depends(admin_user),
        db: Session = Depends(get_db),
    ) -> dict[str, Any]:
        clean_name = name.strip()
        if not clean_name:
            raise HTTPException(status_code=422, detail="Product name is required")
        image_url = await _read_image(image)
        product = Product(
            name=clean_name,
            description=description.strip(),
            price=price,
            quantity=stock if stock is not None else (quantity or 0),
            image_url=image_url,
        )
        db.add(product)
        try:
            db.commit()
        except IntegrityError:
            db.rollback()
            _remove_uploaded_image(image_url)
            raise HTTPException(status_code=409, detail="Product name already exists") from None
        db.refresh(product)
        return _product_dict(product)

    @api.put("/admin/products/{product_id}")
    async def update_product(
        product_id: int,
        name: Annotated[str | None, Form(min_length=1, max_length=200)] = None,
        description: Annotated[str | None, Form()] = None,
        price: Annotated[Decimal | None, Form(gt=0)] = None,
        quantity: Annotated[int | None, Form(ge=0)] = None,
        stock: Annotated[int | None, Form(ge=0)] = None,
        image: UploadFile | None = File(None),
        _user: User = Depends(admin_user),
        db: Session = Depends(get_db),
    ) -> dict[str, Any]:
        product = db.get(Product, product_id)
        if product is None:
            raise HTTPException(status_code=404, detail="Product not found")
        if name is not None:
            if not name.strip():
                raise HTTPException(status_code=422, detail="Product name cannot be empty")
            product.name = name.strip()
        if description is not None:
            product.description = description.strip()
        if price is not None:
            product.price = price
        new_quantity = stock if stock is not None else quantity
        if new_quantity is not None:
            product.quantity = new_quantity
        new_image_url = await _read_image(image)
        old_image_url = product.image_url
        if new_image_url:
            product.image_url = new_image_url
        try:
            db.commit()
        except IntegrityError:
            db.rollback()
            _remove_uploaded_image(new_image_url)
            raise HTTPException(status_code=409, detail="Product name already exists") from None
        if new_image_url:
            _remove_uploaded_image(old_image_url)
        db.refresh(product)
        return _product_dict(product)

    @api.delete("/admin/products/{product_id}")
    def delete_product(
        product_id: int,
        _user: User = Depends(admin_user),
        db: Session = Depends(get_db),
    ) -> dict[str, bool]:
        product = db.get(Product, product_id)
        if product is None:
            raise HTTPException(status_code=404, detail="Product not found")
        image_url = product.image_url
        db.delete(product)
        db.commit()
        _remove_uploaded_image(image_url)
        return {"deleted": True}

    @api.post("/ai/improve-description")
    def improve_description(
        payload: ProductIdRequest,
        _user: User = Depends(admin_user),
        db: Session = Depends(get_db),
    ) -> dict[str, str]:
        product = db.get(Product, payload.product_id)
        if product is None:
            raise HTTPException(status_code=404, detail="Product not found")
        try:
            description = _gemini_generate(
                "Improve this ecommerce product description. Keep it accurate, concise, "
                "and in the same language as the input. Return only the description.\n\n"
                + product.description
            )
        except (OSError, ValueError, KeyError, RuntimeError, urllib.error.URLError):
            raise HTTPException(
                status_code=503, detail="AI description service is unavailable"
            ) from None
        return {"description": description}

    app.include_router(api)
    @app.get("/health")
    def health(db: Session = Depends(get_db)) -> dict[str, str]:
        return api_health(db)

    frontend_dir = ROOT_DIR / "frontend"
    if (frontend_dir / "assets").is_dir():
        app.mount(
            "/assets",
            StaticFiles(directory=str(frontend_dir / "assets"), check_dir=True),
            name="frontend-assets",
        )
    elif (ROOT_DIR / "assets").is_dir():
        app.mount(
            "/assets",
            StaticFiles(directory=str(ROOT_DIR / "assets"), check_dir=True),
            name="legacy-assets",
        )
    app.mount("/uploads", StaticFiles(directory=str(UPLOAD_DIR), check_dir=True), name="uploads")
    if frontend_dir.is_dir():
        app.mount(
            "/",
            StaticFiles(directory=str(frontend_dir), html=True, check_dir=True),
            name="frontend",
        )
    else:
        @app.get("/")
        def root() -> dict[str, str]:
            return {"name": "Ecommerce AI API", "docs": "/docs", "health": "/health"}

    return app


app = create_app()
