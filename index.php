<?php
$viteDevServer = 'http://localhost:5173';
$isViteDev = isset($_GET['dev']) && $_GET['dev'] === '1'
    && in_array($_SERVER['REMOTE_ADDR'] ?? '', ['127.0.0.1', '::1'], true);
$viteEntry = null;
if (!$isViteDev) {
    $manifestPath = __DIR__ . '/assets/dist/.vite/manifest.json';
    if (is_file($manifestPath)) {
        $manifest = json_decode((string)file_get_contents($manifestPath), true);
        $viteEntry = is_array($manifest) ? ($manifest['assets/js/app.js'] ?? null) : null;
    }
}
?>
<!doctype html>
<html lang="en">

<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>Core Components | Store & Service</title>
  <link
    href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css"
    rel="stylesheet">
  <link href="assets/css/style.css?v=20261127-payment-modal" rel="stylesheet">
</head>

<body>
  <div id="authView" class="auth-page d-none">
    <div class="auth-card">
      <img class="brandmark" src="assets/images/core-components-logo.png" alt="Core Components logo">
      <div class="eyebrow mt-3">CORE COMPONENTS</div>
      <h1 id="authTitle">Welcome back</h1>
      <p class="text-secondary" id="authHint">Sign in to continue to your
        account.</p>
      <div id="authError" class="alert alert-danger d-none"></div>
      <form id="authForm" class="vstack gap-3">
        <div id="nameGroup" class="d-none"><label class="form-label">Full
            name</label><input class="form-control" name="name"
            autocomplete="name"></div>
        <div id="emailGroup"><label class="form-label">Email</label><input class="form-control"
            name="email" type="email" autocomplete="username" required></div>
        <div id="passwordGroup"><label class="form-label">Password</label><input
            class="form-control" name="password" type="password"
            autocomplete="current-password" required></div>
        <div id="twoFactorGroup" class="d-none"><label class="form-label">Authenticator code</label><input class="form-control" name="code" type="text" inputmode="numeric" autocomplete="one-time-code" pattern="[0-9]{6}" maxlength="6"></div>
        <button
          class="btn btn-primary w-100" id="authSubmit">Sign in</button>
      </form>
      <button class="btn btn-link w-100 mt-2" id="authToggle">Create a customer
        account</button>
      <button class="btn btn-link w-100 py-1" id="forgotPasswordBtn" type="button">Forgot password?</button>
    </div>
  </div>
  <div id="appView" class="d-none">
    <nav class="navbar navbar-expand-lg navbar-dark app-navbar">
      <div class="container-fluid px-lg-4"><a class="navbar-brand fw-bold"
          href="#" data-page="overview"><img class="brandmark-sm" src="assets/images/core-components-logo.png" alt=""> CORE
          COMPONENTS <small>STORE & SERVICE</small></a><button
          class="navbar-toggler" type="button" data-bs-toggle="collapse"
          data-bs-target="#mainNav"><span
            class="navbar-toggler-icon"></span></button>
        <div class="collapse navbar-collapse" id="mainNav">
          <div class="navbar-nav me-auto" id="navLinks"></div>
          <div class="d-flex align-items-center gap-3 text-white"><span
              id="currentUserLabel" class="small"></span><button id="logoutBtn"
              class="btn btn-outline-light btn-sm">Sign out</button></div>
        </div>
      </div>
    </nav>
    <main class="container-fluid px-lg-4 py-4">
      <div id="alertArea"></div>
      <div id="pageContent"></div>
    </main>
    <footer class="container-fluid px-lg-4 py-3 text-secondary small">Core
      Components · Store & Service Portal</footer>
  </div>
  <div class="modal fade" id="appModal" tabindex="-1">
    <div class="modal-dialog modal-dialog-centered">
      <div class="modal-content">
        <form id="modalForm">
          <div class="modal-header">
            <h5 class="modal-title" id="modalTitle"></h5><button type="button"
              class="btn-close" data-bs-dismiss="modal"></button>
          </div>
          <div class="modal-body" id="modalBody"></div>
          <div class="modal-footer"><button type="button" class="btn btn-light"
              data-bs-dismiss="modal">Cancel</button><button type="button"
              class="btn btn-outline-primary d-none" id="modalAddToCart">Add to cart</button><button type="button"
              class="btn btn-outline-secondary d-none" id="modalPrintReceipt">Print receipt</button><button
              class="btn btn-primary" id="modalSubmit">Save</button></div>
        </form>
      </div>
    </div>
  </div>
  <script
    src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js">
  </script>
  <?php if ($isViteDev): ?>
  <script type="module" src="<?= htmlspecialchars($viteDevServer . '/@vite/client', ENT_QUOTES, 'UTF-8') ?>"></script>
  <script type="module" src="<?= htmlspecialchars($viteDevServer . '/assets/js/app.js', ENT_QUOTES, 'UTF-8') ?>"></script>
  <?php elseif (is_array($viteEntry) && isset($viteEntry['file'])): ?>
  <script type="module" src="<?= htmlspecialchars('assets/dist/' . $viteEntry['file'], ENT_QUOTES, 'UTF-8') ?>"></script>
  <?php else: ?>
  <script src="assets/js/app.js?v=20261127-payment-modal"></script>
  <?php endif; ?>
</body>

</html>
