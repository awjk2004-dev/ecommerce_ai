(() => {
  "use strict";

  const API = "/api/v1";
  const TOKEN_KEY = "access_token";
  const CART_KEY = "store_cart";
  const $ = (selector, root = document) => root.querySelector(selector);
  const $$ = (selector, root = document) => [...root.querySelectorAll(selector)];
  const state = {
    products: [],
    user: null,
    cart: readCart(),
    authMode: "login",
    currentProduct: null,
    adminProducts: [],
    adminOrders: [],
    demoPaymentEnabled: false
  };
  const modals = {};

  function readCart() {
    try {
      const value = JSON.parse(sessionStorage.getItem(CART_KEY) || "[]");
      return Array.isArray(value) ? value.filter(item => item && item.product_id && Number(item.quantity) > 0) : [];
    } catch {
      return [];
    }
  }

  function saveCart() {
    sessionStorage.setItem(CART_KEY, JSON.stringify(state.cart));
    updateCartCount();
  }

  function escapeHtml(value) {
    return String(value ?? "").replace(/[&<>"']/g, char => ({
      "&": "&amp;", "<": "&lt;", ">": "&gt;", '"': "&quot;", "'": "&#39;"
    })[char]);
  }

  function safeImage(value) {
    if (!value || typeof value !== "string") return "";
    const raw = value.trim();
    if (/^https?:\/\//i.test(raw) || /^\/(?!\/)/.test(raw)) return raw;
    if (/^[\w.-]+\.(?:png|jpe?g|webp|gif|avif)$/i.test(raw)) return `/assets/uploads/${raw}`;
    return "";
  }

  function money(value) {
    const number = Number(value);
    return `$${Number.isFinite(number) ? new Intl.NumberFormat("ar", { maximumFractionDigits: 2 }).format(number) : "—"}`;
  }

  function productName(product) {
    return product?.name ?? product?.title ?? product?.product_name ?? "منتج";
  }

  function productImage(product) {
    return safeImage(product?.image_url ?? product?.image ?? product?.photo ?? product?.thumbnail);
  }

  function productStock(product) {
    return Number(product?.stock ?? product?.quantity ?? product?.stock_quantity ?? 0);
  }

  function asList(payload, keys = ["data", "products", "orders", "items", "results"]) {
    if (Array.isArray(payload)) return payload;
    for (const key of keys) {
      if (Array.isArray(payload?.[key])) return payload[key];
      if (Array.isArray(payload?.data?.[key])) return payload.data[key];
    }
    return [];
  }

  async function api(path, options = {}) {
    const headers = new Headers(options.headers || {});
    const token = sessionStorage.getItem(TOKEN_KEY);
    if (token) headers.set("Authorization", `Bearer ${token}`);
    if (options.body && !(options.body instanceof FormData) && !headers.has("Content-Type")) {
      headers.set("Content-Type", "application/json");
    }
    let response;
    try {
      response = await fetch(`${API}${path}`, { ...options, headers });
    } catch {
      throw new Error("تعذّر الاتصال بالخادم. تحقق من اتصالك وحاول مجدداً.");
    }
    const type = response.headers.get("content-type") || "";
    let body;
    if (type.includes("application/json")) {
      try { body = await response.json(); } catch { body = null; }
    } else {
      body = await response.text().catch(() => "");
    }
    if (!response.ok) {
      const message = body && typeof body === "object"
        ? (body.error?.message || body.message || body.detail || body.errors?.[0]?.message || (typeof body.error === "string" ? body.error : ""))
        : "";
      if (response.status === 401 && path !== "/auth/login" && path !== "/auth/register") {
        clearAuth(false);
      }
      throw new Error(message || `حدث خطأ أثناء تنفيذ الطلب (${response.status}).`);
    }
    return body;
  }

  function toast(message, error = false) {
    const element = document.createElement("div");
    element.className = `toast align-items-center ${error ? "toast-error" : "toast-success"}`;
    element.setAttribute("role", "status");
    element.innerHTML = `<div class="d-flex"><div class="toast-body">${escapeHtml(message)}</div><button type="button" class="btn-close ms-2 me-auto" data-bs-dismiss="toast" aria-label="إغلاق"></button></div>`;
    $("#toastContainer").append(element);
    const instance = new bootstrap.Toast(element, { delay: 3600 });
    element.addEventListener("hidden.bs.toast", () => element.remove(), { once: true });
    instance.show();
  }

  function setLoading(container, message = "جارٍ التحميل...") {
    container.innerHTML = `<div class="loading">${escapeHtml(message)}</div>`;
  }

  function setView(view) {
    const validViews = ["store", "cart", "orders", "account", "admin"];
    if (!validViews.includes(view)) return;
    if (view === "admin" && !isAdmin()) {
      toast("ليس لديك صلاحية الوصول إلى لوحة الإدارة.", true);
      view = "store";
    }
    if (view === "orders" && !state.user) {
      toast("سجّل الدخول لعرض طلباتك.", true);
      openAuth("login");
      view = "store";
    }
    if (view === "account" && !state.user) {
      toast("سجّل الدخول لعرض حسابك.", true);
      openAuth("login");
      view = "store";
    }
    $$(".view").forEach(section => section.classList.toggle("active", section.id === `${view}View`));
    $$(".navbar-nav [data-view]").forEach(button => button.classList.toggle("active", button.dataset.view === view));
    if (view === "cart") renderCart();
    if (view === "orders") loadOrders();
    if (view === "account") renderAccount();
    if (view === "admin") loadAdmin();
    window.scrollTo({ top: 0, behavior: "smooth" });
    const nav = $("#mainNav");
    if (nav.classList.contains("show")) bootstrap.Collapse.getOrCreateInstance(nav).hide();
  }

  function isAdmin() {
    const role = String(state.user?.role ?? state.user?.type ?? "").toLowerCase();
    return ["admin", "administrator", "superadmin"].includes(role) || state.user?.is_admin === true;
  }

  function updateAuthNav() {
    const loggedIn = Boolean(state.user);
    $("#loginNav").classList.toggle("d-none", loggedIn);
    $("#accountNav").classList.toggle("d-none", !loggedIn);
    $("#logoutBtn").classList.toggle("d-none", !loggedIn);
    $("#adminNav").classList.toggle("d-none", !isAdmin());
  }

  function clearAuth(notify = true) {
    sessionStorage.removeItem(TOKEN_KEY);
    state.user = null;
    updateAuthNav();
    if (notify) toast("تم تسجيل الخروج.");
  }

  async function refreshUser() {
    if (!sessionStorage.getItem(TOKEN_KEY)) {
      updateAuthNav();
      return;
    }
    try {
      const response = await api("/auth/me");
      state.user = response?.user ?? response?.data?.user ?? response?.data ?? response;
      updateAuthNav();
    } catch (error) {
      clearAuth(false);
      if (error.message && !error.message.includes("(401)")) toast(error.message, true);
    }
  }

  function updateCartCount() {
    const count = state.cart.reduce((sum, item) => sum + Number(item.quantity || 0), 0);
    $("#cartCount").textContent = String(count);
  }

  function productCard(product) {
    const id = product.id ?? product.product_id;
    const name = productName(product);
    const image = productImage(product);
    const stock = productStock(product);
    const description = product.description ?? product.details ?? "";
    return `<article class="product-card">
      <div class="product-picture" data-action="details" data-id="${escapeHtml(id)}">
        ${image ? `<img src="${escapeHtml(image)}" alt="${escapeHtml(name)}" loading="lazy">` : '<span class="image-placeholder" aria-hidden="true">▧</span>'}
        <span class="stock-tag ${stock <= 0 ? "out" : ""}">${stock > 0 ? "متوفر" : "نفد المخزون"}</span>
      </div>
      <div class="product-info">
        <h3 data-action="details" data-id="${escapeHtml(id)}">${escapeHtml(name)}</h3>
        <p>${escapeHtml(description)}</p>
        <div class="product-bottom"><span class="price">${money(product.price)}</span>
          <button class="add-cart" type="button" data-action="add-cart" data-id="${escapeHtml(id)}" aria-label="أضف ${escapeHtml(name)} إلى السلة" ${stock <= 0 ? "disabled" : ""}>+</button>
        </div>
      </div>
    </article>`;
  }

  async function loadProducts() {
    const grid = $("#productGrid");
    setLoading(grid);
    const form = new FormData($("#filterForm"));
    const params = new URLSearchParams();
    for (const key of ["q", "sort", "min_price", "max_price"]) {
      const value = String(form.get(key) || "").trim();
      if (value) params.set(key, value);
    }
    if (form.get("stock")) params.set("stock", "1");
    try {
      const result = await api(`/products${params.size ? `?${params.toString()}` : ""}`);
      state.products = asList(result);
      $("#productCount").textContent = `${state.products.length} منتج`;
      grid.innerHTML = state.products.map(productCard).join("");
      $("#productEmpty").classList.toggle("d-none", state.products.length > 0);
      if (state.products.length === 0) grid.innerHTML = "";
    } catch (error) {
      grid.innerHTML = `<div class="loading text-danger">${escapeHtml(error.message)}</div>`;
      $("#productCount").textContent = "";
    }
  }

  function addToCart(id) {
    const product = state.products.find(item => String(item.id ?? item.product_id) === String(id))
      ?? (String(state.currentProduct?.id ?? state.currentProduct?.product_id) === String(id) ? state.currentProduct : null);
    if (!product) {
      toast("تعذّر العثور على المنتج. حدّث الصفحة وحاول مجدداً.", true);
      return;
    }
    const stock = productStock(product);
    const existing = state.cart.find(item => String(item.product_id) === String(id));
    if (existing && existing.quantity >= stock) {
      toast("لا تتوفر كمية إضافية من هذا المنتج.", true);
      return;
    }
    if (existing) existing.quantity += 1;
    else state.cart.push({ product_id: id, quantity: 1 });
    saveCart();
    toast("أُضيف المنتج إلى سلتك.");
  }

  function cartProducts() {
    return state.cart.map(item => ({
      ...item,
      product: state.products.find(product => String(product.id ?? product.product_id) === String(item.product_id)) ?? item.product
    }));
  }

  async function ensureCartProducts() {
    for (const item of state.cart) {
      if (!item.product) {
        try {
          const result = await api(`/products/${encodeURIComponent(item.product_id)}`);
          item.product = result?.product ?? result?.data?.product ?? result?.data ?? result;
        } catch { /* Leave unavailable products visible for removal. */ }
      }
    }
  }

  async function renderCart() {
    const root = $("#cartContent");
    if (!state.cart.length) {
      root.innerHTML = '<div class="empty-state"><span>🛍</span><h3>سلتك فارغة حالياً</h3><p>ابدأ باكتشاف المنتجات وأضف ما يعجبك.</p><button class="btn btn-primary" data-view="store">تصفّح المنتجات</button></div>';
      return;
    }
    setLoading(root);
    await ensureCartProducts();
    const items = cartProducts();
    const total = items.reduce((sum, item) => sum + (Number(item.product?.price) || 0) * item.quantity, 0);
    root.innerHTML = `<div class="cart-layout"><div class="cart-list">${items.map(item => {
      const product = item.product || {};
      const name = productName(product);
      const image = productImage(product);
      return `<div class="cart-row" data-id="${escapeHtml(item.product_id)}">
        ${image ? `<img src="${escapeHtml(image)}" alt="${escapeHtml(name)}">` : '<span class="image-placeholder">▧</span>'}
        <div><h3>${escapeHtml(name)}</h3><span class="muted">${money(product.price)}</span></div>
        <div class="quantity-control"><button type="button" data-action="quantity" data-delta="-1" aria-label="تقليل">−</button><span>${escapeHtml(item.quantity)}</span><button type="button" data-action="quantity" data-delta="1" aria-label="زيادة">+</button></div>
        <span class="price">${money((Number(product.price) || 0) * item.quantity)}</span>
        <button class="remove-item" type="button" data-action="remove-cart">حذف</button>
      </div>`;
    }).join("")}</div><aside class="cart-summary"><h3>ملخص الطلب</h3><div class="summary-line"><span>عدد المنتجات</span><span>${items.reduce((sum, item) => sum + item.quantity, 0)}</span></div><div class="summary-line summary-total"><span>الإجمالي</span><span>${money(total)}</span></div><button class="btn btn-primary w-100" id="checkoutBtn" ${state.user ? "" : "data-needs-auth='true'"}>إتمام الطلب</button><p class="muted small mt-3 mb-0">${state.user ? "سيتم تسجيل طلبك بعد التأكيد." : "سجّل الدخول لإتمام الطلب."}</p></aside></div>`;
  }

  function findCartItem(row) {
    return state.cart.find(item => String(item.product_id) === String(row.dataset.id));
  }

  async function checkout() {
    if (!state.user) {
      openAuth("login");
      return;
    }
    const button = $("#checkoutBtn");
    if (button) button.disabled = true;
    try {
      const body = { items: state.cart.map(item => ({ product_id: item.product_id, quantity: item.quantity })) };
      const result = await api("/orders", { method: "POST", body: JSON.stringify(body) });
      state.cart = [];
      saveCart();
      await renderCart();
      toast(result?.message || "تم إنشاء طلبك بنجاح.");
      setView("orders");
    } catch (error) {
      if (button) button.disabled = false;
      toast(error.message, true);
    }
  }

  function formatDate(value) {
    if (!value) return "—";
    const date = new Date(value);
    return Number.isNaN(date.getTime()) ? String(value) : new Intl.DateTimeFormat("ar", { dateStyle: "medium" }).format(date);
  }

  function statusLabel(status) {
    const labels = { pending: "قيد الانتظار", processing: "قيد التجهيز", shipped: "تم الشحن", delivered: "تم التسليم", cancelled: "ملغي", paid: "مدفوع" };
    return labels[String(status || "").toLowerCase()] || status || "غير محدد";
  }

  function orderId(order) { return order.id ?? order.order_id; }

  async function loadOrders() {
    const root = $("#ordersContent");
    setLoading(root);
    try {
      const orders = asList(await api("/orders"));
      if (!orders.length) {
        root.innerHTML = '<div class="empty-state"><span>▤</span><h3>لا توجد طلبات حتى الآن</h3><p>ستظهر طلباتك هنا بعد إتمام أول عملية شراء.</p><button class="btn btn-primary" data-view="store">ابدأ التسوق</button></div>';
        return;
      }
      root.innerHTML = orders.map(order => {
        const id = orderId(order);
        const items = order.items ?? order.order_items ?? [];
        return `<article class="order-card"><div class="order-head"><div><h3>طلب #${escapeHtml(id)}</h3><span class="muted small">${escapeHtml(formatDate(order.created_at ?? order.date))}</span></div><span class="status-pill">${escapeHtml(statusLabel(order.status))}</span></div>
          <div class="order-head mt-3"><span class="muted">الإجمالي</span><strong>${money(order.total_amount ?? order.total ?? order.total_price ?? order.amount)}</strong></div>
          ${items.length ? `<div class="order-lines">${items.map(item => `${escapeHtml(item.product?.name ?? item.product_name ?? item.name ?? "منتج")} × ${escapeHtml(item.quantity ?? 1)}`).join("<br>")}</div>` : ""}
          ${state.demoPaymentEnabled && !["paid", "delivered", "cancelled"].includes(String(order.status).toLowerCase()) ? `<button class="btn btn-outline-primary btn-sm mt-3" data-action="pay" data-id="${escapeHtml(id)}">الدفع التجريبي</button>` : ""}
        </article>`;
      }).join("");
    } catch (error) {
      root.innerHTML = `<div class="empty-state text-danger">${escapeHtml(error.message)}</div>`;
    }
  }

  async function demoPayment(id, button) {
    button.disabled = true;
    try {
      const result = await api(`/orders/${encodeURIComponent(id)}/demo-payment`, { method: "POST" });
      toast(result?.payment_notice || result?.message || "تم تسجيل الدفع التجريبي.");
      await loadOrders();
    } catch (error) {
      button.disabled = false;
      toast(error.message, true);
    }
  }

  function renderAccount() {
    const user = state.user || {};
    $("#accountContent").innerHTML = `<div class="account-card">
      <div class="account-row"><span>الاسم</span><strong>${escapeHtml(user.name ?? user.full_name ?? "—")}</strong></div>
      <div class="account-row"><span>البريد الإلكتروني</span><strong>${escapeHtml(user.email ?? "—")}</strong></div>
      <div class="account-row"><span>نوع الحساب</span><strong>${escapeHtml(isAdmin() ? "مدير" : "عميل")}</strong></div>
      <div class="mt-4"><button class="btn btn-outline-primary btn-sm" data-view="orders">عرض طلباتي</button></div>
    </div>`;
  }

  async function loadAdmin() {
    setLoading($("#adminSummary"));
    setLoading($("#adminProducts"));
    setLoading($("#adminOrders"));
    try {
      const [summary, products, orders] = await Promise.all([
        api("/admin/summary"), api("/products"), api("/admin/orders")
      ]);
      const data = summary?.data ?? summary?.summary ?? summary;
      const cards = [
        ["إجمالي المنتجات", data.total_products ?? data.products_count ?? data.products ?? asList(products).length, false],
        ["إجمالي الطلبات", data.total_orders ?? data.orders_count ?? data.orders ?? asList(orders).length, false],
        ["قيمة الدفع التجريبي", data.demo_revenue ?? data.total_sales ?? data.sales ?? 0, true],
        ["طلبات بانتظار المعالجة", data.pending_orders ?? data.pending_count ?? 0, false]
      ];
      $("#adminSummary").innerHTML = cards.map(([label, value, isMoney]) => `<div class="summary-card"><span>${escapeHtml(label)}</span><strong>${isMoney ? money(value) : escapeHtml(value)}</strong></div>`).join("");
      state.adminProducts = asList(products);
      state.adminOrders = asList(orders);
      renderAdminProducts();
      renderAdminOrders();
    } catch (error) {
      $("#adminSummary").innerHTML = `<div class="loading text-danger">${escapeHtml(error.message)}</div>`;
      $("#adminProducts").innerHTML = "";
      $("#adminOrders").innerHTML = "";
    }
  }

  function renderAdminProducts() {
    const root = $("#adminProducts");
    if (!state.adminProducts.length) {
      root.innerHTML = '<p class="muted small">لا توجد منتجات.</p>';
      return;
    }
    root.innerHTML = state.adminProducts.map(product => `<div class="admin-row">
      <div><h4>${escapeHtml(productName(product))}</h4><p>${money(product.price)} · المخزون: ${escapeHtml(productStock(product))}</p></div>
      <div class="admin-row-actions"><button class="btn btn-outline-primary" data-action="edit-product" data-id="${escapeHtml(product.id ?? product.product_id)}">تعديل</button><button class="btn btn-outline-danger" data-action="delete-product" data-id="${escapeHtml(product.id ?? product.product_id)}">حذف</button></div>
    </div>`).join("");
  }

  function renderAdminOrders() {
    const root = $("#adminOrders");
    if (!state.adminOrders.length) {
      root.innerHTML = '<p class="muted small">لا توجد طلبات.</p>';
      return;
    }
    const statuses = ["pending", "processing", "shipped", "delivered"];
    root.innerHTML = state.adminOrders.map(order => `<div class="admin-row">
      <div><h4>طلب #${escapeHtml(orderId(order))}</h4><p>${money(order.total_amount ?? order.total ?? order.total_price ?? order.amount)} · ${escapeHtml(statusLabel(order.status))}</p>
        <div class="admin-order-actions"><select class="form-select" aria-label="حالة الطلب">${statuses.map(status => `<option value="${status}" ${String(order.status).toLowerCase() === status ? "selected" : ""}>${escapeHtml(statusLabel(status))}</option>`).join("")}</select><button class="btn btn-primary btn-sm" data-action="update-order" data-id="${escapeHtml(orderId(order))}">حفظ</button></div>
      </div>
    </div>`).join("");
  }

  function openProductEditor(product = null) {
    const form = $("#productForm");
    form.reset();
    form.elements.id.value = product ? (product.id ?? product.product_id) : "";
    form.elements.name.value = product ? productName(product) : "";
    form.elements.description.value = product?.description ?? "";
    form.elements.price.value = product?.price ?? "";
    form.elements.stock.value = product ? productStock(product) : 0;
    $("#productImage").required = false;
    $("#improveDescriptionBtn").disabled = !product;
    $("#editorTitle").textContent = product ? "تعديل المنتج" : "إضافة منتج";
    $("#productFormError").textContent = "";
    modals.editor.show();
  }

  async function saveProduct(event) {
    event.preventDefault();
    const form = event.currentTarget;
    const data = new FormData(form);
    const id = data.get("id");
    data.delete("id");
    const button = form.querySelector('[type="submit"]');
    button.disabled = true;
    $("#productFormError").textContent = "";
    try {
      const result = await api(id ? `/admin/products/${encodeURIComponent(id)}` : "/admin/products", {
        method: id ? "PUT" : "POST", body: data
      });
      modals.editor.hide();
      toast(result?.message || "تم حفظ المنتج.");
      await loadAdmin();
    } catch (error) {
      $("#productFormError").textContent = error.message;
    } finally {
      button.disabled = false;
    }
  }

  async function deleteProduct(id, button) {
    if (!window.confirm("هل أنت متأكد من حذف هذا المنتج؟")) return;
    button.disabled = true;
    try {
      const result = await api(`/admin/products/${encodeURIComponent(id)}`, { method: "DELETE" });
      toast(result?.message || "تم حذف المنتج.");
      await loadAdmin();
    } catch (error) {
      button.disabled = false;
      toast(error.message, true);
    }
  }

  async function updateOrder(id, button) {
    const status = button.closest(".admin-row").querySelector("select").value;
    button.disabled = true;
    try {
      const result = await api(`/admin/orders/${encodeURIComponent(id)}`, {
        method: "PATCH", body: JSON.stringify({ status })
      });
      toast(result?.message || "تم تحديث حالة الطلب.");
      await loadAdmin();
    } catch (error) {
      button.disabled = false;
      toast(error.message, true);
    }
  }

  async function improveDescription() {
    const id = $("#productForm").elements.id.value;
    if (!id) return;
    const button = $("#improveDescriptionBtn");
    const description = $("#productDescription");
    button.disabled = true;
    const originalText = button.textContent;
    button.textContent = "جارٍ التحسين...";
    try {
      const result = await api("/ai/improve-description", {
        method: "POST",
        body: JSON.stringify({ product_id: id })
      });
      const data = result?.data ?? result;
      const improved = data?.improved_description ?? data?.description;
      if (typeof improved !== "string" || !improved.trim()) {
        throw new Error("لم يُرجع الخادم وصفاً محسّناً.");
      }
      description.value = improved;
      toast(result?.message || "تم تحسين وصف المنتج.");
    } catch (error) {
      $("#productFormError").textContent = error.message;
    } finally {
      button.textContent = originalText;
      button.disabled = !id;
    }
  }

  function openAuth(mode) {
    setAuthMode(mode);
    modals.auth.show();
  }

  function setAuthMode(mode) {
    state.authMode = mode === "register" ? "register" : "login";
    const register = state.authMode === "register";
    $("#authTitle").textContent = register ? "إنشاء حساب جديد" : "تسجيل الدخول";
    $("#authSubmit").textContent = register ? "إنشاء الحساب" : "دخول";
    $("#authName").classList.toggle("d-none", !register);
    $("#nameLabel").classList.toggle("d-none", !register);
    $("#authName").required = register;
    $("#authPassword").autocomplete = register ? "new-password" : "current-password";
    $("#authError").textContent = "";
    $$("[data-auth-mode]").forEach(button => button.classList.toggle("active", button.dataset.authMode === state.authMode));
  }

  async function submitAuth(event) {
    event.preventDefault();
    const form = event.currentTarget;
    const button = $("#authSubmit");
    button.disabled = true;
    $("#authError").textContent = "";
    const register = state.authMode === "register";
    const body = register
      ? { name: $("#authName").value.trim(), email: $("#authEmail").value.trim(), password: $("#authPassword").value }
      : { email: $("#authEmail").value.trim(), password: $("#authPassword").value };
    try {
      const result = await api(`/auth/${register ? "register" : "login"}`, { method: "POST", body: JSON.stringify(body) });
      const token = result?.access_token ?? result?.data?.access_token;
      if (token) sessionStorage.setItem(TOKEN_KEY, token);
      else if (register) {
        setAuthMode("login");
        toast(result?.message || "تم إنشاء الحساب. سجّل الدخول للمتابعة.");
        return;
      } else {
        throw new Error("لم يصل رمز الدخول من الخادم.");
      }
      state.user = result?.user ?? result?.data?.user ?? null;
      if (!state.user) {
        const profile = await api("/auth/me");
        state.user = profile?.user ?? profile?.data?.user ?? profile?.data ?? profile;
      }
      updateAuthNav();
      form.reset();
      modals.auth.hide();
      toast(register ? "مرحباً بك! تم إنشاء حسابك." : "تم تسجيل الدخول بنجاح.");
    } catch (error) {
      $("#authError").textContent = error.message;
    } finally {
      button.disabled = false;
    }
  }

  function renderReviews(reviews) {
    if (!reviews.length) return '<p class="muted small">لا توجد تقييمات بعد. كن أول من يشارك رأيه.</p>';
    return reviews.map(review => `<div class="review"><strong>${escapeHtml(review.user?.name ?? review.user_name ?? review.name ?? "مستخدم")}</strong> <span class="muted">· ${escapeHtml(review.rating ?? "—")} / 5</span><p>${escapeHtml(review.comment ?? review.body ?? "")}</p></div>`).join("");
  }

  async function openProduct(id) {
    $("#productDetails").innerHTML = '<div class="loading">جارٍ تحميل تفاصيل المنتج...</div>';
    $("#detailTitle").textContent = "تفاصيل المنتج";
    modals.product.show();
    try {
      const response = await api(`/products/${encodeURIComponent(id)}`);
      const product = response?.product ?? response?.data?.product ?? response?.data ?? response;
      state.currentProduct = product;
      const name = productName(product);
      const image = productImage(product);
      const reviews = Array.isArray(product.reviews) ? product.reviews : [];
      $("#detailTitle").textContent = name;
      $("#productDetails").innerHTML = `<div class="detail-layout">
        <div>${image ? `<img class="detail-image" src="${escapeHtml(image)}" alt="${escapeHtml(name)}">` : '<div class="detail-image d-grid place-items-center text-center p-5">▧</div>'}</div>
        <div><span class="eyebrow">${productStock(product) > 0 ? "متوفر" : "غير متوفر"}</span><h2 class="h4 fw-bold">${escapeHtml(name)}</h2><div class="price mb-3">${money(product.price)}</div><p class="detail-description">${escapeHtml(product.description ?? "لا يوجد وصف لهذا المنتج.")}</p><button class="btn btn-primary" data-action="details-add" data-id="${escapeHtml(product.id ?? product.product_id)}" ${productStock(product) <= 0 ? "disabled" : ""}>أضف إلى السلة</button></div>
      </div>
      <section class="review-list"><h3>تقييمات العملاء</h3><div id="reviewList">${renderReviews(reviews)}</div>
      ${state.user ? `<form class="review-form" id="reviewForm"><label for="reviewRating" class="form-label">تقييمك</label><select class="form-select mb-2" id="reviewRating" name="rating" required><option value="">اختر تقييماً</option><option value="5">5 — ممتاز</option><option value="4">4 — جيد جداً</option><option value="3">3 — جيد</option><option value="2">2 — مقبول</option><option value="1">1 — ضعيف</option></select><label for="reviewComment" class="form-label">تعليقك</label><textarea class="form-control mb-2" id="reviewComment" name="comment" rows="3" required maxlength="2000"></textarea><p class="form-error" id="reviewError" role="alert"></p><button class="btn btn-outline-primary btn-sm" type="submit">إرسال التقييم</button></form>` : '<p class="muted small mt-3">سجّل الدخول لإضافة تقييم.</p>'}
      </section>`;
    } catch (error) {
      $("#productDetails").innerHTML = `<div class="loading text-danger">${escapeHtml(error.message)}</div>`;
    }
  }

  async function submitReview(event) {
    event.preventDefault();
    if (!state.currentProduct) return;
    const form = event.currentTarget;
    const button = form.querySelector('[type="submit"]');
    const id = state.currentProduct.id ?? state.currentProduct.product_id;
    button.disabled = true;
    $("#reviewError").textContent = "";
    try {
      const result = await api(`/products/${encodeURIComponent(id)}/reviews`, {
        method: "POST", body: JSON.stringify({ rating: Number(form.elements.rating.value), comment: form.elements.comment.value.trim() })
      });
      toast(result?.message || "شكراً لمشاركة تقييمك.");
      await openProduct(id);
    } catch (error) {
      $("#reviewError").textContent = error.message;
      button.disabled = false;
    }
  }

  let filterTimer;
  function bindEvents() {
    document.addEventListener("click", event => {
      const viewButton = event.target.closest("[data-view]");
      if (viewButton) {
        event.preventDefault();
        setView(viewButton.dataset.view);
        return;
      }
      const action = event.target.closest("[data-action]");
      if (action) {
        const id = action.dataset.id;
        switch (action.dataset.action) {
          case "details": openProduct(id); break;
          case "add-cart": addToCart(id); break;
          case "details-add": addToCart(id); modals.product.hide(); break;
          case "remove-cart": {
            const item = findCartItem(action.closest(".cart-row"));
            state.cart = state.cart.filter(value => value !== item);
            saveCart();
            renderCart();
            break;
          }
          case "quantity": {
            const item = findCartItem(action.closest(".cart-row"));
            if (!item) break;
            const newQuantity = item.quantity + Number(action.dataset.delta);
            const product = item.product;
            if (newQuantity > 0 && (!product || newQuantity <= productStock(product))) item.quantity = newQuantity;
            else if (newQuantity > 0) toast("الكمية المطلوبة غير متوفرة.", true);
            else state.cart = state.cart.filter(value => value !== item);
            saveCart();
            renderCart();
            break;
          }
          case "pay": demoPayment(id, action); break;
          case "edit-product": {
            const product = state.adminProducts.find(item => String(item.id ?? item.product_id) === String(id));
            if (product) openProductEditor(product);
            break;
          }
          case "delete-product": deleteProduct(id, action); break;
          case "update-order": updateOrder(id, action); break;
        }
        return;
      }
      if (event.target.closest("#checkoutBtn")) checkout();
    });

    $("#filterForm").addEventListener("input", () => {
      clearTimeout(filterTimer);
      filterTimer = setTimeout(loadProducts, 280);
    });
    $("#filterForm").addEventListener("change", loadProducts);
    $("#continueShopping").addEventListener("click", () => setView("store"));
    $("#logoutBtn").addEventListener("click", () => {
      clearAuth();
      setView("store");
    });
    $("#authForm").addEventListener("submit", submitAuth);
    $$("[data-auth-mode]").forEach(button => button.addEventListener("click", () => setAuthMode(button.dataset.authMode)));
    $("#productForm").addEventListener("submit", saveProduct);
    $("#newProductBtn").addEventListener("click", () => openProductEditor());
    $("#improveDescriptionBtn").addEventListener("click", improveDescription);
    $("#refreshOrders").addEventListener("click", loadAdmin);
    $("#productDetails").addEventListener("submit", event => {
      if (event.target.id === "reviewForm") submitReview(event);
    });
    $("#productDetails").addEventListener("error", event => {
      if (event.target.matches("img")) event.target.remove();
    }, true);
    $("#productGrid").addEventListener("error", event => {
      if (event.target.matches("img")) event.target.remove();
    }, true);
  }

  async function initialize() {
    $("#currentYear").textContent = String(new Date().getFullYear());
    modals.auth = new bootstrap.Modal($("#authModal"));
    modals.product = new bootstrap.Modal($("#productModal"));
    modals.editor = new bootstrap.Modal($("#productEditorModal"));
    bindEvents();
    updateCartCount();
    try {
      const config = await api("/config");
      const data = config?.data ?? config;
      state.demoPaymentEnabled = data?.demo_payment_enabled === true;
    } catch (error) {
      state.demoPaymentEnabled = false;
      toast(`تعذّر تحميل إعدادات الدفع التجريبي: ${error.message}`, true);
    }
    await refreshUser();
    await loadProducts();
  }

  document.addEventListener("DOMContentLoaded", initialize);
})();
