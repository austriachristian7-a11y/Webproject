const state = {
    user: null,
    page: 'overview',
    products: [],
    orders: [],
    appointments: [],
    customers: [],
    authMode: 'login',
    storeCategories: [],
    storeCategory: 'All',
    shopCategories: [],
    storeBanner: [],
    productSearch: '',
    storeMode: 'all',
    adminSearch: '',
    adminPeriod: '7d',
    adminSidebarCollapsed: false,
    paymentSettings: null,
    paymentNotifyTimer: null,
    selectedOrderId: null,
    accountTab: 'profile',
    addresses: [],
    csrfToken: '',
    cart: [],
    teamUsers: []
};
const $ = s => document.querySelector(s),
    money = n => new Intl.NumberFormat('en-PH', {
        style: 'currency',
        currency: 'PHP'
    }).format(Number(n || 0)),
    esc = s => String(s ?? '').replace(/[&<>"']/g, c => ({
        '&': '&amp;',
        '<': '&lt;',
        '>': '&gt;',
        '"': '&quot;',
        "'": '&#39;'
    } [c]));
const adminRoles = ['Owner','Manager','Staff','admin'];
function isAdminUser() { return adminRoles.includes(state.user?.role); }
function hasAdminPermission(permission) {
    const map = {
        Owner: ['*'],
        Manager: ['dashboard.view','orders.view','orders.manage','products.view','products.create','inventory.view','inventory.manage','customers.view','promotions.manage','reports.view','appointments.view','appointments.manage','activity.view','security.manage'],
        Staff: ['dashboard.view','orders.view','orders.manage','inventory.view','inventory.manage','appointments.view','appointments.manage','security.manage']
    };
    if (state.user?.role === 'Staff' && Number(state.user.permissions_customized) === 1)
        return Array.isArray(state.user.permissions) && state.user.permissions.includes(permission);
    const permissions = map[state.user?.role] || [];
    return permissions.includes('*') || permissions.includes(permission);
}
const api = async (action, options = {}) => {
    const {
        query,
        ...fetchOptions
    } = options;
    const headers = {
        ...(fetchOptions.body instanceof FormData ? {} : {
            'Content-Type': 'application/json'
        }),
        ...fetchOptions.headers
    };
    if (fetchOptions.method && fetchOptions.method.toUpperCase() !== 'GET' && state.csrfToken)
        headers['X-CSRF-Token'] = state.csrfToken;
    const queryString = query ? `&${new URLSearchParams(query)}` : '';
    const response = await fetch(`api.php?action=${encodeURIComponent(action)}${queryString}`, {
        credentials: 'same-origin',
        ...fetchOptions,
        headers
    });
    const data = await response.json().catch(() => null);
    if (data?.csrf_token) state.csrfToken = data.csrf_token;
    if (!data) throw new Error('The PHP API did not return JSON. Check the Vite proxy and make sure Apache is running.');
    if (!response.ok) {
        if (response.status === 401 && state.user) {
            state.user = null;
            state.page = 'overview';
            $('#appView').classList.add('d-none');
            $('#appView').classList.remove('marketplace-user','admin-portal','admin-sidebar-collapsed','admin-sidebar-expanded');
            document.body.classList.remove('marketplace-mode');
            $('#marketplaceHeader')?.remove();
            $('#adminShell')?.remove();
            $('#authView').classList.remove('d-none');
            switchAuth('login');
            $('#authError').textContent = data.error || 'Your session expired. Sign in again.';
            $('#authError').classList.remove('d-none');
        }
        throw new Error(data.error || 'Request failed');
    }
    return data
};

function cartStorageKey() {
    return `core-components-cart-${state.user?.id||'guest'}`
}

function loadCart() {
    try {
        const saved = JSON.parse(localStorage.getItem(cartStorageKey()) || '[]');
        state.cart = Array.isArray(saved) ? saved.filter(i => Number(i.id) > 0 && Number(i.quantity) > 0).map(i => ({
            id: Number(i.id),
            quantity: Number(i.quantity)
        })) : []
    } catch {
        state.cart = []
    }
    updateCartNav()
}

function saveCart() {
    try {
        localStorage.setItem(cartStorageKey(), JSON.stringify(state.cart))
    } catch {}
    updateCartNav()
}

function cartItemCount() {
    return state.cart.reduce((sum, item) => sum + item.quantity, 0)
}

function updateCartNav() {
    const link = document.querySelector('#navLinks [data-page="cart"]');
    if (link) link.innerHTML = `🛒 Cart (${cartItemCount()})`
    const count = $('#marketCartCount');
    if (count) count.textContent = cartItemCount()
}

function showAlert(message, type = 'success') {
    const node = document.createElement('div');
    node.className = `alert alert-${type} alert-dismissible fade show`;
    node.innerHTML = `${esc(message)}<button type="button" class="btn-close" data-bs-dismiss="alert"></button>`;
    $('#alertArea').prepend(node);
    setTimeout(() => node.remove(), 5000)
}

function ensureMarketplaceShell() {
    if (isAdminUser()) return;
    const app = $('#appView');
    app.classList.toggle('marketplace-user', Boolean(state.user));
    app.classList.toggle('marketplace-guest', !state.user);
    document.body.classList.add('marketplace-mode');
    if ($('#marketplaceHeader')) {
        const actions = $('#marketActions');
        if (actions) actions.innerHTML = marketplaceActionsMarkup();
        const greeting = $('#marketGreeting');
        if (greeting) greeting.textContent = state.user ? `Hello, ${state.user.name}` : 'Welcome, guest';
        return;
    }
    const shell = document.createElement('div');
    shell.id = 'marketplaceHeader';
    shell.innerHTML = `<header class="market-top"><a class="market-brand" href="#store" onclick="event.preventDefault();go('store')"><img class="brandmark-sm" src="assets/images/core-components-logo.png" alt=""><span>CORE COMPONENTS<small>STORE & SERVICE</small></span></a><form id="marketSearchForm" class="market-search"><select id="marketCategorySelect" aria-label="Choose a product category"><option value="All">All</option></select><input id="marketSearchInput" type="search" placeholder="Search products, categories, and more" aria-label="Search products"><button type="submit" aria-label="Search">⌕</button></form><div class="market-actions" id="marketActions">${marketplaceActionsMarkup()}</div></header><nav class="market-nav" aria-label="Shop navigation"><div class="market-nav-inner"><button type="button" onclick="setStoreMode('all')">☰ All</button><button type="button" onclick="setStoreMode('deals')">Today's Deals</button><button type="button" onclick="setStoreMode('best')">Best Sellers</button><button type="button" onclick="setStoreMode('new')">New Arrivals</button><button type="button" onclick="go('appointments')">Service booking</button><span class="market-greeting" id="marketGreeting">${state.user ? `Hello, ${esc(state.user.name)}` : 'Welcome, guest'}</span></div></nav>`;
    app.prepend(shell);
    $('#marketSearchForm').addEventListener('submit', async e => {
        e.preventDefault();
        state.productSearch = $('#marketSearchInput').value.trim();
        state.storeCategory = $('#marketCategorySelect').value || 'All';
        state.storeMode = 'all';
        await go('store');
    });
    $('#marketSearchInput').addEventListener('input', e => {
        if (state.page === 'store') {
            state.productSearch = e.target.value;
            updateStoreListing();
        }
    });
    updateCartNav();
}

function marketplaceActionsMarkup() {
    if (!state.user) return `<button type="button" class="market-auth-button" data-guest-auth="login">Log in</button><button type="button" class="market-auth-button market-auth-signup" data-guest-auth="register">Sign up</button><button type="button" class="market-cart" onclick="go('cart')"><span>🛒<i id="marketCartCount">${cartItemCount()}</i></span><small>Cart</small></button>`;
    return `<div class="market-account-wrap"><button type="button" class="market-account-trigger" data-market-account-toggle aria-label="Open account menu" aria-haspopup="true" aria-expanded="false"><span class="market-action-icon" aria-hidden="true">♙</span><span class="market-account-label"><b>Account</b><small>${esc(state.user.name)}</small></span><i aria-hidden="true">⌄</i></button><div id="marketAccountMenu" class="market-account-menu d-none" aria-label="Customer account"><div class="market-account-menu-heading"><b>${esc(state.user.name)}</b><small>${esc(state.user.email)}</small></div><button type="button" data-market-account-route="overview">Overview</button><button type="button" data-market-account-route="account">My Account</button><button type="button" class="market-account-signout" data-market-account-route="logout">Sign out</button></div></div><button type="button" class="market-action-link" onclick="go('orders')" aria-label="My orders"><span>▤</span><small>Orders</small></button><button type="button" class="market-cart market-action-link" onclick="go('cart')" aria-label="Shopping cart"><span>🛒<i id="marketCartCount">${cartItemCount()}</i></span><small>Cart</small></button>`;
}

function openGuestAuth(mode = 'login') {
    if (state.page !== 'store') state.page = 'store';
    $('#appView').classList.add('d-none');
    $('#authView').classList.remove('d-none');
    switchAuth(mode === 'register' ? 'register' : 'login');
    $('#emailGroup input')?.focus();
}

async function showGuestStore() {
    state.user = null;
    state.page = 'store';
    $('#adminShell')?.remove();
    $('#appView').classList.remove('admin-portal', 'admin-sidebar-collapsed', 'admin-sidebar-expanded');
    ensureMarketplaceShell();
    $('#authView').classList.add('d-none');
    $('#appView').classList.remove('d-none');
    loadCart();
    await renderPage();
}

function adminNavIcon(name) {
    const paths = {
        dashboard: '<rect x="3" y="3" width="7" height="7" rx="1"/><rect x="14" y="3" width="7" height="7" rx="1"/><rect x="3" y="14" width="7" height="7" rx="1"/><rect x="14" y="14" width="7" height="7" rx="1"/>',
        orders: '<path d="M8 6h13M8 12h13M8 18h13"/><path d="M3 6h.01M3 12h.01M3 18h.01"/>',
        payments: '<rect x="3" y="5" width="18" height="14" rx="2"/><path d="M3 10h18M7 15h4"/>',
        products: '<path d="m12 3 9 5-9 5-9-5 9-5Z"/><path d="m3 12 9 5 9-5M3 16l9 5 9-5"/>',
        inventory: '<path d="M4 7.5 12 3l8 4.5v9L12 21l-8-4.5v-9Z"/><path d="m4.5 7.8 7.5 4.4 7.5-4.4M12 12.2V21"/>',
        customers: '<path d="M16 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2"/><circle cx="10" cy="7" r="4"/><path d="M20 21v-2a4 4 0 0 0-3-3.87M16 3.13a4 4 0 0 1 0 7.75"/>',
        reviews: '<path d="m12 3 2.8 5.7 6.2.9-4.5 4.4 1.1 6.2-5.6-3-5.6 3 1.1-6.2L3 9.6l6.2-.9L12 3Z"/>',
        promotions: '<path d="m20.6 13.4-7.2 7.2a2 2 0 0 1-2.8 0l-8.2-8.2V3h9.4l8.8 8.8a1.1 1.1 0 0 1 0 1.6Z"/><circle cx="7.5" cy="7.5" r="1"/>',
        reports: '<path d="M4 19V5M4 19h17"/><path d="m7 15 4-4 3 2 6-7"/>',
        activity: '<path d="M3 12h4l3-8 4 16 3-8h4"/>',
        settings: '<circle cx="12" cy="12" r="3"/><path d="m19.4 15 .1.1 1.4 1.1-1.4 2.4-1.7-.6a8 8 0 0 1-1.8 1l-.3 1.8h-2.8l-.3-1.8a8 8 0 0 1-1.8-1l-1.7.6-1.4-2.4 1.4-1.1a7 7 0 0 1 0-2l-1.4-1.1 1.4-2.4 1.7.6a8 8 0 0 1 1.8-1l.3-1.8h2.8l.3 1.8a8 8 0 0 1 1.8 1l1.7-.6 1.4 2.4-1.4 1.1a7 7 0 0 1 0 2Z"/>',
        appointments: '<rect x="3" y="5" width="18" height="16" rx="2"/><path d="M16 3v4M8 3v4M3 11h18M8 15h3"/>'
    };
    return '<svg viewBox="0 0 24 24" width="19" height="19" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' + (paths[name] || paths.dashboard) + '</svg>';
}
function ensureAdminShell() {
    if (!isAdminUser()) return;
    const app = $('#appView');
    app.classList.add('admin-portal');
    if ($('#adminShell')) return;
    const shell = document.createElement('div');
    shell.id = 'adminShell';
    shell.innerHTML = `<aside class="admin-sidebar"><a class="admin-brand" href="#overview" onclick="event.preventDefault();go('overview')"><img class="brandmark-sm" src="assets/images/core-components-logo.png" alt=""><span>CORE COMPONENTS<small>SELLER PORTAL</small></span></a><div class="admin-sidebar-label">WORKSPACE</div><nav id="adminSideLinks" aria-label="Admin navigation"></nav></aside><header class="admin-topbar"><button class="admin-menu-toggle" type="button" onclick="toggleAdminSidebar()" aria-label="Collapse sidebar">☰</button><form id="adminSearchForm" class="admin-top-search"><span>⌕</span><input type="search" id="adminSearchInput" placeholder="Search products by name or SKU" aria-label="Search products"><kbd>Enter</kbd></form><div class="admin-top-actions"><div class="admin-notification-wrap"><button class="admin-icon-button" id="adminNotificationsButton" type="button" aria-label="Notifications" onclick="toggleAdminNotifications()">🔔<i id="adminNotificationCount">0</i></button><div class="admin-popover d-none" id="adminNotifications"><b>Store alerts</b><p id="adminNotificationText">Loading alerts…</p><button type="button" onclick="go('inventory')">Review inventory</button></div></div><div class="admin-profile-wrap"><button class="admin-profile-button" type="button" onclick="toggleAdminProfile()"><span class="admin-profile-avatar">${esc(state.user.name.slice(0,1).toUpperCase())}</span><span><b>${esc(state.user.name)}</b><small>Administrator</small></span><i>⌄</i></button><div class="admin-popover admin-profile-menu d-none" id="adminProfileMenu"><b>${esc(state.user.name)}</b><small>${esc(state.user.email)}</small><button type="button" onclick="document.querySelector('#logoutBtn').click()">Sign out</button></div></div></div></header>`;
    app.prepend(shell);
    const allLinks = [['overview','Dashboard','dashboard','dashboard.view'],['orders','Orders','orders','orders.view'],['payments','Payments to verify','payments','orders.view'],['products','Products','products','products.view'],['inventory','Inventory','inventory','inventory.view'],['customers','Customers','customers','customers.view'],['reviews','Reviews','reviews','products.view'],['promotions','Promotions','promotions','promotions.manage'],['reports','Reports','reports','reports.view'],['activity','Activity log','activity','activity.view'],['settings','Settings','settings','security.manage'],['appointments','Appointments','appointments','appointments.view']];
    const links = allLinks.filter(([, , , permission])=>hasAdminPermission(permission));
    $('#adminSideLinks').innerHTML = links.map(([page,label,icon])=>`<button type="button" class="admin-side-link" data-admin-page="${page}" onclick="go('${page}')"><span>${adminNavIcon(icon)}</span><b>${label}</b></button>`).join('');
    refreshPaymentBadge();
    if(!state.paymentNotifyTimer)state.paymentNotifyTimer=setInterval(()=>{if(isAdminUser())refreshPaymentBadge()},60000);
    $('#adminSearchForm').addEventListener('submit', async e => {
        e.preventDefault();
        state.adminSearch = $('#adminSearchInput').value.trim();
        await go('products');
    });
    updateAdminNav();
}

async function refreshPaymentBadge(){try{const {payments}=await api('payments',{query:{status:'Pending'}});const link=$('#adminSideLinks [data-admin-page="payments"]');if(link)link.innerHTML=`<span>▣</span><b>Payments to verify</b>${payments.length?`<i class="payment-nav-count">${payments.length>99?'99+':payments.length}</i>`:''}`}catch{}}

