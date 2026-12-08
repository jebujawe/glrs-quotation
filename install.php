<?php
/**
 * One-time setup helper.
 *
 * - Verifies the server environment and database connection.
 * - Creates or resets the administrator password while the default
 *   credentials are still in use.
 *
 * DELETE THIS FILE after completing the setup.
 */

require_once __DIR__ . '/includes/functions.php';
require_once __DIR__ . '/includes/auth.php';

start_session();

$checks = [];
$checks[] = ['PHP version', PHP_VERSION, version_compare(PHP_VERSION, '7.4.0', '>=')];
$checks[] = ['PDO MySQL extension', extension_loaded('pdo_mysql') ? 'Enabled' : 'Missing', extension_loaded('pdo_mysql')];
$checks[] = ['Uploads directory writable', is_writable(dirname(UPLOADS_PATH)) ? 'Writable' : 'Not writable', is_dir(UPLOADS_PATH)];

$dbConnected = false;
$tablesOk = false;
$adminExists = false;
$usingDefault = false;
$dbError = '';

try {
    db();
    $dbConnected = true;
    $tables = db()->query('SHOW TABLES')->fetchAll(PDO::FETCH_COLUMN);
    $required = ['users', 'customers', 'services', 'quotations', 'quotation_items', 'quotation_status_history', 'settings'];
    $tablesOk = count(array_intersect($required, $tables)) === count($required);
    if ($tablesOk) {
        $admin = db_one('SELECT * FROM users WHERE role = ? ORDER BY id LIMIT 1', ['admin']);
        $adminExists = (bool) $admin;
        $usingDefault = $admin ? password_verify('admin123', $admin['password_hash']) : false;
    }
} catch (Throwable $e) {
    $dbError = $e->getMessage();
}

