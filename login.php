<?php
/**
 * Sign-in page.
 */

require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/icons.php';

start_session();

if (is_logged_in()) {
    redirect('dashboard.php');
}

$error = '';
$username = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verify_csrf()) {
        $error = 'Your session expired. Please try again.';
    } else {
        $username = post('username', '');
        $password = $_POST['password'] ?? '';

        if ($username === '' || $password === '') {
            $error = 'Please enter both your username and password.';
        } else {
            $result = attempt_login($username, $password);
            if ($result['ok']) {
                $redirect = $_SESSION['redirect_after_login'] ?? 'dashboard.php';
                unset($_SESSION['redirect_after_login']);
                set_flash('success', $result['message']);
                if (preg_match('#^https?://#', (string) $redirect)) {
                    header('Location: ' . $redirect);
                    exit;
                }
                redirect($redirect ?: 'dashboard.php');
            } else {
                $error = $result['message'];
            }
        }
    }
}

$logo_url = business_logo_url() ?: ASSETS_URL . '/img/logo-default.svg';
$business_name = get_setting('business_name', APP_NAME);
$business_address = get_setting('business_address', '');
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Sign In &middot; <?= e(APP_SHORT_NAME) ?></title>
<meta name="app-base" content="<?= e(BASE_URL) ?>">
<meta name="app-currency" content="<?= e(get_setting('currency_symbol', DEFAULT_CURRENCY_SYMBOL)) ?>">
<link rel="icon" href="<?= e($logo_url) ?>">
<link rel="stylesheet" href="<?= e(ASSETS_URL) ?>/fonts/inter.css?v=<?= e(APP_VERSION) ?>">
<script>
(function () {
    try {
        var saved = localStorage.getItem('glrs-theme');
        var dark = saved ? saved === 'dark' : window.matchMedia('(prefers-color-scheme: dark)').matches;
        if (dark) document.documentElement.dataset.theme = 'dark';
    } catch (e) {}
})();
</script>
<link rel="stylesheet" href="<?= e(ASSETS_URL) ?>/css/style.css?v=<?= e(APP_VERSION) ?>">
</head>
<body>
<div class="auth-wrap">
    <aside class="auth-aside">
        <div class="brandline">
            <img src="<?= e($logo_url) ?>" alt="Logo">
            <div class="bl-text">
                <strong><?= e($business_name) ?></strong>
                <span>Quotation Management</span>
            </div>
        </div>
        <div class="hero">
            <span class="auth-kicker"><?= icon('lock', 13) ?> Official Quotation Platform</span>
            <h2><?= e(APP_SHORT_NAME) ?></h2>
            <p>Manage your printing and embroidery services, build itemised quotations, and issue polished, official documents to your customers.</p>
            <div class="auth-features">
                <div class="auth-feature"><span class="ic"><?= icon('file-text', 17) ?></span> Create &amp; track quotations end-to-end</div>
                <div class="auth-feature"><span class="ic"><?= icon('grid', 17) ?></span> Manage your service and price catalog</div>
                <div class="auth-feature"><span class="ic"><?= icon('bar-chart', 17) ?></span> Monitor sales and performance analytics</div>
            </div>
        </div>
        <div class="aside-foot">&copy; <?= date('Y') ?> <?= e($business_name) ?></div>
    </aside>

    <main class="auth-main">
        <button class="theme-toggle auth-theme-toggle" type="button" data-theme-toggle aria-label="Switch to dark mode" aria-pressed="false" title="Switch to dark mode">
            <span class="theme-icon theme-icon-moon"><?= icon('moon', 18) ?></span>
            <span class="theme-icon theme-icon-sun"><?= icon('sun', 18) ?></span>
        </button>
        <div class="auth-card">
            <div class="auth-logo-mobile"><img src="<?= e($logo_url) ?>" alt="Logo"></div>
            <h1>Welcome back</h1>
            <p class="auth-sub">Sign in to access <?= e(APP_SHORT_NAME) ?>.</p>

            <?php if ($error !== ''): ?>
                <div class="alert alert-error">
                    <?= icon('alert', 18) ?>
                    <div><?= e($error) ?></div>
                </div>
            <?php endif; ?>

            <?php foreach (get_flashes() as $__flash): ?>
                <div class="alert alert-<?= e($__flash['type']) ?>">
                    <?= icon($__flash['type'] === 'success' ? 'check-circle' : 'alert', 18) ?>
                    <div><?= e($__flash['message']) ?></div>
                </div>
            <?php endforeach; ?>

            <div class="card">
                <form method="post" action="<?= e(BASE_URL) ?>/login.php" autocomplete="on">
                    <?= csrf_field() ?>
                    <div class="form-row">
                        <label class="form-label" for="username">Username</label>
                        <div class="auth-field">
                            <?= icon('user', 17, 'field-icon') ?>
                            <input class="input" type="text" id="username" name="username" value="<?= e($username) ?>"
                                   placeholder="Enter your username" autofocus required>
                        </div>
                    </div>
                    <div class="form-row">
                        <label class="form-label" for="password">Password</label>
                        <div class="auth-field has-toggle">
                            <?= icon('lock', 17, 'field-icon') ?>
                            <input class="input" type="password" id="password" name="password"
                                   placeholder="Enter your password" required>
                            <button type="button" class="auth-toggle" id="pwToggle"
                                    aria-label="Show password" title="Show password"><?= icon('eye', 17) ?></button>
                        </div>
                    </div>
                    <button type="submit" class="btn btn-primary btn-block btn-lg"><?= icon('log-in', 18) ?> Sign in</button>
                </form>
            </div>

            <p class="auth-foot">Authorised personnel only &middot; <?= e($business_name) ?></p>
        </div>
    </main>
</div>
<script src="<?= e(ASSETS_URL) ?>/js/app.js?v=<?= e(APP_VERSION) ?>"></script>
<script>
(function () {
    var toggle = document.getElementById('pwToggle');
    var input = document.getElementById('password');
    if (!toggle || !input) return;
    toggle.addEventListener('click', function () {
        var show = input.type === 'password';
        input.type = show ? 'text' : 'password';
        toggle.classList.toggle('is-on', show);
        toggle.setAttribute('aria-label', show ? 'Hide password' : 'Show password');
        toggle.setAttribute('title', show ? 'Hide password' : 'Show password');
    });
})();
</script>
</body>
</html>