function updateAdminNav() {
    document.querySelectorAll('#adminSideLinks [data-admin-page]').forEach(link => link.classList.toggle('active', link.dataset.adminPage === state.page));
}

function toggleAdminSidebar() {
    const app = $('#appView');
    if (window.matchMedia('(max-width: 1100px)').matches) {
        app?.classList.toggle('admin-sidebar-expanded');
        return;
    }
    state.adminSidebarCollapsed = !state.adminSidebarCollapsed;
    app?.classList.toggle('admin-sidebar-collapsed', state.adminSidebarCollapsed);
}

function toggleAdminNotifications() {
    $('#adminNotifications')?.classList.toggle('d-none');
    $('#adminProfileMenu')?.classList.add('d-none');
}

function toggleAdminProfile() {
    $('#adminProfileMenu')?.classList.toggle('d-none');
    $('#adminNotifications')?.classList.add('d-none');
}

function setAdminNotifications(summary) {
    const count = Number(summary?.pending_orders || 0) + Number(summary?.low_stock || 0);
    const badge = $('#adminNotificationCount');
    if (badge) badge.textContent = count > 99 ? '99+' : String(count);
    const text = $('#adminNotificationText');
    if (text) text.textContent = count ? `${summary.pending_orders} pending order(s) · ${summary.low_stock} low stock item(s)` : 'You are all caught up.';
}

function switchAuth(mode) {
    state.authMode = mode;
    const reg = mode === 'register';
    const twoFactor = mode === 'two-factor';
    $('#authTitle').textContent = twoFactor ? 'Two-factor verification' : reg ? 'Create your account' : 'Welcome back';
    $('#authHint').textContent = twoFactor ? 'Enter the 6-digit code from your authenticator app.' : reg ? 'Create a customer account to place orders and book service.' : 'Sign in to continue to your account.';
    $('#nameGroup').classList.toggle('d-none', !reg);
    $('#nameGroup input').required = reg;
    $('#emailGroup').classList.toggle('d-none', twoFactor);
    $('#passwordGroup').classList.toggle('d-none', twoFactor);
    $('#emailGroup input').required = !twoFactor;
    $('#passwordGroup input').required = !twoFactor;
    $('#twoFactorGroup').classList.toggle('d-none', !twoFactor);
    $('#twoFactorGroup input').required = twoFactor;
    $('#authSubmit').textContent = twoFactor ? 'Verify code' : reg ? 'Create account' : 'Sign in';
    $('#authToggle').textContent = twoFactor ? 'Back to sign in' : reg ? 'I already have an account' : 'Create a customer account';
    $('#authToggle').classList.toggle('d-none', false);
    $('#forgotPasswordBtn')?.classList.toggle('d-none',reg||twoFactor);
    $('#authError').className='alert alert-danger d-none';
    $('#authError').classList.add('d-none')
}
$('#authToggle').addEventListener('click', () => switchAuth(state.authMode === 'login' ? 'register' : 'login'));
document.addEventListener('click', event => {
    const button = event.target.closest?.('[data-guest-auth]');
    if (button) openGuestAuth(button.dataset.guestAuth);
});
$('#forgotPasswordBtn')?.addEventListener('click',openForgotPassword);
$('#authForm').addEventListener('submit', async e => {
    e.preventDefault();
    const data = Object.fromEntries(new FormData(e.currentTarget));
    try {
        const action = state.authMode === 'two-factor' ? 'verify-2fa' : state.authMode === 'login' ? 'login' : 'register';
        const payload = state.authMode === 'two-factor' ? { code: data.code } : data;
        const result = await api(action, {
            method: 'POST',
            body: JSON.stringify(payload)
        });
        if (result.require_2fa) {
            switchAuth('two-factor');
            $('#twoFactorGroup input').focus();
            return;
        }
        state.user = result.user;
        if (state.page === 'store') ensureMarketplaceShell();
        switchAuth('login');
        await showApp()
    } catch (error) {
        $('#authError').className='alert alert-danger';
        $('#authError').textContent = error.message;
        $('#authError').classList.remove('d-none')
    }
});
$('#logoutBtn').addEventListener('click', async () => {
    await api('logout', {
        method: 'POST',
        body: '{}'
    });
    state.adminSidebarCollapsed = false;
    document.body.classList.remove('marketplace-mode');
    $('#marketplaceHeader')?.remove();
    $('#appView').classList.remove('marketplace-user', 'marketplace-guest');
    await showGuestStore();
});
async function boot() {
    try {
        const s = await api('session');
        state.csrfToken = s.csrf_token || '';
        if (s.user) {
            state.user = s.user;
            await showApp()
        } else {
            await showGuestStore()
        }
        const url=new URL(location.href),action=url.searchParams.get('account_action'),token=url.searchParams.get('token');
        if(token&&['reset-password','verify-email','undo-email-change'].includes(action))openEmailAction(action,token);
    } catch (error) {
        $('#authView').classList.remove('d-none');
        $('#authError').textContent = `Cannot reach the PHP/MySQL API. Start Apache and MySQL in XAMPP, then run Vite from the ServiceStore project folder. ${error.message || ''}`;
        $('#authError').classList.remove('d-none')
    }
}
async function showApp() {
    ensureMarketplaceShell();
    ensureAdminShell();
    $('#authView').classList.add('d-none');
    $('#appView').classList.remove('d-none');
    $('#currentUserLabel').textContent = `${state.user.name} · ${state.user.role}`;
    loadCart();
    const admin = isAdminUser();
    if (admin && ['store', 'cart'].includes(state.page)) state.page = 'overview';
    if (!admin && state.page === 'overview') state.page = 'store';
    const links = [
        ['overview', 'Overview', '▦'],
        ...(!admin ? [['store', 'Online store', '▧'], ['cart', `Cart (${cartItemCount()})`, '🛒']] : []),
        ['orders', admin ? 'All orders' : 'My orders', '▤'],
        ['appointments', admin ? 'Appointments' : 'My appointments', '▦'], ...(admin ? [
            ['inventory', 'Inventory', '▣'],
            ['customers', 'Customers', '♙']
        ] : [])
    ];
    $('#navLinks').innerHTML = links.map(([key, label, icon]) => `<a class="nav-link px-lg-3 ${state.page===key?'active':''}" href="#${key}" data-page="${key}">${icon} ${label}</a>`).join('');
    $('#navLinks').onclick = e => {
        const link = e.target.closest('[data-page]');
        if (link) {
            e.preventDefault();
            go(link.dataset.page)
        }
    };
    await renderPage()
}
async function go(page) {
    if (isAdminUser() && ['store', 'cart'].includes(page)) return;
    if (isAdminUser() && page==='account') return;
    if (!state.user && page === 'overview') page = 'store';
    if (!state.user && ['orders', 'tracking', 'account', 'appointments'].includes(page)) {
        openGuestAuth('login');
        return;
    }
    if (window.matchMedia('(max-width: 1100px)').matches) $('#appView').classList.remove('admin-sidebar-expanded');
    state.page = page;
    updateAdminNav();
    document.querySelectorAll('#navLinks .nav-link').forEach(a => a.classList.toggle('active', a.dataset.page === page));
    await renderPage()
}

function head(title, subtitle, action = '') {
    return `<div class="d-flex align-items-start justify-content-between gap-3 mb-4"><div><div class="eyebrow mb-1">WE DO QUALITY NOT QUANTITY</div><h1 class="page-title mb-1">${title}</h1><p class="page-subtitle mb-0">${subtitle}</p></div>${action}</div>`
}

function stat(label, value, note, icon) {
    return `<div class="col-6 col-xl-3"><div class="stat-card"><div class="d-flex justify-content-between stat-label">${label}<span>${icon}</span></div><div class="stat-value">${value}</div><div class="stat-note">${note}</div></div></div>`
}

function badge(status) {
    let cls = ['Delivered', 'Confirmed', 'Completed','Paid','Payment confirmed'].includes(status) ? 'green' : ['Pending', 'Processing', 'Shipped','Pending verification','Awaiting confirmation'].includes(status) ? 'amber' : ['Cancelled','Payment rejected','Rejected','Expired'].includes(status) ? 'red' : '';
    return `<span class="badge-status ${cls}">${esc(status)}</span>`
}

function panel(title, body, action = '') {
    return `<section class="panel mb-3"><div class="panel-head"><h2>${title}</h2>${action}</div>${body}</section>`
}

function table(headers, rows) {
    return `<div class="table-responsive"><table class="table table-hover mb-0"><thead><tr>${headers.map(h=>`<th>${h}</th>`).join('')}</tr></thead><tbody>${rows||`<tr><td colspan="${headers.length}" class="empty-state">Nothing here yet.</td></tr>`}</tbody></table></div>`
}
async function renderPage() {
    try {
        const views = {
            overview: overview,
            store: storePage,
            cart: cartPage,
            orders: ordersPage,
            tracking: orderTrackingPage,
            account: accountPage,
            payments: paymentsPage,
            appointments: appointmentsPage,
            inventory: inventoryPage,
            products: productsAdminPage,
            customers: customersPage,
            reviews: reviewsPage,
            promotions: promotionsPage,
            reports: reportsPage,
            settings: settingsPage,
            activity: activityPage
        };
        $('#pageContent').innerHTML = await views[state.page]();
        setupMarketplacePage()
    } catch (e) {
        $('#pageContent').innerHTML = `<div class="alert alert-danger">${esc(e.message)}</div>`
    }
}
async function overview() {
    if (isAdminUser()) return adminDashboardPage();
    const [p, o, a] = await Promise.all([api('products'), api('orders'), api('appointments')]);
    state.products = p.products;
    state.orders = o.orders;
    state.appointments = a.appointments;
    return head(`Welcome, ${esc(state.user.name)}`, 'Shop products or book a service visit.', `<button class="btn btn-primary" onclick="go('store')">Shop products</button>`) + `<div class="row g-3 mb-4">${stat('My orders',o.orders.length,'Your purchases','▤')}${stat('My appointments',a.appointments.length,'Scheduled visits','▦')}</div>` + appointmentsMini(a.appointments) + ordersPanel(o.orders.slice(0, 5), false) + productsGrid(p.products.slice(0, 3));
}

async function adminDashboardPage() {
    const data = await api('admin-dashboard', { query: { period: state.adminPeriod } });
    state.adminDashboard = data;
    setAdminNotifications(data.summary);
    const cards = [
        ['Today’s Sales', money(data.summary.today_sales), 'Paid orders today', '₱', 'mint'],
        ['Total Orders', Number(data.summary.total_orders).toLocaleString(), 'All time', '▤', 'blue'],
        ['Pending Orders', Number(data.summary.pending_orders).toLocaleString(), 'Awaiting payment verification', '◷', 'amber'],
        ['Low Stock Items', Number(data.summary.low_stock).toLocaleString(), 'Below 10 units', '⚠', 'rose'],
        ['New Customers', Number(data.summary.new_customers).toLocaleString(), 'Joined today', '♙', 'violet']
    ].filter(card=>card[0] !== 'Today’s Sales' || hasAdminPermission('reports.view'));
    const recent = data.recent_orders.map(o=>`<tr><td><b>#${o.id}</b><small class="admin-table-sub">${new Date(o.created_at).toLocaleString()}</small></td><td>${esc(o.customer)}</td><td class="admin-order-items">${esc(o.items)}</td>${hasAdminPermission('reports.view')?`<td><b>${money(o.total)}</b></td>`:''}<td>${badge(o.status)}</td><td><button class="admin-row-action" onclick="go('orders')" aria-label="View order">›</button></td></tr>`).join('');
    const top = data.best_sellers.map((p,i)=>`<div class="admin-best-row"><span class="admin-rank">${String(i+1).padStart(2,'0')}</span>${p.image_path?`<img src="${esc(p.image_path)}" alt="">`:`<span class="admin-best-icon">${esc(p.icon)}</span>`}<div><b>${esc(p.name)}</b><small>SKU ${esc(p.sku)}</small></div><strong>${Number(p.units_sold)}<small> sold</small></strong></div>`).join('') || '<div class="empty-state">No products to show yet.</div>';
    const low = data.low_stock_items.map(p=>`<div class="admin-low-row">${p.image_path?`<img src="${esc(p.image_path)}" alt="">`:`<span class="admin-best-icon">${esc(p.icon)}</span>`}<div><b>${esc(p.name)}</b><small>SKU ${esc(p.sku)}</small></div><span class="admin-stock-count ${Number(p.stock)===0?'out':''}">${p.stock} left</span></div>`).join('') || '<div class="admin-no-alerts">All active products have healthy stock.</div>';
    const bestPanel = hasAdminPermission('products.view') ? `<section class="admin-card"><div class="admin-card-heading"><div><h2>Best-selling products</h2><p>Ranked by units sold</p></div><button class="admin-text-link" onclick="go('products')">View products →</button></div><div class="admin-best-list">${top}</div></section>` : '';
    return `<div class="admin-page-heading"><div><span class="admin-eyebrow">STORE OVERVIEW</span><h1>Dashboard</h1><p>Here’s how your shop is performing today.</p></div><div class="admin-date-chip">◷ ${new Date().toLocaleDateString(undefined,{weekday:'short',month:'short',day:'numeric',year:'numeric'})}</div></div><div class="admin-summary-grid">${cards.map(([label,value,note,icon,color])=>`<section class="admin-stat-card"><div class="admin-stat-top"><span>${esc(label)}</span><i class="stat-${color}">${icon}</i></div><strong>${esc(value)}</strong><small>${esc(note)}</small></section>`).join('')}</div>${hasAdminPermission('reports.view')?`<section class="admin-card admin-sales-card"><div class="admin-card-heading"><div><h2>Sales overview</h2><p>Paid sales over time</p></div><div class="admin-period-tabs">${[['7d','7 days'],['30d','30 days'],['12m','12 months']].map(([id,label])=>`<button class="${state.adminPeriod===id?'active':''}" onclick="changeDashboardPeriod('${id}')">${label}</button>`).join('')}</div></div><div id="adminSalesChart">${salesChartMarkup(data.chart)}</div></section>`:''}<div class="admin-dashboard-columns ${hasAdminPermission('products.view')?'':'admin-dashboard-single'}">${bestPanel}<section class="admin-card"><div class="admin-card-heading"><div><h2>Low stock alerts</h2><p>Products with fewer than 10 units</p></div><button class="admin-text-link" onclick="go('inventory')">Manage stock →</button></div><div class="admin-low-list">${low}</div></section></div><section class="admin-card admin-recent-card"><div class="admin-card-heading"><div><h2>Recent orders</h2><p>Latest customer purchases</p></div><button class="admin-text-link" onclick="go('orders')">View all orders →</button></div>${table(['Order','Customer','Items',...(hasAdminPermission('reports.view')?['Total']:[]),'Status',''], recent)}</section>`
}

function salesChartMarkup(points) {
    const width = 900, height = 250, left = 42, right = 18, top = 18, bottom = 34, max = Math.max(1,...points.map(p=>Number(p.sales)||0)), chartWidth = width-left-right, chartHeight = height-top-bottom;
    const coords = points.map((p,i)=>({ x: left+(points.length<2?0:i*chartWidth/(points.length-1)), y: top+chartHeight-(Number(p.sales)||0)/max*chartHeight, label: p.label, value: Number(p.sales)||0 }));
    const path = coords.map((p,i)=>`${i?'L':'M'} ${p.x.toFixed(1)} ${p.y.toFixed(1)}`).join(' ');
    const area = `${path} L ${coords.at(-1)?.x ?? left} ${top+chartHeight} L ${coords[0]?.x ?? left} ${top+chartHeight} Z`;
    const labelEvery = points.length > 12 ? 5 : 1;
    const lines = [0,.5,1].map(r=>{const y=top+r*chartHeight;return `<g><line x1="${left}" y1="${y}" x2="${width-right}" y2="${y}" class="chart-gridline"/><text x="${left-8}" y="${y+4}" text-anchor="end" class="chart-y-label">${money(max*(1-r)).replace('PHP','₱').replace('.00','')}</text></g>`}).join('');
    const labels=coords.map((p,i)=>(i%labelEvery===0||i===coords.length-1)?`<text x="${p.x}" y="${height-8}" text-anchor="middle" class="chart-x-label">${esc(p.label)}</text>`:'').join('');
    return `<div class="sales-chart-wrap"><svg class="admin-sales-svg" viewBox="0 0 ${width} ${height}" role="img" aria-label="Sales chart"><defs><linearGradient id="salesFill" x1="0" x2="0" y1="0" y2="1"><stop offset="0%" stop-color="#f4a83d" stop-opacity=".25"/><stop offset="100%" stop-color="#f4a83d" stop-opacity="0"/></linearGradient></defs>${lines}<path d="${area}" fill="url(#salesFill)"/><path d="${path}" class="sales-line"/>${coords.map(p=>`<circle cx="${p.x}" cy="${p.y}" r="3.5" class="sales-dot"><title>${esc(p.label)}: ${money(p.value)}</title></circle>`).join('')}${labels}</svg></div>`
}

