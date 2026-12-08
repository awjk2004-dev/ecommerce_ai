from collections.abc import Iterator

import pytest
from fastapi.testclient import TestClient

from backend.app.main import create_app


@pytest.fixture
def client(tmp_path, monkeypatch) -> Iterator[TestClient]:
    monkeypatch.delenv("BOOTSTRAP_ADMIN_EMAIL", raising=False)
    monkeypatch.delenv("BOOTSTRAP_ADMIN_PASSWORD", raising=False)
    monkeypatch.setenv("APP_ENV", "local")
    monkeypatch.delenv("ENABLE_DEMO_PAYMENTS", raising=False)
    app = create_app(f"sqlite:///{tmp_path / 'test.db'}")
    with TestClient(app) as test_client:
        yield test_client


def register_and_login(client: TestClient) -> tuple[dict, str]:
    response = client.post(
        "/api/v1/auth/register",
        json={"name": "Test Customer", "email": "customer@example.com", "password": "StrongPass123"},
    )
    assert response.status_code == 201
    user = response.json()
    login = client.post(
        "/api/v1/auth/login",
        json={"email": "CUSTOMER@example.com", "password": "StrongPass123"},
    )
    assert login.status_code == 200
    return user, login.json()["access_token"]


def test_registration_login_and_me(client: TestClient) -> None:
    user, token = register_and_login(client)
    assert user["role"] == "customer"
    assert user["email"] == "customer@example.com"
    me = client.get("/api/v1/auth/me", headers={"Authorization": f"Bearer {token}"})
    assert me.status_code == 200
    assert me.json()["id"] == user["id"]
    assert client.get("/api/v1/auth/me").status_code == 401
    assert client.post(
        "/api/v1/auth/login",
        json={"email": "customer@example.com", "password": "wrong-password"},
    ).status_code == 401


def test_demo_payment_updates_stock_once_and_is_explicitly_fake(
    client: TestClient, monkeypatch
) -> None:
    _, token = register_and_login(client)
    headers = {"Authorization": f"Bearer {token}"}
    product = client.get("/api/v1/products").json()["items"][0]
    original_stock = product["quantity"]
    order_response = client.post(
        "/api/v1/orders",
        headers=headers,
        json={"items": [{"product_id": product["id"], "quantity": 2}]},
    )
    assert order_response.status_code == 201
    order = order_response.json()
    assert order["payment_status"] == "unpaid"
    assert client.get(f"/api/v1/products/{product['id']}").json()["quantity"] == original_stock

    second_customer = client.post(
        "/api/v1/auth/register",
        json={
            "name": "Other Customer",
            "email": "other@example.com",
            "password": "OtherStrongPass123",
        },
    )
    assert second_customer.status_code == 201
    other_token = client.post(
        "/api/v1/auth/login",
        json={"email": "other@example.com", "password": "OtherStrongPass123"},
    ).json()["access_token"]
    wrong_owner = client.post(
        f"/api/v1/orders/{order['id']}/demo-payment",
        headers={"Authorization": f"Bearer {other_token}"},
    )
    assert wrong_owner.status_code == 403

    monkeypatch.setenv("APP_ENV", "production")
    monkeypatch.setenv("ENABLE_DEMO_PAYMENTS", "true")
    assert client.get("/api/v1/config").json() == {"demo_payment_enabled": False}
    blocked = client.post(f"/api/v1/orders/{order['id']}/demo-payment", headers=headers)
    assert blocked.status_code == 503
    assert client.get(f"/api/v1/products/{product['id']}").json()["quantity"] == original_stock

    monkeypatch.setenv("APP_ENV", "local")
    monkeypatch.setenv("ENABLE_DEMO_PAYMENTS", "true")
    assert client.get("/api/v1/config").json() == {"demo_payment_enabled": True}
    paid = client.post(f"/api/v1/orders/{order['id']}/demo-payment", headers=headers)
    assert paid.status_code == 200
    assert paid.json()["order"]["payment_status"] == "demo_paid"
    assert "no real payment was processed" in paid.json()["payment_notice"]
    assert client.get(f"/api/v1/products/{product['id']}").json()["quantity"] == original_stock - 2

    repeated = client.post(f"/api/v1/orders/{order['id']}/demo-payment", headers=headers)
    assert repeated.status_code == 200
    assert client.get(f"/api/v1/products/{product['id']}").json()["quantity"] == original_stock - 2


def test_reviews_require_auth_and_admin_routes_forbid_customers(client: TestClient) -> None:
    product_id = client.get("/api/v1/products").json()["items"][0]["id"]
    review_body = {"rating": 5, "comment": "Excellent product"}
    assert client.post(f"/api/v1/products/{product_id}/reviews", json=review_body).status_code == 401
    _, token = register_and_login(client)
    headers = {"Authorization": f"Bearer {token}"}
    assert (
        client.post(
            f"/api/v1/products/{product_id}/reviews", headers=headers, json=review_body
        ).status_code
        == 201
    )
    assert client.get("/api/v1/admin/summary", headers=headers).status_code == 403
    assert client.get("/api/v1/admin/orders", headers=headers).status_code == 403
    assert (
        client.post(
            "/api/v1/ai/improve-description",
            headers=headers,
            json={"product_id": product_id},
        ).status_code
        == 403
    )