$message = '';
$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $dbConnected && $tablesOk) {
    if (!$adminExists || $usingDefault) {
        $username = trim((string) ($_POST['username'] ?? 'admin'));
        $fullName = trim((string) ($_POST['full_name'] ?? 'System Administrator'));
        $password = (string) ($_POST['password'] ?? '');
        $confirm = (string) ($_POST['confirm'] ?? '');

        if ($username === '' || $fullName === '') {
            $error = 'Username and full name are required.';
        } elseif (strlen($password) < 6) {
            $error = 'Choose a password with at least 6 characters.';
        } elseif ($password !== $confirm) {
            $error = 'The passwords do not match.';
        } else {
            $hash = password_hash($password, PASSWORD_DEFAULT);
            if ($adminExists) {
                db_query('UPDATE users SET username = ?, full_name = ?, password_hash = ? WHERE id = ?',
                    [$username, $fullName, $hash, $admin['id']]);
            } else {
                db_query('INSERT INTO users (username, password_hash, full_name, role, is_active) VALUES (?, ?, ?, ?, 1)',
                    [$username, $hash, $fullName, 'admin']);
            }
            $message = 'Administrator account is ready. You may now sign in and delete install.php.';
            $usingDefault = false;
            $adminExists = true;
        }
    } else {
        $error = 'Setup already completed — the administrator password is no longer the default. Use Business Settings to change it.';
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Setup &middot; <?= e(APP_SHORT_NAME) ?></title>
<link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet">
<style>
    :root { --brand:#0f766e; --brand2:#0d9488; --accent:#d97706; }
    * { box-sizing: border-box; }
    body { margin:0; font-family:"Inter","Segoe UI",system-ui,Arial,sans-serif; background:#0f172a; color:#e2e8f0; padding:40px 18px; }
    .wrap { max-width:760px; margin:0 auto; }
    h1 { font-size:22px; margin:0 0 6px; color:#fff; }
    .sub { color:#94a3b8; margin-bottom:24px; font-size:14px; }
    .card { background:#1e293b; border:1px solid #334155; border-radius:16px; padding:24px; margin-bottom:18px; }
    h2 { font-size:15px; margin:0 0 14px; color:#f8fafc; text-transform:uppercase; letter-spacing:.6px; font-size:12px; }
    table { width:100%; border-collapse:collapse; font-size:13.5px; }
    td { padding:8px 0; border-bottom:1px solid #334155; }
    td:last-child { text-align:right; font-weight:600; }
    .ok { color:#4ade80; } .bad { color:#f87171; }
    label { display:block; font-size:12.5px; color:#cbd5e1; margin:14px 0 6px; font-weight:600; }
    input { width:100%; padding:10px 12px; border-radius:10px; border:1px solid #475569; background:#0f172a; color:#f1f5f9; font-size:14px; font-family:inherit; }
    input:focus { outline:0; border-color:var(--brand2); }
    button { margin-top:20px; width:100%; padding:12px; border:0; border-radius:10px; background:var(--brand2); color:#fff; font-size:15px; font-weight:700; cursor:pointer; font-family:inherit; }
    button:hover { background:var(--brand); }
    .msg { padding:12px 16px; border-radius:10px; margin-bottom:16px; font-size:13.5px; }
    .msg.ok { background:#052e26; color:#6ee7b7; border:1px solid #065f46; }
    .msg.err { background:#3f1d1d; color:#fca5a5; border:1px solid #7f1d1d; }
    code { background:#0f172a; padding:2px 6px; border-radius:5px; color:#7dd3fc; }
    a { color:#5eead4; }
    .hint { font-size:12.5px; color:#94a3b8; margin-top:10px; line-height:1.6; }
</style>
</head>
<body>
<div class="wrap">
    <h1>Gloria's Quotation System &mdash; Setup</h1>
    <div class="sub">Verify your environment and secure the administrator account.</div>

    <?php if ($message): ?><div class="msg ok"><?= e($message) ?></div><?php endif; ?>
    <?php if ($error): ?><div class="msg err"><?= e($error) ?></div><?php endif; ?>

    <div class="card">
        <h2>Environment</h2>
        <table>
            <?php foreach ($checks as [$label, $value, $pass]): ?>
                <tr><td><?= e($label) ?></td><td class="<?= $pass ? 'ok' : 'bad' ?>"><?= e($value) ?></td></tr>
            <?php endforeach; ?>
            <tr><td>Database connection</td><td class="<?= $dbConnected ? 'ok' : 'bad' ?>"><?= $dbConnected ? 'Connected to ' . e(DB_NAME) : 'Failed' ?></td></tr>
            <tr><td>Required tables</td><td class="<?= $tablesOk ? 'ok' : 'bad' ?>"><?= $tablesOk ? 'All present' : 'Missing — import database/glrs_quotation.sql' ?></td></tr>
        </table>
        <?php if ($dbError): ?><div class="hint">Database error: <?= e($dbError) ?></div><?php endif; ?>
    </div>

    <div class="card">
        <h2>Administrator Account</h2>
        <?php if (!$dbConnected || !$tablesOk): ?>
            <div class="hint">Import <code>database/glrs_quotation.sql</code> through phpMyAdmin first, then reload this page.</div>
        <?php elseif (!$adminExists || $usingDefault): ?>
            <div class="hint">Set your own administrator credentials. This option is available only while the default password is still active.</div>
            <form method="post">
                <label>Username</label>
                <input type="text" name="username" value="admin" required>
                <label>Full Name</label>
                <input type="text" name="full_name" value="System Administrator" required>
                <label>New Password</label>
                <input type="password" name="password" minlength="6" required>
                <label>Confirm Password</label>
                <input type="password" name="confirm" minlength="6" required>
                <button type="submit">Save Administrator</button>
            </form>
        <?php else: ?>
            <div class="hint ok">The administrator account is already secured. You can now delete this file and sign in at <a href="<?= e(BASE_URL) ?>/login.php"><?= e(BASE_URL) ?>/login.php</a>.</div>
        <?php endif; ?>
    </div>

    <div class="card">
        <h2>Next Steps</h2>
        <div class="hint">
            1. Sign in and review <strong>Business Settings</strong>.<br>
            2. Upload the shop logo (PNG/JPG/SVG, square) under Settings &rarr; Business Logo.<br>
            3. Verify the <strong>Service Catalog</strong> prices for your current rates.<br>
            4. <strong>Delete <code>install.php</code></strong> once setup is complete.
        </div>
    </div>
</div>
</body>
</html>