async function changeDashboardPeriod(period) {
    if (!['7d','30d','12m'].includes(period)) return;
    state.adminPeriod = period;
    try {
        const data = await api('admin-dashboard', { query: { period } });
        state.adminDashboard = { ...state.adminDashboard, ...data };
        const chart = $('#adminSalesChart');
        if (chart) chart.innerHTML = salesChartMarkup(data.chart);
        document.querySelectorAll('.admin-period-tabs button').forEach(button=>button.classList.toggle('active',button.textContent.trim() === ({'7d':'7 days','30d':'30 days','12m':'12 months'}[period])));
    } catch (error) {
        showAlert(error.message, 'danger');
    }
}

function appointmentsMini(list) {
    return panel('Upcoming service visits', `<div class="panel-body">${list.length?list.map(a=>`<div class="service-row"><div class="service-icon">${a.service.toLowerCase().includes('clean')?'✨':'🔧'}</div><div class="service-copy"><b>${esc(a.customer||state.user.name)} · ${esc(a.service)}</b><small>${esc(a.service_mode||'Home Service')} · ${esc(a.visit_date)} · ${esc(String(a.visit_time).slice(0,5))}</small></div>${badge(a.status)}</div>`).join(''):'<div class="empty-state">No service visits scheduled.</div>'}</div>`, `<button class="btn btn-sm btn-outline-secondary" onclick="go('appointments')">View schedule</button>`)
}

function ordersPanel(list, admin) {
    return panel(admin ? 'Recent orders' : 'My recent orders', table(['Order', 'Customer', 'Items', 'Date', 'Total', 'Status', ...(admin ? ['Update'] : [])], list.map(o => `<tr><td><b>#${o.id}</b></td><td>${esc(o.customer)}</td><td>${esc(o.items)}</td><td>${new Date(o.created_at).toLocaleDateString()}</td><td>${money(o.total)}</td><td>${badge(o.status)}</td>${admin?`<td><select class="form-select form-select-sm" onchange="updateOrder(${o.id},this.value)">${['Processing','Shipped','Delivered','Cancelled'].map(x=>`<option ${x===o.status?'selected':''}>${x}</option>`).join('')}</select></td>`:''}</tr>`).join('')), `<button class="btn btn-sm btn-outline-secondary" onclick="go('orders')">View all</button>`)
}

function productArt(p) {
    return p.image_path ? `<div class="product-art"><img src="${esc(p.image_path)}" alt="${esc(p.name)}" loading="lazy"></div>` : `<div class="product-art">${esc(p.icon)}</div>`
}

function storeProductCards(products) {
    return products.length ? products.map(p=>`<article class="market-product product-clickable" onclick="openProductDetails(${p.id})" role="button" tabindex="0" onkeydown="if(event.key==='Enter'||event.key===' '){event.preventDefault();openProductDetails(${p.id})}"><div class="market-product-image">${productArt(p)}${Number(p.old_price)>Number(p.price)?`<span class="market-discount">-${Math.round((1-Number(p.price)/Number(p.old_price))*100)}%</span>`:''}</div><div class="market-product-copy"><small class="market-product-category">${esc(p.category)}</small><h3 title="${esc(p.name)}">${esc(p.name)}</h3><div class="market-rating" aria-label="No customer reviews yet"><span>☆☆☆☆☆</span><small>New</small></div><div class="market-price">${money(p.price)}${Number(p.old_price)>Number(p.price)?` <del>${money(p.old_price)}</del>`:''}</div><small class="market-review-count">No reviews yet</small><button class="btn btn-warning market-add-button" onclick="event.stopPropagation();addProductToCart(${p.id})" ${Number(p.stock)<1?'disabled':''}>Add to cart</button></div></article>`).join('') : '<div class="empty-state market-empty">No products match this view. Try another category or search.</div>'
}

function filteredStoreProducts() {
    const query = state.productSearch.trim().toLocaleLowerCase();
    let products = state.products.filter(p => (state.storeCategory === 'All' || p.category === state.storeCategory) && (!query || [p.name, p.category, p.sku, p.description].some(value => String(value || '').toLocaleLowerCase().includes(query))));
    if (state.storeMode === 'deals') products = products.filter(p => Number(p.old_price) > Number(p.price));
    if (state.storeMode === 'best') products = [...products].sort((a,b) => Number(b.sold_count || 0) - Number(a.sold_count || 0));
    if (state.storeMode === 'new') products = [...products].sort((a,b) => String(b.created_at || '').localeCompare(String(a.created_at || '')));
    return products
}

function updateStoreListing() {
    const products = filteredStoreProducts();
    const title = $('#storeResultsTitle'),
        count = $('#storeResultsCount'),
        grid = $('#storeProductGrid');
    if (title) title.textContent = state.storeMode === 'deals' ? "Today's Deals" : state.storeMode === 'best' ? 'Best Sellers' : state.storeMode === 'new' ? 'New Arrivals' : state.storeCategory === 'All' ? 'All products' : state.storeCategory;
    if (count) count.textContent = `${products.length} ${products.length===1?'product':'products'}`;
    if (grid) grid.innerHTML = storeProductCards(products)
}

function searchProducts(query) {
    state.productSearch = query;
    updateStoreListing()
}

function marketHero(banners = []) {
    const imageSlides = banners.map((banner,index)=>`<div class="carousel-item ${index===0?'active':''}"><div class="market-hero-slide hero-electronics"><img class="market-hero-image" src="${esc(banner.image_path)}" alt="Store promotion ${index+1}"></div></div>`);
    const fallbackSlides = [`<div class="carousel-item active"><div class="market-hero-slide hero-electronics"></div></div>`,`<div class="carousel-item"><div class="market-hero-slide hero-essentials"></div></div>`,`<div class="carousel-item"><div class="market-hero-slide hero-service"></div></div>`];
    const slides = imageSlides.length ? imageSlides : fallbackSlides;
    const indicators = slides.map((_,index)=>`<button type="button" data-bs-target="#marketHeroCarousel" data-bs-slide-to="${index}" class="${index===0?'active':''}" ${index===0?'aria-current="true"':''} aria-label="Slide ${index+1}"></button>`).join('');
    return `<section class="market-hero" aria-label="Store promotions"><div id="marketHeroCarousel" class="carousel slide" data-bs-ride="carousel" data-bs-interval="6500"><div class="carousel-indicators">${indicators}</div><div class="carousel-inner">${slides.join('')}</div>${slides.length>1?`<button class="carousel-control-prev" type="button" data-bs-target="#marketHeroCarousel" data-bs-slide="prev" aria-label="Previous"><span class="carousel-control-prev-icon"></span></button><button class="carousel-control-next" type="button" data-bs-target="#marketHeroCarousel" data-bs-slide="next" aria-label="Next"><span class="carousel-control-next-icon"></span></button>`:''}</div></section>`
}

function marketProductSection(title, products, mode) {
    return `<section class="market-section"><div class="market-section-heading"><h2>${esc(title)}</h2><button onclick="setStoreMode('${mode}')">See more →</button></div><div class="market-product-row">${storeProductCards(products)}</div></section>`
}

function marketFooter() {
    return `<footer class="market-footer"><button class="market-back-top" onclick="window.scrollTo({top:0,behavior:'smooth'})">Back to top ↑</button><div class="market-footer-columns"><div><b>CORE COMPONENTS</b><p>Quality parts and helpful service for your home and setup.</p></div><div><b>Shop</b><a href="#store" onclick="event.preventDefault();setStoreMode('all')">All products</a><a href="#store" onclick="event.preventDefault();setStoreMode('best')">Best sellers</a><a href="#store" onclick="event.preventDefault();setStoreMode('new')">New arrivals</a></div><div><b>Your account</b><a href="#account" onclick="event.preventDefault();go('overview')">Account</a><a href="#orders" onclick="event.preventDefault();go('orders')">Orders</a><a href="#cart" onclick="event.preventDefault();go('cart')">Cart</a></div><div><b>Services</b><a href="#appointments" onclick="event.preventDefault();go('appointments')">Book a service</a><a href="#appointments" onclick="event.preventDefault();go('appointments')">Walk-in or home service</a></div></div><div class="market-footer-bottom">© ${new Date().getFullYear()} Core Components · PHP</div></footer>`
}

function setupMarketplacePage() {
    if (isAdminUser()) return;
    const select = $('#marketCategorySelect');
    if (select) {
        select.innerHTML = `<option value="All">All categories</option>${state.storeCategories.map(c=>`<option value="${esc(c.name)}">${esc(c.name)}</option>`).join('')}`;
        select.value = state.storeCategory;
    }
    const search = $('#marketSearchInput');
    if (search && search.value !== state.productSearch) search.value = state.productSearch;
    const carousel = $('#marketHeroCarousel');
    if (carousel && window.bootstrap?.Carousel) bootstrap.Carousel.getOrCreateInstance(carousel, { interval: 6500, ride: 'carousel', touch: true });
}

async function setStoreMode(mode) {
    state.storeMode = ['all','deals','best','new'].includes(mode) ? mode : 'all';
    state.storeCategory = 'All';
    if ($('#marketCategorySelect')) $('#marketCategorySelect').value = 'All';
    if (state.page !== 'store') await go('store');
    else await renderPage();
    if (state.storeMode !== 'all' || state.productSearch) $('#marketResults')?.scrollIntoView({ behavior: 'smooth', block: 'start' });
}

function addProductToCart(id) {
    const product = state.products.find(p => Number(p.id) === Number(id));
    if (!product) return;
    try {
        addToCart(product, 1);
        showAlert(`${product.name} added to your cart.`);
    } catch (error) {
        showAlert(error.message, 'danger');
    }
}

function storeCategoryTiles(products) {
    const all = state.storeCategories.map(category => ({
        name: category.name,
        items: products.filter(p => p.category === category.name),
        image: category.image_path || products.find(p => p.category === category.name && p.image_path)?.image_path,
        icon: products.find(p => p.category === category.name)?.icon || '▧'
    }));
    return `<div class="market-category-grid">${all.map((category,index)=>`<button type="button" class="market-category-card" onclick="filterStoreCategory(${index})">${category.image?`<img src="${esc(category.image)}" alt="" loading="lazy">`:`<span class="market-category-icon">${esc(category.icon)}</span>`}<b>${esc(category.name)}</b><span>Shop now →</span></button>`).join('')}</div>`
}

async function storePage() {
    const [{
        products
    }, {
        categories
    }, banner] = await Promise.all([api('products'), api('categories'), api('store-banner')]);
    state.products = products;
    state.storeCategories = categories;
    state.storeBanner = banner.banners || [];
    if (state.storeCategory !== 'All' && !state.storeCategories.some(c => c.name === state.storeCategory)) state.storeCategory = 'All';
    const matching = filteredStoreProducts(), best = [...products].sort((a,b) => Number(b.sold_count || 0) - Number(a.sold_count || 0)).slice(0,12), deals = products.filter(p => Number(p.old_price) > Number(p.price)), recommended = products.slice(0,12);
    const selectedTitle = state.storeMode === 'deals' ? "Today's Deals" : state.storeMode === 'best' ? 'Best Sellers' : state.storeMode === 'new' ? 'New Arrivals' : state.storeCategory === 'All' ? 'All products' : state.storeCategory;
    return `<div class="market-home">${marketHero(state.storeBanner)}<section class="market-section"><div class="market-section-heading"><h2>Shop by category</h2><button onclick="setStoreMode('all')">See all products →</button></div>${storeCategoryTiles(products)}</section>${marketProductSection('Best Sellers',best,'best')}${marketProductSection("Deals of the Day",deals,'deals')}${marketProductSection('Recommended for you',recommended,'all')}<section class="market-section" id="marketResults"><div class="market-section-heading"><h2 id="storeResultsTitle">${esc(selectedTitle)}</h2><span id="storeResultsCount">${matching.length} ${matching.length===1?'product':'products'}</span></div><div id="storeProductGrid" class="market-product-grid">${storeProductCards(matching)}</div></section>${marketFooter()}</div>`
}
async function filterStoreCategory(index) {
    const name = state.storeCategories[index]?.name;
    if (name === undefined) return;
    state.storeCategory = name;
    state.storeMode = 'all';
    if ($('#marketCategorySelect')) $('#marketCategorySelect').value = name;
    updateStoreListing();
    $('#marketResults')?.scrollIntoView({ behavior: 'smooth', block: 'start' })
}

function productsGrid(products) {
    return panel('Popular essentials', `<div class="panel-body"><div class="row g-3">${products.map(p=>`<div class="col-md-4"><div class="product-card product-clickable" onclick="openProductDetails(${p.id})" role="button" tabindex="0">${productArt(p)}<div class="product-body"><h3>${esc(p.name)}</h3><div class="d-flex justify-content-between"><b>${money(p.price)}</b><button class="btn btn-primary btn-sm" onclick="event.stopPropagation();buyProduct(${p.id})">Order</button></div></div></div></div>`).join('')}</div></div>`, `<button class="btn btn-sm btn-outline-secondary" onclick="go('store')">Shop all</button>`)
}
async function ordersPage() {
    const {
        orders
    } = await api('orders');
    state.orders = orders;
    const admin = isAdminUser();
    const visibleOrders = orders.filter(o=>!admin||!state.adminSearch||`${o.id} ${o.customer} ${o.items}`.toLocaleLowerCase().includes(state.adminSearch.toLocaleLowerCase()));
    return head(admin ? 'All orders' : 'My orders', admin ? 'Review fulfillment and order progress.' : 'Track orders and update rejected payment submissions.') + `<div class="panel">${table(['Order',...(admin?['Customer']:[]),'Items','Date','Total','Payment','Status',...(admin?['Update order']:[]),'Tracking','Receipt'],visibleOrders.map(o=>`<tr><td><b>#${o.id}</b></td>${admin?`<td>${esc(o.customer)}</td>`:''}<td>${esc(o.items)}</td><td>${new Date(o.created_at).toLocaleDateString()}</td><td>${money(o.total)}</td><td><small>${esc(o.payment_method||'Not recorded')}</small><br>${badge(o.payment_status||'Not recorded')}<small class="d-block">Ref: ${esc(o.reference_number||'—')}</small>${!admin&&o.status==='Payment rejected'?`<button class="btn btn-sm btn-link px-0" onclick="resubmitPaymentProof(${o.id},${Number(o.total)})">Upload corrected proof</button><small class="d-block text-danger">${esc(o.rejection_reason||'Payment proof needs correction.')}</small>`:''}</td><td>${badge(o.status)}</td>${admin?`<td><select class="form-select form-select-sm" onchange="updateOrder(${o.id},this.value)">${['Processing','Shipped','Delivered','Cancelled'].map(x=>`<option ${x===o.status?'selected':''}>${x}</option>`).join('')}</select></td>`:''}<td><button class="btn btn-sm btn-outline-primary" onclick="showOrderTracking(${o.id})">Track</button></td><td><button class="btn btn-sm btn-outline-secondary" onclick="openReceipt(${o.id})">Receipt</button></td></tr>`).join(''))}</div>`
}
async function paymentsPage(){const status=state.paymentFilter||'Pending',method=state.paymentMethodFilter||'',from=state.paymentDateFrom||'',to=state.paymentDateTo||'';const {payments}=await api('payments',{query:{status,method,from,to}});state.pendingPayments=payments;return `<div class="admin-page-heading"><div><span class="admin-eyebrow">MANUAL PAYMENT REVIEW</span><h1>Payments to verify ${status==='Pending'?`<span class="payment-pending-badge">${payments.length}</span>`:''}</h1><p>Review customer payment details and proof before confirming an order.</p></div></div><section class="admin-card payment-filters"><label>Status<select class="form-select" onchange="setPaymentFilter('paymentFilter',this.value)">${['Pending','Approved','Rejected','All'].map(x=>`<option ${x===status?'selected':''}>${x}</option>`)}</select></label><label>Method<select class="form-select" onchange="setPaymentFilter('paymentMethodFilter',this.value)"><option value="">All methods</option>${['Debit Card (Bank Transfer)','GCash','Maya'].map(x=>`<option ${x===method?'selected':''}>${x}</option>`)}</select></label><label>From<input class="form-control" type="date" value="${esc(from)}" onchange="setPaymentFilter('paymentDateFrom',this.value)"></label><label>To<input class="form-control" type="date" value="${esc(to)}" onchange="setPaymentFilter('paymentDateTo',this.value)"></label></section><section class="admin-card admin-recent-card">${table(['Order','Customer','Method','Amount','Reference','Date submitted','Proof','Review','Verified by'],payments.map(p=>`<tr><td><b>#${p.id}</b></td><td>${esc(p.customer)}<small class="d-block">${esc(p.billing_email)}</small></td><td>${esc(p.payment_method)}</td><td>${money(p.amount_paid)}<small class="d-block">Expected ${money(p.total)}</small></td><td>${esc(p.reference_number||'—')}${Number(p.duplicate_reference)?'<span class="duplicate-reference">Duplicate</span>':''}</td><td>${p.submitted_at?new Date(p.submitted_at).toLocaleString():'—'}</td><td><button class="payment-thumb-button" onclick="openPaymentReview(${p.id})">${p.proof_extension?.toLowerCase()==='.pdf'?'PDF':`<img class="payment-proof-thumb" src="api.php?action=payment-proof&id=${p.id}" alt="Payment proof thumbnail">`}</button></td><td>${p.status==='Pending verification'?`<button class="btn btn-sm btn-primary" onclick="openPaymentReview(${p.id})">Review</button>`:badge(p.status)}</td><td>${p.verified_by_name?`${esc(p.verified_by_name)}<small class="d-block">${new Date(p.verified_at).toLocaleString()}</small>`:'—'}</td></tr>`).join(''))}</section>`}
async function setPaymentFilter(key,value){state[key]=value;await go('payments')}
function openPaymentReview(id){
    const p=state.pendingPayments?.find(x=>Number(x.id)===Number(id));if(!p)return;
    const mismatch=Math.abs(Number(p.total)-Number(p.amount_paid))>.009;
    const proof=`api.php?action=payment-proof&id=${p.id}`;
    const preview=p.proof_extension?.toLowerCase()==='.pdf'?`<iframe class="review-proof-pdf" src="${proof}" title="Payment proof PDF"></iframe>`:`<img class="review-proof-image" src="${proof}" alt="Customer payment proof">`;
    const actions=p.status==='Pending verification'?`<div class="payment-review-actions"><button type="button" class="btn btn-outline-danger" onclick="rejectManualPayment(${p.id})">Reject payment</button><button type="button" class="btn btn-primary" onclick="approveManualPayment(${p.id})">Approve payment</button></div>`:'';
    const root=$('#appModal');
    openModal(`Review order #${p.id}`,`<div class="payment-review-layout"><div class="review-proof-frame">${preview}</div><div class="payment-review-details">${mismatch?'<div class="payment-review-warning">Amount mismatch. Check this proof carefully.</div>':''}${Number(p.duplicate_reference)?'<div class="payment-review-warning">Duplicate reference number also appears on another order.</div>':''}<dl class="detail-spec-list"><dt>Customer</dt><dd>${esc(p.customer)} · ${esc(p.billing_email)}</dd><dt>Method</dt><dd>${esc(p.payment_method)}</dd><dt>Reference</dt><dd>${esc(p.reference_number||'—')}</dd><dt>Expected amount</dt><dd><b>${money(p.total)}</b></dd><dt>Customer amount</dt><dd><b>${money(p.amount_paid)}</b></dd><dt>Paid at</dt><dd>${p.payment_date?new Date(p.payment_date).toLocaleString():'—'}</dd><dt>Submitted</dt><dd>${p.submitted_at?new Date(p.submitted_at).toLocaleString():'—'}</dd>${p.note?`<dt>Customer note</dt><dd>${esc(p.note)}</dd>`:''}${p.verified_by_name?`<dt>Verified by</dt><dd>${esc(p.verified_by_name)} · ${new Date(p.verified_at).toLocaleString()}</dd>`:''}${p.rejection_reason?`<dt>Decision reason</dt><dd>${esc(p.rejection_reason)}</dd>`:''}</dl></div></div>${actions}`,'Close',async()=>{});
    root.classList.add('payment-review-modal');
    root.addEventListener('hidden.bs.modal',()=>root.classList.remove('payment-review-modal'),{once:true});
    $('#modalSubmit').classList.add('d-none');
}
async function approveManualPayment(id){try{const r=await api('payments',{method:'PATCH',body:JSON.stringify({id,decision:'approve'})});bootstrap.Modal.getInstance($('#appModal')).hide();showAlert(r.email_sent?'Payment approved. Confirmation email sent.':'Payment approved. Email could not be sent; check outgoing mail settings.',r.email_sent?'success':'warning');await go('payments')}catch(e){showAlert(e.message,'danger')}}
function rejectManualPayment(id){openModal('Reject payment proof',`<div class="mb-3"><label class="form-label">Reason</label><select class="form-select" name="reason" required><option value="">Choose a reason</option><option>Wrong amount</option><option>Unclear screenshot</option><option>Invalid reference</option><option>Duplicate reference</option><option>Other</option></select></div>${field('Additional details (optional)','detail','text',false,'maxlength="180"')}`,'Reject payment',async v=>{const reason=v.detail?`${v.reason}: ${v.detail}`:v.reason;const r=await api('payments',{method:'PATCH',body:JSON.stringify({id,decision:'reject',reason})});showAlert(r.email_sent?'Payment rejected. Customer notified by email.':'Payment rejected. Email could not be sent.',r.email_sent?'success':'warning');await go('payments')})}
async function showOrderTracking(id){state.selectedOrderId=Number(id);await go('tracking')}
async function orderTrackingPage(){const {orders}=await api('orders');state.orders=orders;const o=orders.find(x=>Number(x.id)===Number(state.selectedOrderId));if(!o)return head('Order tracking','This order could not be found.',`<button class="btn btn-outline-secondary" onclick="go('orders')">Back to orders</button>`);const steps=['Pending verification','Payment confirmed','Processing','Shipped','Delivered'];const current=o.status==='Payment rejected'?-1:Math.max(0,steps.indexOf(o.status));const progress=steps.map((s,i)=>`<div class="tracking-step ${current>=i?'done':''}"><i>${current>=i?'✓':i+1}</i><b>${s}</b></div>`).join('');return head(`Order #${o.id}`,'Follow your payment review and delivery progress.',`<button class="btn btn-outline-secondary" onclick="go('orders')">Back to orders</button>`)+`<section class="admin-card order-tracking-page"><div class="tracking-current">Current status ${badge(o.status)}</div>${o.status==='Payment rejected'?`<div class="payment-review-warning">Payment rejected: ${esc(o.rejection_reason||'Please upload corrected payment proof.')}</div><button class="btn btn-primary mb-3" onclick="resubmitPaymentProof(${o.id},${Number(o.total)})">Upload corrected proof</button>`:''}<div class="order-tracking">${o.status==='Payment rejected'?`<div class="tracking-step rejected"><i>!</i><b>Payment rejected</b></div>`:progress}</div><div class="tracking-order-summary"><div><small>Items</small><b>${esc(o.items)}</b></div><div><small>Payment method</small><b>${esc(o.payment_method)}</b></div><div><small>Reference number</small><b>${esc(o.reference_number||'—')}</b></div><div><small>Amount</small><b>${money(o.total)}</b></div><div><small>Payment status</small>${badge(o.payment_status)}</div><div><small>Order date</small><b>${new Date(o.created_at).toLocaleString()}</b></div></div><button class="btn btn-outline-secondary mt-3" onclick="openReceipt(${o.id})">View order receipt</button></section>`}
function resubmitPaymentProof(orderId,total){openModal('Upload corrected payment proof',`${field('Reference number','reference_number','text',true,'maxlength="120"')}${field('Amount paid','amount_paid','number',true,`step="0.01" value="${Number(total).toFixed(2)}"`)}${field('Payment date and time','payment_date','datetime-local')}<div class="mb-3"><label class="form-label">New proof of payment (JPG, PNG, PDF · max 5 MB)</label><input class="form-control" name="proof" type="file" accept="image/jpeg,image/png,application/pdf" required></div>${field('Optional note','payment_note','text',false,'maxlength="500"')}`,'Resubmit proof',async(v,form)=>{const fd=new FormData(form);fd.set('order_id',orderId);await api('payment-resubmit',{method:'POST',body:fd});showAlert('Replacement proof submitted for manual review.');await renderPage()})}
async function appointmentsPage() {
    const {
        appointments
    } = await api('appointments');
    state.appointments = appointments;
    const admin = isAdminUser();
    const action = admin ? '' : `<button class="btn btn-primary" onclick="openAppointment()">＋ Book appointment</button>`;
    return head(admin ? 'Appointments' : 'My appointments', admin ? 'Schedule and manage cleaning or troubleshooting visits.' : 'View your appointments and book a new service.', action) + (admin ? calendar(appointments) : appointmentsMini(appointments)) + (admin ? panel('All scheduled appointments', table(['Customer', 'Service', 'Service type', 'Date', 'Time', 'Address', 'Status', 'Update'], appointments.map(a => `<tr><td>${esc(a.customer)}</td><td>${esc(a.service)}</td><td>${esc(a.service_mode||'Home Service')}</td><td>${esc(a.visit_date)}</td><td>${esc(String(a.visit_time).slice(0,5))}</td><td>${esc(a.address||'—')}</td><td>${badge(a.status)}</td><td><select class="form-select form-select-sm" onchange="updateAppointment(${a.id},this.value)">${['Pending','Confirmed','Completed','Cancelled'].map(x=>`<option ${x===a.status?'selected':''}>${x}</option>`).join('')}</select></td></tr>`).join(''))) : '')
}

function calendar(appointments) {
    const now = new Date(),
        first = new Date(now.getFullYear(), now.getMonth(), 1),
        offset = first.getDay(),
        count = new Date(now.getFullYear(), now.getMonth() + 1, 0).getDate();
    let cells = Array.from({
        length: 42
    }, (_, i) => {
        const n = i - offset + 1,
            d = new Date(now.getFullYear(), now.getMonth(), n),
            valid = n > 0 && n <= count,
            key = `${d.getFullYear()}-${String(d.getMonth()+1).padStart(2,'0')}-${String(d.getDate()).padStart(2,'0')}`,
            items = appointments.filter(a => a.visit_date === key);
        return `<div class="calendar-day ${valid?'':'text-secondary opacity-50'}"><b>${d.getDate()}</b>${items.map(a=>`<div class="calendar-event ${a.service.toLowerCase().includes('trouble')?'tech':''}">${esc(String(a.visit_time).slice(0,5))} ${esc(a.customer)}</div>`).join('')}</div>`
    }).join('');
    return `<section class="panel mb-3"><div class="panel-head"><h2>${first.toLocaleDateString(undefined,{month:'long',year:'numeric'})} calendar</h2></div><div class="panel-body overflow-auto"><div class="calendar-grid">${['Sun','Mon','Tue','Wed','Thu','Fri','Sat'].map(x=>`<div class="calendar-head">${x}</div>`).join('')}${cells}</div></div></section>`
}
async function inventoryPage() {
    const [{
        products
    }, {
        categories
    }] = await Promise.all([api('inventory'), api('categories')]);
    state.products = products;
    state.shopCategories = categories;
    const visibleProducts = products.filter(p=>!state.adminSearch||`${p.name} ${p.sku} ${p.category}`.toLocaleLowerCase().includes(state.adminSearch.toLocaleLowerCase()));
    return `<div class="admin-page-heading"><div><span class="admin-eyebrow">CATALOG</span><h1>Inventory</h1><p>Update stock levels and shop categories.</p></div><button class="btn btn-warning" onclick="openProduct()">＋ Add product</button></div>${categoryAdminPanel(categories)}<section class="admin-card"><div class="admin-card-heading"><div><h2>Stock levels</h2><p>${visibleProducts.length} active products</p></div><button class="admin-text-link" onclick="go('products')">Product catalog →</button></div>${table(['Product','SKU','Category','Price','Stock','Availability','Adjust','Delete'],visibleProducts.map(p=>`<tr><td><div class="d-flex align-items-center gap-2">${p.image_path?`<img class="inventory-thumb" src="${esc(p.image_path)}" alt="">`:`<span>${esc(p.icon)}</span>`}<b>${esc(p.name)}</b></div></td><td>${esc(p.sku)}</td><td>${esc(p.category)}</td><td>${money(p.price)}</td><td>${p.stock}</td><td>${Number(p.stock)<10?'<span class="badge-status amber">Low stock</span>':'<span class="badge-status green">In stock</span>'}</td><td><button class="btn btn-sm btn-outline-secondary" onclick="adjustStock(${p.id},-1)">−</button> <button class="btn btn-sm btn-outline-secondary" onclick="adjustStock(${p.id},1)">＋</button></td><td><button class="btn btn-sm btn-outline-danger" onclick="deleteProduct(${p.id})">Delete</button></td></tr>`).join(''))}</section>`
}

async function productsAdminPage() {
    const { products } = await api('inventory');
    state.products = products;
    const visible = products.filter(p=>!state.adminSearch||`${p.name} ${p.sku} ${p.category}`.toLocaleLowerCase().includes(state.adminSearch.toLocaleLowerCase()));
    return `<div class="admin-page-heading"><div><span class="admin-eyebrow">CATALOG</span><h1>Products</h1><p>Manage the products listed in your online store.</p></div><button class="btn btn-warning" onclick="openProduct()">＋ Add product</button></div><section class="admin-card admin-recent-card"><div class="admin-card-heading"><div><h2>Product catalog</h2><p>${visible.length} active products</p></div><button class="admin-text-link" onclick="go('inventory')">Manage stock →</button></div>${table(['Product','SKU','Category','Price','Previous price','Stock','Actions'],visible.map(p=>`<tr><td><div class="d-flex align-items-center gap-2">${p.image_path?`<img class="inventory-thumb" src="${esc(p.image_path)}" alt="">`:`<span>${esc(p.icon)}</span>`}<b>${esc(p.name)}</b></div></td><td>${esc(p.sku)}</td><td>${esc(p.category)}</td><td>${money(p.price)}</td><td>${Number(p.old_price)>Number(p.price)?`<del>${money(p.old_price)}</del>`:'—'}</td><td>${p.stock}</td><td><button class="btn btn-sm btn-outline-danger" onclick="deleteProduct(${p.id})">Remove</button></td></tr>`).join(''))}</section>`
}

async function reviewsPage() {
    return `<div class="admin-page-heading"><div><span class="admin-eyebrow">CUSTOMER FEEDBACK</span><h1>Reviews</h1><p>Customer ratings and product feedback.</p></div></div><section class="admin-card"><div class="admin-empty-feature"><span>☆</span><h2>Reviews are not enabled yet</h2><p>This shop currently does not collect product reviews, so no ratings or review counts are available to show.</p></div></section>`
}

async function promotionsPage() {
    const [{ banners }, { products }] = await Promise.all([api('store-banner'), api('inventory')]);
    state.storeBanner = banners || [];
    const deals = products.filter(p=>Number(p.old_price)>Number(p.price));
    return `<div class="admin-page-heading"><div><span class="admin-eyebrow">STORE MARKETING</span><h1>Promotions</h1><p>Manage slideshow banners and current product markdowns.</p></div><button class="btn btn-warning" onclick="openStoreBanner()">＋ Add banner slide</button></div>${storeBannerPanel(banners || [])}<section class="admin-card"><div class="admin-card-heading"><div><h2>Product deals</h2><p>Discounts use the previous price entered on a product.</p></div><button class="admin-text-link" onclick="go('products')">Go to products →</button></div>${deals.length?`<div class="admin-low-list">${deals.map(p=>`<div class="admin-low-row">${p.image_path?`<img src="${esc(p.image_path)}" alt="">`:`<span class="admin-best-icon">${esc(p.icon)}</span>`}<div><b>${esc(p.name)}</b><small>${Math.round((1-Number(p.price)/Number(p.old_price))*100)}% off</small></div><span class="admin-stock-count">${money(p.price)}</span></div>`).join('')}</div>`:'<div class="admin-empty-feature compact"><span>◇</span><h2>No active markdowns</h2><p>Add a product with a previous price higher than its current price to show a deal.</p></div>'}</section>`
}

async function reportsPage() {
    const data = await api('admin-dashboard', { query: { period: state.adminPeriod, scope: 'reports' } });
    setAdminNotifications(data.summary);
    return `<div class="admin-page-heading"><div><span class="admin-eyebrow">BUSINESS INSIGHTS</span><h1>Reports</h1><p>Sales and order performance from your store data.</p></div></div><div class="admin-summary-grid report-summary-grid">${[['Paid sales today',money(data.summary.today_sales)],['Total orders',data.summary.total_orders],['Orders awaiting payment verification',data.summary.pending_orders],['New customers today',data.summary.new_customers]].map(([label,value])=>`<section class="admin-stat-card"><div class="admin-stat-top"><span>${label}</span></div><strong>${value}</strong></section>`).join('')}</div><section class="admin-card admin-sales-card"><div class="admin-card-heading"><div><h2>Sales report</h2><p>Paid orders · PHP</p></div><div class="admin-period-tabs">${[['7d','7 days'],['30d','30 days'],['12m','12 months']].map(([id,label])=>`<button class="${state.adminPeriod===id?'active':''}" onclick="changeDashboardPeriod('${id}')">${label}</button>`).join('')}</div></div><div id="adminSalesChart">${salesChartMarkup(data.chart)}</div></section><section class="admin-card"><div class="admin-card-heading"><div><h2>Top products</h2><p>Ranked by paid, non-cancelled units</p></div></div>${table(['Product','SKU','Units sold'],data.best_sellers.map(p=>`<tr><td>${esc(p.name)}</td><td>${esc(p.sku)}</td><td>${p.units_sold}</td></tr>`).join(''))}</section>`
}

async function settingsPage() {
    const [security, team, paymentInfo] = await Promise.all([api('security-2fa'), state.user.role === 'Owner' ? api('admin-users') : Promise.resolve({ users: [] }), state.user.role === 'Owner' ? api('payment-info') : Promise.resolve({settings:{}})]);
    state.teamUsers=team.users||[];
    state.paymentSettings=paymentInfo.settings||{};
    const teamPanel = state.user.role === 'Owner' ? `<section class="admin-card"><div class="admin-card-heading"><div><h2>Team access</h2><p>Owner: all access · Manager: products, customers, reports & promotions · Staff: choose the features they can access.</p></div><button class="btn btn-sm btn-warning" onclick="openStaffUser()">＋ Add staff</button></div>${table(['Name','Email','Role','Privileges','Two-factor','Change role'],team.users.map(person=>`<tr><td><b>${esc(person.name)}</b></td><td>${esc(person.email)}</td><td>${esc(person.role)}</td><td>${person.role==='Staff'?`<div>${Number(person.permissions_customized)?esc((person.permissions||[]).map(p=>staffPrivilegeLabels[p]||p).filter((v,i,a)=>a.indexOf(v)===i).join(', ')||'No access'):'Default role access'}</div><button class="btn btn-sm btn-outline-primary mt-1" onclick="editStaffPermissions(${person.id})">Edit privileges</button>`:'Default role access'}</td><td>${Number(person.totp_enabled)?'<span class="badge-status green">Enabled</span>':'<span class="badge-status amber">Off</span>'}</td><td><select class="form-select form-select-sm" ${Number(person.id)===Number(state.user.id)?'disabled':''} onchange="setStaffRole(${person.id},this.value)">${['Owner','Manager','Staff','Customer'].map(role=>`<option ${role===person.role?'selected':''}>${role}</option>`).join('')}</select></td></tr>`).join(''))}</section>` : '';
    const s=paymentInfo.settings||{};
    const paymentSettingsPanel=state.user.role==='Owner'?`<section class="admin-card payment-settings-card"><div class="admin-card-heading"><div><h2>Customer payment details</h2><p>These store accounts and QR images appear at checkout.</p></div></div><form id="paymentSettingsForm" onsubmit="savePaymentSettings(event)" class="payment-settings-form"><h3>Debit card bank transfer</h3>${field('Bank name','bank_name','text',false,`maxlength="120" value="${esc(s.bank_name||'')}"`)}${field('Account name','bank_account_name','text',false,`maxlength="120" value="${esc(s.bank_account_name||'')}"`)}${field('Account number','bank_account_number','text',false,`maxlength="80" value="${esc(s.bank_account_number||'')}"`)}<h3>GCash</h3>${field('Account name','gcash_name','text',false,`maxlength="120" value="${esc(s.gcash_name||'')}"`)}${field('Mobile number','gcash_number','text',false,`maxlength="40" value="${esc(s.gcash_number||'')}"`)}<label class="form-label">GCash QR image (JPG, PNG, WebP up to 5 MB)</label><input class="form-control mb-3" type="file" name="gcash_qr" accept="image/jpeg,image/png,image/webp">${s.gcash_qr?`<img class="payment-settings-qr" src="${esc(s.gcash_qr)}" alt="Current GCash QR">`:''}<h3>Maya</h3>${field('Account name','maya_name','text',false,`maxlength="120" value="${esc(s.maya_name||'')}"`)}${field('Mobile number','maya_number','text',false,`maxlength="40" value="${esc(s.maya_number||'')}"`)}<label class="form-label">Maya QR image (JPG, PNG, WebP up to 5 MB)</label><input class="form-control mb-3" type="file" name="maya_qr" accept="image/jpeg,image/png,image/webp">${s.maya_qr?`<img class="payment-settings-qr" src="${esc(s.maya_qr)}" alt="Current Maya QR">`:''}<button class="btn btn-warning" type="submit">Save payment details</button></form></section>`:'';
    return `<div class="admin-page-heading"><div><span class="admin-eyebrow">ACCOUNT</span><h1>Settings & security</h1><p>Protect your administrator account and manage access.</p></div></div><div class="admin-settings-grid"><section class="admin-card"><div class="admin-card-heading"><div><h2>Admin profile</h2><p>Signed-in administrator</p></div></div><div class="admin-profile-detail"><span class="admin-profile-avatar large">${esc(state.user.name.slice(0,1).toUpperCase())}</span><div><b>${esc(state.user.name)}</b><small>${esc(state.user.email)}</small><small>${esc(state.user.role)}</small></div></div><button class="btn btn-outline-secondary" onclick="document.querySelector('#logoutBtn').click()">Sign out</button></section><section class="admin-card"><div class="admin-card-heading"><div><h2>Sign-in security</h2><p>PHP password hashing · 30-minute idle timeout · 15-minute session rotation</p></div></div><div class="admin-security-actions"><div><b>Authenticator two-factor</b><small>${security.enabled?'Extra sign-in verification is enabled.':'Add an authenticator app code at sign-in.'}</small></div>${security.enabled?`<button class="btn btn-sm btn-outline-danger" onclick="disableAdminTwoFactor()">Turn off</button>`:`<button class="btn btn-sm btn-warning" onclick="beginAdminTwoFactor()">Set up 2FA</button>`}<button class="btn btn-sm btn-outline-secondary" onclick="changeAdminPassword()">Change password</button></div></section></div>${paymentSettingsPanel}${teamPanel}`
}
async function savePaymentSettings(event){event.preventDefault();const form=event.currentTarget,button=form.querySelector('[type="submit"]');button.disabled=true;try{await api('payment-settings',{method:'POST',body:new FormData(form)});showAlert('Customer payment details saved.');await renderPage()}catch(error){showAlert(error.message,'danger')}finally{button.disabled=false}}

async function activityPage() {
    const { activities } = await api('activity-log', { query: { limit: 100 } });
    return `<div class="admin-page-heading"><div><span class="admin-eyebrow">SECURITY & AUDIT</span><h1>Activity log</h1><p>Recent admin actions and automatic payment order expiry events.</p></div></div><section class="admin-card admin-recent-card"><div class="admin-card-heading"><div><h2>Recent activity</h2><p>${activities.length} latest events</p></div></div>${table(['Time','Person','Role','Action','Item','Details','IP address'],activities.map(item=>`<tr><td>${new Date(item.created_at).toLocaleString()}</td><td><b>${esc(item.actor_name)}</b></td><td>${esc(item.actor_role)}</td><td>${esc(item.action)}</td><td>${esc(item.entity)}${item.entity_id?` #${esc(item.entity_id)}`:''}</td><td>${esc(item.details||'—')}</td><td>${esc(item.ip_address||'—')}</td></tr>`).join(''))}</section>`
}

function openStaffUser() {
    const privileges=['orders.view','orders.manage','products.view','products.create','inventory.view','inventory.manage','customers.view','promotions.manage','reports.view','appointments.view','appointments.manage'];
    const privilegeOptions=privileges.map(permission=>`<label class="staff-privilege-option"><input type="checkbox" name="permissions" value="${permission}" ${['orders.view','orders.manage','inventory.view','inventory.manage','appointments.view','appointments.manage'].includes(permission)?'checked':''}><span>${staffPrivilegeLabels[permission]}</span></label>`).join('');
    openModal('Add team member', `<div id="modalFormError" class="alert alert-danger d-none"></div>${field('Full name','name','text',true,'maxlength="120" autocomplete="name"')}${field('Email or sign-in name (e.g. staff@demo)','email','text',true,'maxlength="190" autocomplete="username" inputmode="email" pattern="[^\\s@]+@[^\\s@]+" title="Enter a name with one @ sign, such as staff@demo or name@example.com"') }<div class="mb-3"><label class="form-label">Role</label><select class="form-select" id="newTeamRole" name="role"><option>Staff</option><option>Manager</option></select></div><fieldset id="staffPrivileges" class="staff-privileges mb-3"><legend>Staff privileges</legend><p>Select the sections and actions this staff account can use.</p><div class="staff-privilege-grid">${privilegeOptions}</div></fieldset>${field('Temporary password (12+ characters)','password','password',true,'minlength="12" autocomplete="new-password"')}`, 'Create account', async (values,form)=>{
        values.permissions=Array.from(new FormData(form).getAll('permissions'));
        await api('admin-users',{method:'POST',body:JSON.stringify(values)});
        showAlert('Team account created. Share its temporary password securely and ask the person to change it after signing in.');
    });
    const roleSelect=$('#newTeamRole'),privilegesPanel=$('#staffPrivileges');
    roleSelect.addEventListener('change',()=>privilegesPanel.classList.toggle('d-none',roleSelect.value!=='Staff'));
}

function editStaffPermissions(id) {
    const person=state.teamUsers.find(user=>Number(user.id)===Number(id));
    if(!person||person.role!=='Staff')return;
    const privileges=['orders.view','orders.manage','products.view','products.create','inventory.view','inventory.manage','customers.view','promotions.manage','reports.view','appointments.view','appointments.manage'];
    const existing=Number(person.permissions_customized)?(person.permissions||[]):['orders.view','orders.manage','inventory.view','inventory.manage','appointments.view','appointments.manage'];
    const options=privileges.map(permission=>`<label class="staff-privilege-option"><input type="checkbox" name="permissions" value="${permission}" ${existing.includes(permission)?'checked':''}><span>${staffPrivilegeLabels[permission]}</span></label>`).join('');
    openModal(`Edit privileges · ${esc(person.name)}`,`<div id="modalFormError" class="alert alert-danger d-none"></div><fieldset class="staff-privileges"><legend>Staff privileges</legend><p>Changes take effect on the staff member’s next request.</p><div class="staff-privilege-grid">${options}</div></fieldset>`,'Save privileges',async(_values,form)=>{
        const permissions=Array.from(new FormData(form).getAll('permissions'));
        await api('admin-users',{method:'PATCH',body:JSON.stringify({id:Number(id),permissions})});
        showAlert('Staff privileges updated.');
    });
}

const staffPrivilegeLabels={'orders.view':'View orders','orders.manage':'Update order and payment status','products.view':'View products','products.create':'Add products','inventory.view':'View inventory','inventory.manage':'Adjust stock and remove products','customers.view':'View customers','promotions.manage':'Manage store banners and promotions','reports.view':'View sales reports','appointments.view':'View appointments','appointments.manage':'Manage appointments'};

async function setStaffRole(id, role) {
    try {
        await api('admin-users',{method:'PATCH',body:JSON.stringify({id,role})});
        showAlert('Team role updated.');
        await renderPage();
    } catch(error) { showAlert(error.message,'danger'); await renderPage(); }
}

async function beginAdminTwoFactor() {
    try {
        const { secret } = await api('security-2fa',{method:'POST',body:JSON.stringify({task:'begin'})});
        openModal('Set up authenticator', `<p class="text-secondary small">In your authenticator app, add an account using this secret key. Then enter the 6-digit code it generates.</p><label class="form-label">Secret key</label><div class="security-secret">${esc(secret)}</div>${field('6-digit verification code','code','text',true,'inputmode="numeric" pattern="[0-9]{6}" maxlength="6" autocomplete="one-time-code"')}`, 'Verify and enable', async values=>{
            await api('security-2fa',{method:'POST',body:JSON.stringify({task:'enable',code:values.code})});
            showAlert('Two-factor authentication is enabled.');
        });
    } catch(error) { showAlert(error.message,'danger'); }
}

function disableAdminTwoFactor() {
    openModal('Turn off authenticator verification', field('Current password','password','password',true,'autocomplete="current-password"')+field('Current 6-digit authenticator code','code','text',true,'inputmode="numeric" pattern="[0-9]{6}" maxlength="6" autocomplete="one-time-code"'), 'Turn off 2FA', async values=>{
        await api('security-2fa',{method:'POST',body:JSON.stringify({task:'disable',...values})});
        showAlert('Two-factor authentication is disabled.');
    });
}

function changeAdminPassword() {
    openModal('Change admin password', field('Current password','current_password','password',true,'autocomplete="current-password"')+field('New password (12+ characters)','new_password','password',true,'minlength="12" autocomplete="new-password"'), 'Update password', async values=>{
        await api('security-2fa',{method:'POST',body:JSON.stringify({task:'change-password',...values})});
        showAlert('Password changed.');
    });
}

function storeBannerPanel(banners = []) {
    const content = banners.length ? `<div class="admin-banner-grid">${banners.map((banner,index)=>`<article class="admin-banner-item"><img src="${esc(banner.image_path)}" alt="Store slideshow banner ${index+1}"><div><b>Slide ${index+1}</b><button type="button" class="btn btn-sm btn-outline-danger" onclick="deleteStoreBanner(${Number(banner.id)})">Remove</button></div></article>`).join('')}</div>` : '<div class="banner-admin-empty">No slideshow pictures yet. Add a wide image to start the carousel.</div>';
    return panel('Store slideshow banners', `<div class="panel-body"><p class="text-secondary small">Add several pictures to rotate through on the customer homepage. Use wide JPG, PNG, or WebP images up to 5 MB each.</p>${content}<button class="btn btn-sm btn-outline-primary mt-3" onclick="openStoreBanner()">＋ Add banner slide</button></div>`)
}

function categoryAdminPanel(categories) {
    return panel('Shop categories', `<div class="panel-body"><div class="row g-3">${categories.map((c,index)=>`<div class="col-6 col-md-4 col-xl-3"><div class="category-admin-card"><div class="category-admin-copy"><b>${esc(c.name)}</b><small>${c.product_count} ${Number(c.product_count)===1?'item':'items'}</small><div class="d-flex flex-wrap gap-2 mt-2"><button class="btn btn-sm btn-outline-primary" onclick="openCategoryName(${index})">Edit name</button><button class="btn btn-sm btn-outline-danger" onclick="deleteCategory(${index})">Delete</button></div></div></div></div>`).join('')||'<div class="empty-state">Add a product to create a shop category.</div>'}</div><p class="text-secondary small mt-3 mb-0">Deleting a category removes its products from inventory and the store. Past order receipts are kept.</p></div>`)
}
function toggleMarketAccountMenu(close=false){const menu=$('#marketAccountMenu'),trigger=$('[data-market-account-toggle]');if(!menu)return;const open=!close&&menu.classList.contains('d-none');menu.classList.toggle('d-none',!open);trigger?.setAttribute('aria-expanded',String(open))}
document.addEventListener('click',event=>{const trigger=event.target.closest?.('[data-market-account-toggle]');if(trigger){event.preventDefault();toggleMarketAccountMenu();return}const route=event.target.closest?.('[data-market-account-route]');if(route){const page=route.dataset.marketAccountRoute;toggleMarketAccountMenu(true);if(page==='overview'||page==='account')void go(page);else if(page==='logout')document.querySelector('#logoutBtn')?.click();return}if(!event.target.closest?.('.market-account-wrap'))toggleMarketAccountMenu(true)});
document.addEventListener('keydown',event=>{if(event.key==='Escape')toggleMarketAccountMenu(true)});
function addressText(a){return [a.street,a.barangay,`${a.city}, ${a.province} ${a.postal_code}`,a.landmark].filter(Boolean).join(', ')}
function addressFormMarkup(a={}){return `<div id="modalFormError" class="account-inline-error d-none"></div>${field('Full name','full_name','text',true,`maxlength="120" value="${esc(a.full_name||'')}" autocomplete="name"`)}${field('Mobile number (+63)','mobile_number','tel',true,`maxlength="13" pattern="\\+639[0-9]{9}" placeholder="+639123456789" value="${esc(a.mobile_number||'')}" autocomplete="tel"`)}${field('Street / house no.','street','text',true,`maxlength="180" value="${esc(a.street||'')}"`)}${field('Barangay','barangay','text',true,`maxlength="100" value="${esc(a.barangay||'')}"`)}<div class="row"><div class="col-sm-6">${field('City / municipality','city','text',true,`maxlength="100" value="${esc(a.city||'')}"`)}</div><div class="col-sm-6">${field('Province','province','text',true,`maxlength="100" value="${esc(a.province||'')}"`)}</div></div><div class="row"><div class="col-sm-6">${field('Postal code','postal_code','text',true,`maxlength="4" pattern="[0-9]{4}" value="${esc(a.postal_code||'')}"`)}</div><div class="col-sm-6"><div class="mb-3"><label class="form-label">Label</label><select class="form-select" name="label"><option ${a.label==='Home'||!a.label?'selected':''}>Home</option><option ${a.label==='Work'?'selected':''}>Work</option><option ${a.label==='Other'?'selected':''}>Other</option></select></div></div></div>${field('Landmark / delivery notes','landmark','text',false,`maxlength="255" value="${esc(a.landmark||'')}"`)}<label class="form-check mb-2"><input class="form-check-input" type="checkbox" name="is_default" ${Number(a.is_default)?'checked':''}><span class="form-check-label">Set as default address</span></label>`}
async function accountPage(){const tab=['profile','addresses','security'].includes(state.accountTab)?state.accountTab:'profile';let content='';if(tab==='profile')content=`<section class="account-card"><h2>Profile</h2><p class="account-muted">Update the name associated with your shop account.</p><form onsubmit="saveAccountProfile(event)"><div id="accountProfileError" class="account-inline-error d-none"></div>${field('Full name','name','text',true,`maxlength="120" value="${esc(state.user.name)}" autocomplete="name"`)}<button class="btn btn-primary" type="submit">Save profile</button></form><div class="account-email-row"><div><small>Email address</small><b>${esc(state.user.email)}</b></div><button class="btn btn-outline-primary" type="button" onclick="openEmailChange()">Change email</button></div></section>`;else if(tab==='addresses'){const {addresses}=await api('addresses');state.addresses=addresses;content=`<section class="account-card"><div class="account-card-head"><div><h2>Saved addresses</h2><p class="account-muted">${addresses.length} of 5 saved</p></div><button class="btn btn-warning" type="button" onclick="openAddressForm()" ${addresses.length>=5?'disabled':''}>＋ Add new address</button></div><div class="account-address-grid">${addresses.length?addresses.map(a=>`<article class="account-address-card"><div class="account-address-title"><b>${esc(a.label)}</b>${Number(a.is_default)?'<span class="account-default-badge">Default</span>':''}</div><strong>${esc(a.full_name)}</strong><span>${esc(a.mobile_number)}</span><p>${esc(addressText(a))}</p><div class="account-address-actions"><button class="btn btn-sm btn-outline-primary" onclick="openAddressForm(${Number(a.id)})">Edit</button><button class="btn btn-sm btn-outline-danger" onclick="deleteSavedAddress(${Number(a.id)})">Delete</button>${Number(a.is_default)?'':`<button class="btn btn-sm btn-link" onclick="setDefaultAddress(${Number(a.id)})">Set as default</button>`}</div></article>`).join(''):'<div class="account-empty-state">No saved addresses yet. Add one for a faster checkout.</div>'}</div></section>`}else content=`<section class="account-card"><h2>Login &amp; Security</h2><p class="account-muted">Change your password. Other signed-in sessions will be signed out.</p><form id="accountPasswordForm" onsubmit="saveAccountPassword(event)" novalidate><div id="accountPasswordError" class="account-inline-error d-none"></div>${['current_password','new_password','confirm_password'].map((name,i)=>`<div class="mb-3"><label class="form-label">${['Current password','New password','Confirm new password'][i]}</label><div class="account-password-input"><input class="form-control" id="${name}" name="${name}" type="password" ${i===0?'autocomplete="current-password"':`autocomplete="${i===1?'new-password':'new-password'}"`} ${i===0?'required':''} ${i===1?'required minlength="8" oninput="updatePasswordStrength()"':''} ${i===2?'required':''}><button type="button" onclick="toggleAccountPassword('${name}')" aria-label="Show or hide password">Show</button></div></div>`).join('')}<div class="password-strength"><div><span id="passwordStrengthLabel">Password strength</span><b id="passwordStrengthScore">0%</b></div><div class="password-strength-track"><i id="passwordStrengthBar"></i></div><ul><li id="ruleLength">At least 8 characters</li><li id="ruleUpper">One uppercase letter</li><li id="ruleLower">One lowercase letter</li><li id="ruleNumber">One number</li><li id="ruleDifferent">Different from current password</li></ul></div><button id="accountPasswordSubmit" class="btn btn-primary" type="submit">Change password</button></form></section>`;return `<div class="account-page"><header class="account-page-heading"><div><span>YOUR ACCOUNT</span><h1>My Account</h1><p>Manage your profile, saved addresses, and sign-in details.</p></div></header><div class="account-layout"><nav class="account-menu" aria-label="My account sections">${[['profile','Profile'],['addresses','Addresses'],['security','Login & Security']].map(([key,label])=>`<button class="${tab===key?'active':''}" onclick="setAccountTab('${key}')">${label}</button>`).join('')}<button onclick="go('orders')">My Orders</button></nav><main class="account-panel">${content}</main></div></div>`}
async function setAccountTab(tab){state.accountTab=tab;await go('account')}
function openAddressForm(id=null){const address=id?state.addresses.find(a=>Number(a.id)===Number(id)):null;if(id&&!address)return;openModal(address?'Edit address':'Add new address',addressFormMarkup(address||{}),address?'Save address':'Save address',async(values)=>{try{await api('addresses',{method:address?'PATCH':'POST',body:JSON.stringify({...values,id:address?.id,is_default:values.is_default==='on'})});showAlert('Address saved.')}catch(error){const inline=$('#modalFormError');if(inline){inline.textContent=error.message;inline.classList.remove('d-none');throw Object.assign(new Error(error.message),{inline:true})}throw error}})}
async function deleteSavedAddress(id){if(!confirm('Delete this saved address?'))return;try{await api('addresses',{method:'DELETE',body:JSON.stringify({id})});showAlert('Address deleted.');await renderPage()}catch(e){showAlert(e.message,'danger')}}
async function setDefaultAddress(id){try{await api('addresses',{method:'PATCH',body:JSON.stringify({id,task:'set-default'})});showAlert('Default address updated.');await renderPage()}catch(e){showAlert(e.message,'danger')}}
async function saveAccountProfile(event){event.preventDefault();const form=event.currentTarget,error=$('#accountProfileError'),button=form.querySelector('[type="submit"]');error.classList.add('d-none');button.disabled=true;button.innerHTML='<span class="spinner-border spinner-border-sm me-2"></span>Saving…';try{const result=await api('profile',{method:'PATCH',body:JSON.stringify({name:new FormData(form).get('name')})});state.user=result.user;showAlert('Profile updated.');await renderPage()}catch(e){error.textContent=e.message;error.classList.remove('d-none')}finally{button.disabled=false;button.textContent='Save profile'}}
function openEmailChange(){openModal('Change email address',`<p class="account-muted">We will send a one-time verification link to the new address. Your email will change only after you verify it.</p>${field('New email address','email','email',true,'maxlength="190" autocomplete="email"')}${field('Current password','current_password','password',true,'autocomplete="current-password"')}<div id="modalFormError" class="account-inline-error d-none"></div>`,'Send verification link',async v=>{const result=await api('email-change-request',{method:'POST',body:JSON.stringify(v)});showAlert(result.message)})}
async function saveAccountPassword(event){event.preventDefault();const form=event.currentTarget,error=$('#accountPasswordError'),button=$('#accountPasswordSubmit'),values=Object.fromEntries(new FormData(form));error.classList.add('d-none');const newPass=values.new_password;if(values.current_password===newPass){error.textContent='The new password must differ from your current password.';error.classList.remove('d-none');return}if(newPass!==values.confirm_password){error.textContent='The new passwords do not match.';error.classList.remove('d-none');return}if(newPass.length<8||!/[A-Z]/.test(newPass)||!/[a-z]/.test(newPass)||!/[0-9]/.test(newPass)){error.textContent='Meet all the password rules before saving.';error.classList.remove('d-none');return}button.disabled=true;button.innerHTML='<span class="spinner-border spinner-border-sm me-2"></span>Saving…';try{await api('account-password',{method:'POST',body:JSON.stringify(values)});form.reset();updatePasswordStrength();showAlert('Password changed successfully.')}catch(e){error.textContent=e.message;error.classList.remove('d-none')}finally{button.disabled=false;button.textContent='Change password'}}
function updatePasswordStrength(){const value=$('#new_password')?.value||'',current=$('#current_password')?.value||'',rules={ruleLength:value.length>=8,ruleUpper:/[A-Z]/.test(value),ruleLower:/[a-z]/.test(value),ruleNumber:/[0-9]/.test(value),ruleDifferent:value.length>0&&value!==current};let score=Object.values(rules).filter(Boolean).length*20;Object.entries(rules).forEach(([id,valid])=>{$(`#${id}`)?.classList.toggle('met',valid)});const bar=$('#passwordStrengthBar'),pct=$('#passwordStrengthScore'),label=$('#passwordStrengthLabel');if(bar)bar.style.width=`${score}%`;if(pct)pct.textContent=`${score}%`;if(label)label.textContent=score<40?'Weak password':score<100?'Getting stronger':'Strong password'}
function toggleAccountPassword(id){const input=$(`#${id}`);if(input)input.type=input.type==='password'?'text':'password'}
function authNotice(message,type='info'){const box=$('#authError');box.className=`alert alert-${type}`;box.textContent=message;}
function showLoginAfterReset(message){state.user=null;state.page='overview';$('#appView').classList.add('d-none');$('#appView').classList.remove('marketplace-user','admin-portal','admin-sidebar-collapsed','admin-sidebar-expanded');document.body.classList.remove('marketplace-mode');$('#marketplaceHeader')?.remove();$('#adminShell')?.remove();$('#authView').classList.remove('d-none');switchAuth('login');authNotice(message,'success')}
function openForgotPassword(){openModal('Forgot password',`<p class="account-muted">Enter your account email. If it matches an account, we will send a one-time reset link that expires in one hour.</p>${field('Email address','email','email',true,'autocomplete="email" maxlength="190"')}`,'Send reset link',async v=>{const result=await api('forgot-password',{method:'POST',body:JSON.stringify(v)});authNotice(result.message,'info')})}
function openPasswordReset(token){openModal('Reset your password',`${field('New password','new_password','password',true,'minlength="8" autocomplete="new-password"')}${field('Confirm new password','confirm_password','password',true,'minlength="8" autocomplete="new-password"')}<div id="modalFormError" class="account-inline-error d-none"></div>`,'Reset password',async v=>{if(v.new_password!==v.confirm_password){const e=$('#modalFormError');e.textContent='The passwords do not match.';e.classList.remove('d-none');throw Object.assign(new Error(e.textContent),{inline:true})}const result=await api('reset-password',{method:'POST',body:JSON.stringify({...v,token})});history.replaceState({},'',location.pathname);showLoginAfterReset(result.message)})}
function openEmailAction(action,token){if(action==='reset-password'){openPasswordReset(token);return}const title=action==='verify-email'?'Verify your new email':'Reverse email change';openModal(title,`<p class="account-muted">${action==='verify-email'?'Confirm this one-time link to update your account email.':'Use this recovery link only if you did not request the email change.'}</p>` ,action==='verify-email'?'Verify email':'This wasn’t me',async()=>{const result=await api(action==='verify-email'?'confirm-email-change':'undo-email-change',{method:'POST',body:JSON.stringify({token})});history.replaceState({},'',location.pathname);if(action==='undo-email-change'){authNotice(result.message,'success');state.user=null;window.location.reload()}else if(state.user){const s=await api('session');state.user=s.user;showAlert(result.message);await showApp()}else authNotice(result.message,'success')})}

async function customersPage() {
    const {
        customers
    } = await api('customers');
    return head('Customers', 'Customer accounts, store orders, and service visits.') + `<div class="panel">${table(['Customer','Email','Orders','Appointments','Lifetime value'],customers.map(c=>`<tr><td><b>${esc(c.name)}</b></td><td>${esc(c.email)}</td><td>${c.order_count}</td><td>${c.appointment_count}</td><td>${money(c.lifetime_value)}</td></tr>`).join(''))}</div>`
}

function openModal(title, html, submitLabel, handler) {
    $('#appModal').classList.remove('payment-review-modal');
    $('#modalTitle').textContent = title;
    $('#modalSubmit').textContent = submitLabel;
    $('#modalBody').innerHTML = html;
    $('#modalAddToCart').classList.add('d-none');
    $('#modalAddToCart').onclick = null;
    $('#modalPrintReceipt').classList.add('d-none');
    $('#modalPrintReceipt').onclick = null;
    $('#modalSubmit').classList.remove('d-none');
    $('#modalSubmit').disabled = false;
    const modal = bootstrap.Modal.getOrCreateInstance($('#appModal'));
    $('#modalForm').onsubmit = async e => {
        e.preventDefault();
        const submit=$('#modalSubmit'), original=submit.innerHTML;
        try {
            submit.disabled=true;submit.innerHTML='<span class="spinner-border spinner-border-sm me-2" aria-hidden="true"></span>Submitting…';
            await handler(Object.fromEntries(new FormData(e.currentTarget)), e.currentTarget);
            modal.hide();
            await renderPage()
        } catch (error) {
            const inline=$('#modalFormError');if(inline){inline.textContent=error.message;inline.classList.remove('d-none')}else showAlert(error.message, 'danger');submit.disabled=false;submit.innerHTML=original
        }
    };
    modal.show()
}

function field(label, name, type = 'text', required = true, extra = '') {
    return `<div class="mb-3"><label class="form-label">${label}</label><input class="form-control" name="${name}" type="${type}" ${required?'required':''} ${extra}></div>`
}
async function openProductDetails(id) {
    let p = state.products.find(x => Number(x.id) === Number(id));
    if (!p) p = (await api('products')).products.find(x => Number(x.id) === Number(id));
    if (!p) return;
    const stock = Math.max(0, Number(p.stock) || 0), available = stock > 0;
    const onSale = Number(p.old_price) > Number(p.price);
    const description = String(p.description || 'Product details will be added soon.');
    const specs = description.split(/[.!?\n]+/).map(x => x.trim()).filter(Boolean).slice(0, 4);
    const status = stock === 0 ? '<span class="detail-stock out">● Out of stock</span>' : stock <= 3 ? `<span class="detail-stock low">● Only ${stock} left</span>` : `<span class="detail-stock in">● In stock (${stock} left)</span>`;
    const img = p.image_path ? `<img class="detail-main-image" src="${esc(p.image_path)}" alt="${esc(p.name)}">` : `<div class="detail-main-placeholder">${esc(p.icon || '▧')}</div>`;
    const sale = onSale ? `<div class="detail-price-line"><span class="detail-price-old">${money(p.old_price)}</span><span class="detail-discount">-${Math.round((1-Number(p.price)/Number(p.old_price))*100)}%</span></div>` : '';
    const specsList = specs.length ? specs.map(s=>`<li>${esc(s)}</li>`).join('') : '<li>See description for product details.</li>';
    const dialog = $('#appModal').querySelector('.modal-dialog');
    dialog.classList.add('product-detail-dialog');
    $('#appModal').classList.add('product-detail-modal');
    $('#modalTitle').textContent = '';
    $('#modalSubmit').classList.add('d-none');
    $('#modalAddToCart').classList.add('d-none');
    $('#modalPrintReceipt').classList.add('d-none');
    $('#modalForm').onsubmit = e => e.preventDefault();
    $('#modalBody').innerHTML = `<button type="button" class="detail-close" data-bs-dismiss="modal" aria-label="Close">×</button><div class="product-detail-layout"><div class="detail-gallery"><div class="detail-main-frame" id="detailMainFrame">${img}</div><div class="detail-thumbnails"><button class="detail-thumb active" type="button" aria-label="Show product image">${p.image_path?`<img src="${esc(p.image_path)}" alt="">`:esc(p.icon||'▧')}</button></div><small class="detail-zoom-hint">Hover over the image to zoom</small></div><section class="detail-information"><span class="detail-category">${esc(p.category)}</span><h2 class="detail-name" id="detailName">${esc(p.name)}</h2><button class="detail-full-link" id="detailFullLink" type="button">See full details</button><div class="detail-rating"><span aria-hidden="true">☆☆☆☆☆</span><span>No reviews yet</span></div><div class="detail-price">${money(p.price)}</div>${sale}${status}<ul class="detail-key-specs">${specsList}</ul><div class="detail-quantity-row"><b>Quantity</b><div class="detail-stepper"><button type="button" id="detailQtyMinus" aria-label="Decrease quantity" ${!available?'disabled':''}>−</button><input type="number" id="detailQuantity" value="1" min="1" max="${stock||1}" aria-label="Quantity" ${!available?'disabled':''}><button type="button" id="detailQtyPlus" aria-label="Increase quantity" ${!available?'disabled':''}>+</button></div></div><div class="detail-total">Total <strong id="detailTotal">${money(available?p.price:0)}</strong></div><div class="detail-perks"><span>🚚 Delivery estimate shown at checkout</span><span>🛡️ Product warranty applies</span><span>↩️ 7-day return window</span></div><div class="detail-actions"><button type="button" class="btn detail-buy" id="detailBuy" ${!available?'disabled':''}>Buy now</button><button type="button" class="btn detail-add" id="detailAdd" ${!available?'disabled':''}>Add to cart</button></div></section></div><div class="detail-tabs"><div class="detail-tab-buttons" role="tablist"><button type="button" class="active" data-detail-tab="description">Description</button><button type="button" data-detail-tab="specifications">Specifications</button><button type="button" data-detail-tab="reviews">Reviews</button></div><div class="detail-tab-content" id="detailTabContent">${esc(description)}</div></div>`;
    const qty = $('#detailQuantity');
    const updateTotal = () => { let n = Math.max(1, Math.min(stock || 1, Number(qty.value) || 1)); qty.value = n; $('#detailTotal').textContent = money(available ? n * Number(p.price) : 0); };
    const hide = () => bootstrap.Modal.getOrCreateInstance($('#appModal')).hide();
    const buy = () => { const quantity = Number(qty.value); if (!available) return; hide(); $('#appModal').addEventListener('hidden.bs.modal', () => openCheckout([{product_id:Number(id),quantity}]), {once:true}); };
    $('#detailQtyMinus').onclick = () => { qty.value = Math.max(1, Number(qty.value)-1); updateTotal(); };
    $('#detailQtyPlus').onclick = () => { qty.value = Math.min(stock, Number(qty.value)+1); updateTotal(); };
    qty.oninput = updateTotal;
    $('#detailBuy').onclick = buy;
    $('#detailAdd').onclick = () => { try { addToCart(p, Number(qty.value)); hide(); showAlert('Added to your cart. You can check out later.'); } catch(error) { showAlert(error.message,'danger'); } };
    $('#detailFullLink').onclick = () => { $('#detailName').classList.toggle('expanded'); $('#detailFullLink').textContent = $('#detailName').classList.contains('expanded') ? 'Show less' : 'See full details'; };
    $('#modalBody').querySelector('.detail-thumb').onclick = () => { $('#modalBody').querySelector('.detail-thumb').classList.add('active'); $('#detailMainFrame').classList.remove('zoomed'); };
    const tabContent = $('#detailTabContent');
    $('#modalBody').querySelectorAll('[data-detail-tab]').forEach(button => button.onclick = () => {
        $('#modalBody').querySelectorAll('[data-detail-tab]').forEach(b=>b.classList.toggle('active',b===button));
        const tab = button.dataset.detailTab;
        tabContent.innerHTML = tab === 'description' ? esc(description) : tab === 'specifications' ? `<dl class="detail-spec-list"><dt>Category</dt><dd>${esc(p.category)}</dd><dt>SKU</dt><dd>${esc(p.sku || '—')}</dd><dt>Availability</dt><dd>${stock} in stock</dd><dt>Price</dt><dd>${money(p.price)}</dd></dl>` : '<p>Reviews are not available yet.</p>';
    });
    const modal = bootstrap.Modal.getOrCreateInstance($('#appModal'));
    $('#appModal').addEventListener('hidden.bs.modal', () => { dialog.classList.remove('product-detail-dialog'); $('#appModal').classList.remove('product-detail-modal'); }, {once:true});
    modal.show();
}

function addToCart(product, quantity = 1) {
    quantity = Number(quantity);
    if (!Number.isInteger(quantity) || quantity < 1) throw new Error('Enter a valid quantity.');
    const existing = state.cart.find(item => item.id === Number(product.id)),
        next = (existing?.quantity || 0) + quantity;
    if (next > 99 || next > Number(product.stock)) throw new Error('That quantity is more than the available stock.');
    if (existing) existing.quantity = next;
    else state.cart.push({
        id: Number(product.id),
        quantity
    });
    saveCart()
}

function setCartQuantity(id, value) {
    const item = state.cart.find(x => x.id === Number(id)),
        product = state.products.find(x => Number(x.id) === Number(id));
    if (!item || !product) return;
    const quantity = Number(value);
    if (!Number.isInteger(quantity) || quantity < 1 || quantity > Math.min(99, Number(product.stock))) {
        showAlert('Enter a quantity within available stock.', 'danger');
        renderPage();
        return
    }
    item.quantity = quantity;
    saveCart();
    renderPage()
}

function removeCartItem(id) {
    state.cart = state.cart.filter(item => item.id !== Number(id));
    saveCart();
    renderPage()
}
async function cartPage() {
    const {
        products
    } = await api('products');
    state.products = products;
    if (!state.cart.length) return head('Your cart', 'Review items and check out when you are ready.') + panel('Shopping cart', '<div class="empty-state">Your cart is empty. <button class="btn btn-sm btn-primary ms-2" onclick="go(\'store\')">Browse products</button></div>');
    const rows = state.cart.map(item => {
        const p = products.find(product => Number(product.id) === item.id);
        if (!p) return `<tr><td colspan="5">This product is no longer available. <button class="btn btn-sm btn-outline-danger" onclick="removeCartItem(${item.id})">Remove</button></td></tr>`;
        const available = Number(p.stock) >= item.quantity;
        return `<tr><td><div class="d-flex align-items-center gap-2"><img class="cart-thumb" src="${esc(p.image_path||'')}" alt="" ${p.image_path?'':'hidden'}><b>${esc(p.name)}</b></div>${available?'':`<small class="text-danger">Only ${p.stock} in stock</small>`}</td><td>${money(p.price)}</td><td><input class="form-control form-control-sm cart-quantity" type="number" min="1" max="${Math.max(1,Math.min(99,Number(p.stock)))}" value="${item.quantity}" onchange="setCartQuantity(${item.id},this.value)" aria-label="Quantity for ${esc(p.name)}"></td><td>${money(Number(p.price)*item.quantity)}</td><td><button class="btn btn-sm btn-outline-danger" onclick="removeCartItem(${item.id})">Remove</button></td></tr>`
    }).join('');
    const total = state.cart.reduce((sum, item) => {
            const p = products.find(product => Number(product.id) === item.id);
            return sum + (p ? Number(p.price) * item.quantity : 0)
        }, 0),
        canCheckout = state.cart.every(item => {
            const p = products.find(product => Number(product.id) === item.id);
            return p && Number(p.stock) >= item.quantity
        });
    return head('Your cart', 'Review items and check out when you are ready.') + `<div class="panel">${table(['Product','Price','Quantity','Subtotal',''],rows)}<div class="cart-summary"><b>Total: ${money(total)}</b><button class="btn btn-primary" onclick="checkoutCart()" ${canCheckout?'':'disabled'}>Checkout</button></div></div>`
}
async function checkoutCart() {
    openCheckout(state.cart.map(item => ({
        product_id: item.id,
        quantity: item.quantity
    })), true)
}
async function buyProduct(id) {
    const p = state.products.find(x => Number(x.id) === Number(id)) || (await api('products')).products.find(x => Number(x.id) === Number(id));
    openCheckout([{
        product_id: Number(id),
        quantity: 1
    }])
}

async function openCheckout(items, clearCart = false) {
    if (!state.user) {
        openGuestAuth('login');
        return;
    }
    const products = items.map(item => ({
        ...item,
        product: state.products.find(p => Number(p.id) === Number(item.product_id))
    }));
    if (!products.length || products.some(item => !item.product)) {
        showAlert('One or more products are no longer available. Review your cart.', 'danger');
        return
    }
    const total = products.reduce((sum, item) => sum + Number(item.product.price) * Number(item.quantity), 0);
    const [{settings},{addresses}]=await Promise.all([api('payment-info'),api('addresses')]);state.paymentSettings=settings;state.addresses=addresses;
    const savedAddress=addresses.find(a=>Number(a.is_default))||addresses[0]||null,userName=esc(savedAddress?.full_name||state.user?.name||''),userEmail=esc(state.user?.email||'');
    const addressOptions=addresses.map(a=>`<option value="${Number(a.id)}" ${Number(a.id)===Number(savedAddress?.id)?'selected':''}>${esc(a.label)} · ${esc(addressText(a))}</option>`).join('');
    const html = `<div class="checkout-summary"><b>${products.length} ${products.length===1?'item':'items'}</b><span>${money(total)}</span></div>${field('Billing name','billing_name','text',true,`maxlength="120" value="${userName}"`)}${field('Billing email','billing_email','email',true,`maxlength="190" value="${userEmail}"`)}<label class="form-label fw-semibold">Shipping address</label><select class="form-select mb-3" id="checkoutAddressSelect" name="address_choice">${addressOptions}<option value="new" ${savedAddress?'':'selected'}>＋ Add new address</option></select><input type="hidden" name="billing_address" id="checkoutAddressSnapshot" value=""><div id="checkoutNewAddress" class="checkout-new-address ${savedAddress?'d-none':''}"><h3>New shipping address</h3><div class="row g-2"><div class="col-md-6">${field('Full name','address_full_name','text',true,'maxlength="120"')}</div><div class="col-md-6">${field('Mobile number (+63)','address_mobile_number','tel',true,'maxlength="13" pattern="\\+639[0-9]{9}" placeholder="+639123456789"')}</div><div class="col-md-6">${field('Street / house no.','address_street','text',true,'maxlength="180"')}</div><div class="col-md-6">${field('Barangay','address_barangay','text',true,'maxlength="100"')}</div><div class="col-md-6">${field('City / municipality','address_city','text',true,'maxlength="100"')}</div><div class="col-md-6">${field('Province','address_province','text',true,'maxlength="100"')}</div><div class="col-md-6">${field('Postal code','address_postal_code','text',true,'maxlength="4" pattern="[0-9]{4}"')}</div><div class="col-md-6"><div class="mb-3"><label class="form-label">Label</label><select class="form-select" name="address_label"><option>Home</option><option>Work</option><option>Other</option></select></div></div><div class="col-12">${field('Landmark / delivery notes','address_landmark','text',false,'maxlength="255"')}</div></div><label class="form-check mb-3"><input class="form-check-input" type="checkbox" name="save_address"><span class="form-check-label">Save this address for future orders</span></label></div><label class="form-label fw-semibold">Choose payment method</label><div class="manual-payment-cards"><label class="manual-payment-card selected"><input type="radio" name="payment_method" value="Debit Card (Bank Transfer)" checked><i class="payment-card-check">✓</i><span class="payment-logo bank-logo">▤</span><b>Debit Card</b><small>Bank transfer</small></label><label class="manual-payment-card"><input type="radio" name="payment_method" value="GCash"><i class="payment-card-check">✓</i><span class="payment-logo gcash-logo">G</span><b>GCash</b><small>Pay with GCash</small></label><label class="manual-payment-card"><input type="radio" name="payment_method" value="Maya"><i class="payment-card-check">✓</i><span class="payment-logo maya-logo">M</span><b>Maya</b><small>Pay with Maya</small></label></div><div class="payment-instructions" id="paymentInstructions"></div><div class="manual-payment-fields"><div class="row g-3"><div class="col-md-6">${field('Reference number','reference_number','text',true,'maxlength="120"')}</div><div class="col-md-6">${field('Amount paid (must match total)','amount_paid','number',true,`step="0.01" min="0.01" value="${total.toFixed(2)}"`)}</div><div class="col-md-6">${field('Payment date and time','payment_date','datetime-local',true,'')}</div><div class="col-md-6"><label class="form-label">Proof of payment (JPG, PNG, PDF · max 5 MB)</label><input class="form-control" id="paymentProofInput" type="file" name="proof" accept="image/jpeg,image/png,application/pdf" required><div id="proofPreview" class="proof-preview d-none"></div></div></div>${field('Optional note to the store','payment_note','text',false,'maxlength="500"')}</div><small class="text-secondary">Payments are manually reviewed by the store. No card numbers or security codes are collected.</small>`;
    openModal('Billing and payment', html, `Place order · ${money(total)}`, async (billing, form) => {
        const formData=new FormData(form);formData.append('items',JSON.stringify(items.map(item=>({product_id:Number(item.product_id),quantity:Number(item.quantity)}))));formData.set('amount_paid',Number(formData.get('amount_paid')).toFixed(2));
        const result = await api('orders', {method:'POST',body:formData});
        if($('#checkoutAddressSelect').value==='new'&&formData.get('save_address')==='on'){try{await api('addresses',{method:'POST',body:JSON.stringify({full_name:formData.get('address_full_name'),mobile_number:formData.get('address_mobile_number'),street:formData.get('address_street'),barangay:formData.get('address_barangay'),city:formData.get('address_city'),province:formData.get('address_province'),postal_code:formData.get('address_postal_code'),landmark:formData.get('address_landmark'),label:formData.get('address_label')})});result.address_saved=true}catch{result.address_saved=false}}
        for (const line of items) { const cartLine=state.cart.find(x=>x.id===Number(line.product_id)); if(cartLine)cartLine.quantity=Math.max(0,cartLine.quantity-Number(line.quantity)); }
        state.cart=state.cart.filter(x=>x.quantity>0);saveCart();
        $('#appModal').addEventListener('hidden.bs.modal', () => showOrderConfirmation(result), {once:true});
    })
    const place=$('#modalSubmit');place.innerHTML=`Place order · ${money(total)}`;
    const addressSelect=$('#checkoutAddressSelect'),newAddress=$('#checkoutNewAddress');const syncAddress=()=>{const isNew=addressSelect.value==='new';newAddress.classList.toggle('d-none',!isNew);newAddress.querySelectorAll('[name^="address_"]').forEach(input=>{if(input.name==='address_landmark'||input.name==='address_label'||input.name==='save_address')return;input.required=isNew});let a;if(isNew)a={full_name:$('#modalBody [name="address_full_name"]').value,mobile_number:$('#modalBody [name="address_mobile_number"]').value,street:$('#modalBody [name="address_street"]').value,barangay:$('#modalBody [name="address_barangay"]').value,city:$('#modalBody [name="address_city"]').value,province:$('#modalBody [name="address_province"]').value,postal_code:$('#modalBody [name="address_postal_code"]').value,landmark:$('#modalBody [name="address_landmark"]').value};else a=state.addresses.find(x=>Number(x.id)===Number(addressSelect.value));$('#checkoutAddressSnapshot').value=a?`${a.full_name} · ${a.mobile_number}, ${addressText(a)}`:'';if(a&&(!isNew||$('#modalBody [name="billing_name"]').value===''))$('#modalBody [name="billing_name"]').value=a.full_name};addressSelect.onchange=syncAddress;newAddress.addEventListener('input',syncAddress);syncAddress();
    const updateMethod=()=>{document.querySelectorAll('.manual-payment-card').forEach(card=>card.classList.toggle('selected',card.querySelector('input').checked));renderPaymentInstructions(document.querySelector('[name="payment_method"]:checked').value)};
    document.querySelectorAll('[name="payment_method"]').forEach(input=>input.addEventListener('change',updateMethod));updateMethod();
    const proofInput=$('#paymentProofInput'),preview=$('#proofPreview');proofInput.addEventListener('change',()=>{preview.replaceChildren();const file=proofInput.files[0];if(!file){preview.classList.add('d-none');return}if(file.type.startsWith('image/')){const image=document.createElement('img');image.src=URL.createObjectURL(file);image.alt='Payment proof preview';preview.append(image)}else preview.innerHTML='<span>PDF proof selected</span>';const remove=document.createElement('button');remove.type='button';remove.className='btn btn-sm btn-outline-danger';remove.textContent='Remove';remove.onclick=()=>{proofInput.value='';preview.classList.add('d-none');preview.replaceChildren()};preview.append(remove);preview.classList.remove('d-none')});
}

function renderPaymentInstructions(method){const s=state.paymentSettings||{},container=$('#paymentInstructions');if(!container)return;const row=(label,value,copy=false)=>`<div class="payment-detail-row"><span>${label}</span><b>${esc(value||'Not configured')}</b>${copy&&value?`<button type="button" class="btn btn-sm btn-outline-secondary" data-value="${esc(value)}" onclick="copyPaymentText(this.dataset.value)">Copy</button>`:''}</div>`;if(method==='Debit Card (Bank Transfer)')container.innerHTML=`<p>Transfer the exact amount using your debit card or banking app, then upload your proof of payment.</p>${row('Bank',s.bank_name)}${row('Account name',s.bank_account_name)}${row('Account number',s.bank_account_number,true)}`;else{const key=method==='GCash'?'gcash':'maya',label=method;container.innerHTML=`<p>Scan the QR or send to the number above, then upload your screenshot.</p>${s[key+'_qr']?`<img class="checkout-payment-qr" src="${esc(s[key+'_qr'])}" alt="${label} payment QR code">`:''}${row('Account name',s[key+'_name'])}${row('Mobile number',s[key+'_number'],true)}`}}
async function copyPaymentText(value){try{await navigator.clipboard.writeText(value);showAlert('Copied.')}catch{showAlert('Copy failed. Select and copy the number manually.','warning')}}
function showOrderConfirmation(result){openModal('Order received',`<div class="order-confirmation"><span>✓</span><h2>Thank you. Your payment is under review.</h2><p><b>Order #${Number(result.order_id)}</b></p><p>Amount: <b>${money(result.total)}</b><br>Method: <b>${esc(result.payment_method)}</b></p><p>We received your payment details. We will verify them within 24 hours. You'll get an email once confirmed.</p>${result.address_saved===false?'<div class="alert alert-warning">Your order was placed, but the new address could not be saved. Add it later from My Account.</div>':''}${result.duplicate_reference?'<div class="alert alert-warning">This reference number was used on another order and is flagged for manual review.</div>':''}${result.email_sent?'':'<small class="text-secondary">We could not send the email right now. Your order is still recorded.</small>'}</div>`,'View order tracking',async()=>{await go('orders')})}

async function openReceipt(id) {
    try {
        const {
            receipt
        } = await api('receipt', {
            query: {
                id
            }
        });
        const lines = receipt.items.map(item => `<tr><td>${esc(item.product_name)}</td><td>${item.quantity}</td><td>${money(item.unit_price)}</td><td>${money(Number(item.unit_price)*Number(item.quantity))}</td></tr>`).join('');
        const address = esc(receipt.billing_address || 'Not provided').replace(/\n/g, '<br>');
        $('#modalTitle').textContent = 'Customer receipt';
        const receiptNote = receipt.payment_status === 'Paid' ? 'Payment confirmed by the store. This receipt is your proof of payment.' : `Payment details received for ${receipt.payment_method||'manual payment'} and waiting for store verification.`;
        const paid=receipt.payment_status==='Paid';
        $('#modalBody').innerHTML = `<article class="receipt-print"><header class="receipt-brand-header"><div class="receipt-brand"><img src="assets/images/core-components-logo.png" alt="Core Components logo"><div><strong>CORE COMPONENTS</strong><span>Sales Receipt</span></div></div><div class="receipt-meta"><div><span>Receipt</span><b>${esc(receipt.receipt_number)}</b></div><time>${new Date(receipt.created_at).toLocaleString()}</time><span class="receipt-paid-badge ${paid?'is-paid':'is-pending'}">${paid?'PAID':'PENDING'}</span></div></header><div class="receipt-rule"></div><div class="receipt-parties"><section><h3><span aria-hidden="true">♙</span> Bill to</h3><b>${esc(receipt.billing_name||receipt.customer)}</b><span>${esc(receipt.billing_email||receipt.account_email)}</span><div>${address||'Address not provided'}</div></section><section><h3><span aria-hidden="true">▤</span> Payment</h3><b>${esc(receipt.payment_method||'Not recorded')}</b><span>Payment status: ${esc(receipt.payment_status||'Not recorded')}</span><span>Order status: ${esc(receipt.status)}</span></section></div><div class="receipt-items-title">Items ordered</div><div class="receipt-table-wrap">${table(['Item','Qty','Unit price','Amount'],lines)}</div><div class="receipt-total"><span>Total</span><b>${money(receipt.total)}</b></div><p class="receipt-note">${esc(receiptNote)}</p><footer class="receipt-footer"><div class="receipt-code" aria-hidden="true"></div><div><b>Thank you for shopping with us.</b><span>CORE COMPONENTS · STORE &amp; SERVICE</span></div><small>${esc(receipt.receipt_number)}</small></footer></article>`;
        $('#modalAddToCart').classList.add('d-none');
        $('#modalPrintReceipt').classList.remove('d-none');
        $('#modalPrintReceipt').onclick = () => window.print();
        $('#modalSubmit').classList.add('d-none');
        $('#modalForm').onsubmit = e => e.preventDefault();
        bootstrap.Modal.getOrCreateInstance($('#appModal')).show()
    } catch (error) {
        showAlert(error.message, 'danger')
    }
}

function openAppointment() {
    openModal('Book a service appointment', `<div class="mb-3"><label class="form-label">Service type</label><select class="form-select" name="service"><option>Standard cleaning</option><option>Deep cleaning</option><option>Troubleshooting</option></select></div><div class="mb-3"><label class="form-label">Visit option</label><select class="form-select" id="appointmentMode" name="service_mode" required><option>Home Service</option><option>Walk-in</option></select></div>${field('Date','visit_date','date')}${field('Start time','visit_time','time')}<div id="appointmentAddressGroup">${field('Service address','address','text',true)}</div>`, 'Book visit', async v => {
        await api('appointments', {
            method: 'POST',
            body: JSON.stringify(v)
        });
        showAlert('Appointment request submitted.')
    });
    const mode = $('#appointmentMode'),
        addressGroup = $('#appointmentAddressGroup'),
        address = addressGroup.querySelector('[name="address"]');
    mode.addEventListener('change', () => {
        const home = mode.value === 'Home Service';
        addressGroup.classList.toggle('d-none', !home);
        address.required = home;
        if (!home) address.value = ''
    })
}

function openProduct() {
    openModal('Add a product', field('SKU', 'sku') + field('Product name', 'name', 'text', true, 'maxlength="160"') + field('Category', 'category', 'text', true, 'maxlength="80" placeholder="For example: Graphics Cards"') + field('Description', 'description') + field('Price', 'price', 'number', true, 'step="0.01" min="0"') + field('Previous price (optional, for a deal)', 'old_price', 'number', false, 'step="0.01" min="0"') + field('Stock', 'stock', 'number', true, 'min="0"') + field('Product picture (JPG, PNG, or WebP; up to 5 MB)', 'image', 'file', false, 'accept="image/jpeg,image/png,image/webp"') + field('Icon / emoji fallback', 'icon', 'text', false, 'value="📦"'), 'Add product', async (v, form) => {
        await api('inventory', {
            method: 'POST',
            body: new FormData(form)
        });
        showAlert('Product added to inventory.')
    })
}

function openStoreBanner() {
    openModal('Add a slideshow banner', `<p class="text-secondary small">Use a wide image (3:1 recommended), JPG, PNG, or WebP, up to 5 MB. This picture will be added as a new slide.</p>${field('Banner picture','image','file',true,'accept="image/jpeg,image/png,image/webp"')}`, 'Add slide', async (v, form) => {
        await api('store-banner', {
            method: 'POST',
            body: new FormData(form)
        });
        showAlert('Banner slide added to the store slideshow.')
    })
}

async function deleteStoreBanner(id) {
    const banner = state.storeBanner.find(item => Number(item.id) === Number(id));
    if (!banner || !confirm('Remove this picture from the store slideshow?')) return;
    try {
        await api('store-banner', { method: 'DELETE', body: JSON.stringify({ id }) });
        showAlert('Banner slide removed.');
        await renderPage();
    } catch (error) {
        showAlert(error.message, 'danger');
    }
}

function openCategoryName(index) {
    const category = state.shopCategories[index];
    if (!category) return;
    openModal('Edit category name', `<input type="hidden" name="category" value="${esc(category.name)}">${field('Category name','new_name','text',true,`maxlength="80" value="${esc(category.name)}"`)}`, 'Save name', async v => {
        await api('categories', {
            method: 'PATCH',
            body: JSON.stringify(v)
        });
        showAlert('Category renamed and its products updated.')
    })
}
async function updateOrder(id, status) {
    try {
        await api('orders', {
            method: 'PATCH',
            body: JSON.stringify({
                id,
                status
            })
        });
        showAlert('Order updated.');
        await renderPage()
    } catch (e) {
        showAlert(e.message, 'danger')
    }
}
async function updatePayment(id, payment_status) {
    try {
        const result = await api('orders', {
            method: 'PATCH',
            body: JSON.stringify({
                id,
                payment_status
            })
        });
        if (result.email_error) showAlert(result.email_error, 'warning');
        else if (result.email_sent) showAlert('Payment marked paid. The receipt and payment confirmation were emailed to the customer.');
        else showAlert('Payment status updated.');
        await renderPage()
    } catch (error) {
        showAlert(error.message, 'danger')
    }
}
async function emailPaidReceipt(id) {
    try {
        await api('paid-receipt-email', {
            method: 'POST',
            body: JSON.stringify({ id })
        });
        showAlert('Paid receipt and payment confirmation emailed to the customer.');
    } catch (error) {
        showAlert(error.message, 'danger')
    }
}
async function updateAppointment(id, status) {
    try {
        await api('appointments', {
            method: 'PATCH',
            body: JSON.stringify({
                id,
                status
            })
        });
        showAlert('Appointment updated.');
        await renderPage()
    } catch (e) {
        showAlert(e.message, 'danger')
    }
}
async function adjustStock(id, change) {
    try {
        const {
            products
        } = await api('inventory');
        const p = products.find(x => Number(x.id) === Number(id));
        await api('inventory', {
            method: 'PATCH',
            body: JSON.stringify({
                id,
                stock: Math.max(0, Number(p.stock) + change)
            })
        });
        await renderPage()
    } catch (e) {
        showAlert(e.message, 'danger')
    }
}
async function deleteProduct(id) {
    const product = state.products.find(item => Number(item.id) === Number(id));
    if (!product || !confirm(`Delete “${product.name}” from inventory and the online store? Past order receipts will be kept.`)) return;
    try {
        await api('inventory', { method: 'DELETE', body: JSON.stringify({ id }) });
        showAlert('Product removed from inventory and the online store.');
        await renderPage();
    } catch (error) {
        showAlert(error.message, 'danger');
    }
}
async function deleteCategory(index) {
    const category = state.shopCategories[index];
    if (!category || !confirm(`Delete “${category.name}” and remove its ${category.product_count} product(s) from inventory and the online store? Past order receipts will be kept.`)) return;
    try {
        await api('categories', { method: 'DELETE', body: JSON.stringify({ category: category.name }) });
        showAlert('Category and its products were removed from inventory and the online store.');
        await renderPage();
    } catch (error) {
        showAlert(error.message, 'danger');
    }
}
Object.assign(window, {
    go,
    toggleMarketAccountMenu,setAccountTab,openAddressForm,deleteSavedAddress,setDefaultAddress,saveAccountProfile,openEmailChange,saveAccountPassword,updatePasswordStrength,toggleAccountPassword,openForgotPassword,openPasswordReset,openEmailAction,
    openAppointment,
    updateOrder,
    openProductDetails,
    buyProduct,
    filterStoreCategory,
    searchProducts,
    setStoreMode,
    addProductToCart,
    updatePayment,
    emailPaidReceipt,
    openReceipt,
    updateAppointment,
    openProduct,
    adjustStock,
    openStoreBanner,
    deleteStoreBanner,
    openCategoryName,
    deleteProduct,
    deleteCategory,
    toggleAdminSidebar,
    toggleAdminNotifications,
    toggleAdminProfile,
    changeDashboardPeriod,
    openStaffUser,
    editStaffPermissions,
    setStaffRole,
    beginAdminTwoFactor,
    disableAdminTwoFactor,
    changeAdminPassword,
    removeCartItem,
    setCartQuantity,
    checkoutCart,
    paymentsPage,setPaymentFilter,openPaymentReview,approveManualPayment,rejectManualPayment,showOrderTracking,resubmitPaymentProof,savePaymentSettings,copyPaymentText
});

boot();
