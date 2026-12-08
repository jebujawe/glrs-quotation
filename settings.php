<?php
/**
 * Business settings, branding, security and user management.
 */

require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/icons.php';

require_login();

$user = current_user();
$isAdmin = is_admin();
$logoUrl = business_logo_url();
$hasUploadedLogo = business_has_custom_logo();
$mySignatureUrl = user_signature_url((int) ($user['id'] ?? 0));
$hasMySignature = user_has_signature((int) ($user['id'] ?? 0));
$users = $isAdmin ? db_all('SELECT id, username, full_name, email, role, is_active, last_login, created_at FROM users ORDER BY role, full_name') : [];

/* Which settings view to show, driven by the sidebar navigation. */
$view = (string) ($_GET['view'] ?? 'settings');
if (!in_array($view, ['settings', 'users', 'backup'], true)) {
    $view = 'settings';
}
if ($view === 'users' && !$isAdmin) {
    $view = 'settings';
}

if ($view === 'users') {
    $page_title = 'User Management';
    $page_subtitle = 'Create and manage supervisor and administrator accounts';
} elseif ($view === 'backup') {
    $page_title = 'Database Backup';
    $page_subtitle = 'Download a complete SQL backup of your business data';
} else {
    $page_title = 'Business Settings';
    $page_subtitle = 'Business information, branding, quotation defaults and security';
}
$active_nav = $view;

include __DIR__ . '/includes/header.php';
?>

<div class="page-header">
    <div class="page-title">
        <h1><?= e($page_title) ?></h1>
        <p><?= e($page_subtitle) ?></p>
    </div>
</div>

<?php if ($view === 'users' && $isAdmin): ?>
<!-- User management -->
<div class="card">
    <div class="card-header">
        <h3><?= icon('users', 18) ?> User Accounts</h3>
        <div class="spacer"></div>
        <button class="btn btn-secondary btn-sm" onclick="openUserForm()"><?= icon('plus', 15) ?> Add User</button>
    </div>
    <div class="card-body flush">
        <div class="table-wrap">
            <table class="data">
                <thead><tr><th>User</th><th>Username</th><th>Role</th><th>Last Login</th><th class="text-right">Actions</th></tr></thead>
                <tbody>
                <?php foreach ($users as $u): ?>
                    <tr>
                        <td>
                            <div class="cell-flex">
                                <span class="avatar-tile"><?= e(strtoupper(substr($u['full_name'], 0, 1))) ?></span>
                                <div>
                                    <div class="strong"><?= e($u['full_name']) ?></div>
                                    <div class="cell-sub"><?= e($u['email'] ?: 'No email') ?></div>
                                </div>
                            </div>
                        </td>
                        <td class="mono"><?= e($u['username']) ?></td>
                        <td>
                            <?php
                            $roleLabel = $u['role'] === 'admin' ? 'Administrator' : 'Supervisor';
                            $roleClass = $u['role'] === 'admin' ? 'status-approved' : 'status-draft';
                            ?>
                            <span class="status-pill <?= $roleClass ?>"><?= e($roleLabel) ?></span>
                            <?php if (!$u['is_active']): ?><span class="status-pill status-cancelled">Inactive</span><?php endif; ?>
                        </td>
                        <td class="muted nowrap"><?= e($u['last_login'] ? format_datetime($u['last_login']) : 'Never') ?></td>
                        <td>
                            <div class="row-actions">
                                <button class="btn btn-icon btn-secondary" title="Edit" onclick='openUserForm(<?= json_encode($u, JSON_HEX_APOS | JSON_HEX_QUOT) ?>)'><?= icon('edit', 15) ?></button>
                                <?php if ((int) $u['id'] !== (int) $user['id']): ?>
                                    <button class="btn btn-icon btn-secondary" title="Toggle active" onclick="toggleUser(<?= (int) $u['id'] ?>)"><?= icon($u['is_active'] ? 'check' : 'x', 15) ?></button>
                                    <button class="btn btn-icon btn-danger" title="Delete" onclick="deleteUser(<?= (int) $u['id'] ?>, <?= htmlspecialchars(json_encode($u['full_name']), ENT_QUOTES) ?>)"><?= icon('trash', 15) ?></button>
                                <?php endif; ?>
                            </div>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<?php elseif ($view === 'backup'): ?>
<!-- Database backup (administrator only) -->
<?php if ($isAdmin): ?>
<div class="card">
    <div class="card-header"><h3><?= icon('database', 18) ?> Backup</h3></div>
    <div class="card-body">
        <p class="muted" style="font-size:13px">Download a complete SQL backup of all quotations, customers, services and settings. Store it safely and restore it through phpMyAdmin when needed.</p>
        <a class="btn btn-primary" href="<?= e(BASE_URL) ?>/api/settings.php?action=backup"><?= icon('download', 16) ?> Download Database Backup</a>
    </div>
</div>
<?php else: ?>
<div class="card">
    <div class="card-body">
        <div class="alert alert-warning" style="margin:0">
            <?= icon('lock', 16) ?> Database backup is restricted to administrators.
        </div>
    </div>
</div>
<?php endif; ?>

<?php else: ?>
<div class="grid grid-main-aside">
    <div>
        <!-- Business information -->
        <div class="card mb-3">
            <div class="card-header"><h3><?= icon('briefcase', 18) ?> Business Information</h3></div>
            <div class="card-body">
                <?php if (!$isAdmin): ?>
                    <div class="alert alert-info" style="margin-bottom:14px">
                        <?= icon('lock', 15) ?> Business identity details are managed by an administrator. You may still update quotation defaults and your own signature.
                    </div>
                <?php endif; ?>
                <form onsubmit="return saveSettings(event)">
                    <div class="form-grid">
                        <div class="form-row span-full" style="margin-bottom:0">
                            <label class="form-label">Business Name</label>
                            <input class="input" type="text" name="business_name" value="<?= e(get_setting('business_name', APP_NAME)) ?>"<?= $isAdmin ? '' : ' disabled' ?>>
                        </div>
                        <div class="form-row span-full" style="margin-bottom:0">
                            <label class="form-label">Business Address</label>
                            <input class="input" type="text" name="business_address" value="<?= e(get_setting('business_address', '')) ?>"<?= $isAdmin ? '' : ' disabled' ?>>
                        </div>
                        <div class="form-row" style="margin-bottom:0">
                            <label class="form-label">Contact Number</label>
                            <input class="input" type="text" name="contact_number" value="<?= e(get_setting('contact_number', '')) ?>"<?= $isAdmin ? '' : ' disabled' ?>>
                        </div>
                        <div class="form-row" style="margin-bottom:0">
                            <label class="form-label">Email Address</label>
                            <input class="input" type="email" name="email_address" value="<?= e(get_setting('email_address', '')) ?>"<?= $isAdmin ? '' : ' disabled' ?>>
                        </div>
                        <div class="form-row" style="margin-bottom:0">
                            <label class="form-label">TIN (optional)</label>
                            <input class="input" type="text" name="tin" value="<?= e(get_setting('tin', '')) ?>"<?= $isAdmin ? '' : ' disabled' ?>>
                        </div>
                    </div>
                    <?php if ($isAdmin): ?>
                    <div class="form-actions mt-3">
                        <button type="submit" class="btn btn-primary"><?= icon('save', 16) ?> Save Business Information</button>
                    </div>
                    <?php endif; ?>
                </form>
            </div>
        </div>

        <!-- Quotation defaults -->
        <div class="card mb-3">
            <div class="card-header"><h3><?= icon('file-text', 18) ?> Quotation Defaults</h3></div>
            <div class="card-body">
                <form onsubmit="return saveSettings(event)">
                    <div class="form-grid">
                        <div class="form-row" style="margin-bottom:0">
                            <label class="form-label">Quotation Number Prefix</label>
                            <input class="input mono" type="text" name="quotation_prefix" value="<?= e(get_setting('quotation_prefix', 'GLRS')) ?>">
                            <div class="form-hint">Example: <?= e(get_setting('quotation_prefix', 'GLRS')) ?>-<?= date('Y') ?>-0001</div>
                        </div>
                        <div class="form-row" style="margin-bottom:0">
                            <label class="form-label">Default Validity (days)</label>
                            <input class="input" type="number" min="1" name="default_validity_days" value="<?= e(get_setting('default_validity_days', 15)) ?>">
                        </div>
                        <div class="form-row" style="margin-bottom:0">
                            <label class="form-label">Currency Symbol</label>
                            <input class="input" type="text" name="currency_symbol" value="<?= e(get_setting('currency_symbol', DEFAULT_CURRENCY_SYMBOL)) ?>">
                        </div>
                        <div class="form-row" style="margin-bottom:0">
                            <label class="form-label">Authorized Signatory</label>
                            <input class="input" type="text" name="signatory" value="<?= e(get_setting('signatory', '')) ?>"<?= $isAdmin ? '' : ' disabled' ?>>
                        </div>
                        <div class="form-row span-full" style="margin-bottom:0">
                            <label class="form-label">Signatory Position</label>
                            <input class="input" type="text" name="signatory_position" value="<?= e(get_setting('signatory_position', '')) ?>"<?= $isAdmin ? '' : ' disabled' ?>>
                        </div>
                        <div class="form-row span-full" style="margin-bottom:0">
                            <label class="form-label">Default Terms &amp; Conditions</label>
                            <textarea class="textarea" name="default_terms" rows="6"><?= e(get_setting('default_terms', '')) ?></textarea>
                            <div class="form-hint">Pre-filled into every new quotation (editable per quotation).</div>
                        </div>
                    </div>
                    <div class="form-actions mt-3">
                        <button type="submit" class="btn btn-primary"><?= icon('save', 16) ?> Save Quotation Defaults</button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <!-- Aside -->
    <div>
        <div class="card mb-3">
            <div class="card-header"><h3><?= icon('image', 18) ?> Business Logo</h3></div>
            <div class="card-body">
                <div style="text-align:center;margin-bottom:16px">
                    <img id="logoPreview" src="<?= e($logoUrl ?: ASSETS_URL . '/img/logo-default.svg') ?>"
                         alt="Business logo"
                         style="width:120px;height:120px;object-fit:contain;border-radius:16px;border:1px solid var(--border);padding:10px;background:#fff;margin:0 auto">
                    <p class="form-hint" style="margin-top:10px">Shown on the login page, sidebar and official quotations.</p>
                </div>
                <?php if ($isAdmin): ?>
                <form onsubmit="return uploadLogo(event)">
                    <input class="input" type="file" name="logo" id="logoInput" accept="image/png,image/jpeg,image/webp,image/gif,image/svg+xml" style="padding:7px">
                    <div class="form-hint">PNG, JPG, WEBP, GIF or SVG &middot; max 5 MB &middot; square images work best.</div>
                    <div class="form-actions mt-2">
                        <button type="submit" class="btn btn-primary btn-block"><?= icon('upload', 16) ?> Upload Logo</button>
                    </div>
                </form>
                <?php if ($hasUploadedLogo): ?>
                    <button class="btn btn-ghost btn-block mt-1" onclick="resetLogo()"><?= icon('refresh', 15) ?> Reset to default mark</button>
                <?php endif; ?>
                <?php else: ?>
                    <p class="form-hint" style="text-align:center;margin:0"><?= icon('lock', 14) ?> Logo changes require an administrator.</p>
                <?php endif; ?>
            </div>
        </div>

        <!-- Every logged-in user can manage their own signature -->
        <div class="card mb-3">
            <div class="card-header"><h3><?= icon('edit', 18) ?> My Signature</h3></div>
            <div class="card-body">
                <div style="text-align:center;margin-bottom:16px">
                    <div id="mySignaturePreview"
                         style="min-height:70px;border-radius:12px;border:1px dashed var(--border);padding:14px;background:#fff;display:flex;align-items:center;justify-content:center">
                        <?php if ($mySignatureUrl): ?>
                            <img src="<?= e($mySignatureUrl) ?>" alt="My signature"
                                 style="max-height:60px;max-width:100%;object-fit:contain">
                        <?php else: ?>
                            <span class="form-hint">You haven't uploaded your signature yet.</span>
                        <?php endif; ?>
                    </div>
                    <p class="form-hint" style="margin-top:10px">This is stamped on the quotations you prepare. A transparent PNG works best.</p>
                </div>
                <form onsubmit="return uploadMySignature(event)">
                    <input class="input" type="file" name="signature" id="mySignatureInput" accept="image/png,image/jpeg,image/webp,image/gif,image/svg+xml" style="padding:7px">
                    <div class="form-hint">PNG, JPG, WEBP, GIF or SVG &middot; max 5 MB.</div>
                    <div class="form-actions mt-2">
                        <button type="submit" class="btn btn-primary btn-block"><?= icon('upload', 16) ?> Upload My Signature</button>
                    </div>
                </form>
                <?php if ($hasMySignature): ?>
                    <button class="btn btn-ghost btn-block mt-1" onclick="resetMySignature()"><?= icon('trash', 15) ?> Remove my signature</button>
                <?php endif; ?>
            </div>
        </div>

        <div class="card">
            <div class="card-header"><h3><?= icon('lock', 18) ?> Change Password</h3></div>
            <div class="card-body">
                <form onsubmit="return changePassword(event)">
                    <div class="form-row">
                        <label class="form-label">Current Password</label>
                        <input class="input" type="password" name="current_password" required>
                    </div>
                    <div class="form-row">
                        <label class="form-label">New Password</label>
                        <input class="input" type="password" name="new_password" minlength="6" required>
                    </div>
                    <div class="form-row">
                        <label class="form-label">Confirm New Password</label>
                        <input class="input" type="password" name="confirm_password" minlength="6" required>
                    </div>
                    <button type="submit" class="btn btn-primary btn-block"><?= icon('lock', 16) ?> Update Password</button>
                </form>
            </div>
        </div>
    </div>
</div>
<?php endif; ?>

<!-- User modal (admin only) -->
<?php if ($isAdmin): ?>
<div class="modal-backdrop" id="userModal">
    <div class="modal">
        <div class="modal-header"><h3 id="userModalTitle">Add User</h3><button class="close" data-close-modal>&times;</button></div>
        <form onsubmit="return saveUser(event)">
            <input type="hidden" name="id" id="user_id" value="0">
            <div class="modal-body">
                <div class="form-grid">
                    <div class="form-row" style="margin-bottom:0">
                        <label class="form-label">Full Name <span class="req">*</span></label>
                        <input class="input" type="text" name="full_name" id="user_full_name" required>
                    </div>
                    <div class="form-row" style="margin-bottom:0">
                        <label class="form-label">Username <span class="req">*</span></label>
                        <input class="input" type="text" name="username" id="user_username" required>
                    </div>
                    <div class="form-row" style="margin-bottom:0">
                        <label class="form-label">Email</label>
                        <input class="input" type="email" name="email" id="user_email">
                    </div>
                    <div class="form-row" style="margin-bottom:0">
                        <label class="form-label">Role</label>
                        <select class="select" name="role" id="user_role">
                            <option value="supervisor">Supervisor</option>
                            <option value="admin">Administrator</option>
                        </select>
                    </div>
                    <div class="form-row span-full" style="margin-bottom:0">
                        <label class="form-label">Password <span class="form-hint" id="pwHint" style="display:inline">(leave blank to keep current)</span></label>
                        <input class="input" type="password" name="password" id="user_password" minlength="6">
                    </div>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-close-modal>Cancel</button>
                <button type="submit" class="btn btn-primary"><?= icon('save', 16) ?> Save User</button>
            </div>
        </form>
    </div>
</div>
<?php endif; ?>

<?php
$inline_script = <<<'JS'
window.saveSettings = async function (e) {
    e.preventDefault();
    const form = e.target;
    const res = await GLRS.request(GLRS.baseUrl + '/api/settings.php?action=save', { method: 'POST', data: new FormData(form) });
    if (res.data.success) { GLRS.toast(res.data.message, 'success'); setTimeout(() => location.reload(), 800); }
    else GLRS.toast(res.data.message || 'Unable to save settings.', 'error');
    return false;
};

window.uploadLogo = async function (e) {
    e.preventDefault();
    const input = document.getElementById('logoInput');
    if (!input.files.length) { GLRS.toast('Please choose an image file first.', 'warning'); return false; }
    const fd = new FormData();
    fd.append('logo', input.files[0]);
    const res = await GLRS.request(GLRS.baseUrl + '/api/settings.php?action=upload_logo', { method: 'POST', data: fd });
    if (res.data.success) {
        GLRS.toast(res.data.message, 'success');
        document.getElementById('logoPreview').src = res.data.url;
        setTimeout(() => location.reload(), 1000);
    } else GLRS.toast(res.data.message || 'Upload failed.', 'error');
    return false;
};

window.resetLogo = async function () {
    const ok = await GLRS.confirm({ title: 'Reset logo?', message: 'The uploaded logo will be removed and the default mark used instead.', confirmText: 'Reset logo' });
    if (!ok) return;
    const res = await GLRS.request(GLRS.baseUrl + '/api/settings.php?action=reset_logo', { method: 'POST', data: new FormData() });
    if (res.data.success) { GLRS.toast(res.data.message, 'success'); setTimeout(() => location.reload(), 800); }
    else GLRS.toast(res.data.message || 'Unable to reset.', 'error');
};

window.uploadMySignature = async function (e) {
    e.preventDefault();
    const input = document.getElementById('mySignatureInput');
    if (!input.files.length) { GLRS.toast('Please choose an image file first.', 'warning'); return false; }
    const fd = new FormData();
    fd.append('signature', input.files[0]);
    const res = await GLRS.request(GLRS.baseUrl + '/api/settings.php?action=upload_my_signature', { method: 'POST', data: fd });
    if (res.data.success) {
        GLRS.toast(res.data.message, 'success');
        const preview = document.getElementById('mySignaturePreview');
        preview.innerHTML = '<img src="' + res.data.url + '" alt="My signature" style="max-height:60px;max-width:100%;object-fit:contain">';
        setTimeout(() => location.reload(), 1000);
    } else GLRS.toast(res.data.message || 'Upload failed.', 'error');
    return false;
};

window.resetMySignature = async function () {
    const ok = await GLRS.confirm({ title: 'Remove my signature?', message: 'Your signature will be removed and will no longer appear on quotations you prepare.', confirmText: 'Remove' });
    if (!ok) return;
    const res = await GLRS.request(GLRS.baseUrl + '/api/settings.php?action=reset_my_signature', { method: 'POST', data: new FormData() });
    if (res.data.success) { GLRS.toast(res.data.message, 'success'); setTimeout(() => location.reload(), 800); }
    else GLRS.toast(res.data.message || 'Unable to remove.', 'error');
};

window.changePassword = async function (e) {
    e.preventDefault();
    const form = e.target;
    const res = await GLRS.request(GLRS.baseUrl + '/api/settings.php?action=change_password', { method: 'POST', data: new FormData(form) });
    if (res.data.success) { GLRS.toast(res.data.message, 'success'); form.reset(); }
    else GLRS.toast(res.data.message || 'Unable to change password.', 'error');
    return false;
};

window.openUserForm = function (u) {
    const form = document.querySelector('#userModal form');
    form.reset();
    document.getElementById('pwHint').style.display = 'inline';
    if (u) {
        document.getElementById('userModalTitle').textContent = 'Edit User';
        document.getElementById('user_id').value = u.id;
        document.getElementById('user_full_name').value = u.full_name;
        document.getElementById('user_username').value = u.username;
        document.getElementById('user_email').value = u.email || '';
        document.getElementById('user_role').value = u.role;
    } else {
        document.getElementById('userModalTitle').textContent = 'Add User';
        document.getElementById('user_id').value = 0;
        document.getElementById('pwHint').style.display = 'none';
    }
    GLRS.openModal('userModal');
};

window.saveUser = async function (e) {
    e.preventDefault();
    const res = await GLRS.request(GLRS.baseUrl + '/api/settings.php?action=user_save', { method: 'POST', data: new FormData(e.target) });
    if (res.data.success) { GLRS.toast(res.data.message, 'success'); GLRS.closeModal('userModal'); setTimeout(() => location.reload(), 800); }
    else GLRS.toast(res.data.message || 'Unable to save user.', 'error');
    return false;
};

window.toggleUser = async function (id) {
    const fd = new FormData(); fd.append('id', id);
    const res = await GLRS.request(GLRS.baseUrl + '/api/settings.php?action=user_toggle', { method: 'POST', data: fd });
    if (res.data.success) { GLRS.toast(res.data.message, 'success'); setTimeout(() => location.reload(), 600); }
    else GLRS.toast(res.data.message || 'Unable to update.', 'error');
};

window.deleteUser = async function (id, name) {
    const ok = await GLRS.confirm({ title: 'Delete user?', message: name + '\'s account will be permanently removed.', confirmText: 'Delete' });
    if (!ok) return;
    const fd = new FormData(); fd.append('id', id);
    const res = await GLRS.request(GLRS.baseUrl + '/api/settings.php?action=user_delete', { method: 'POST', data: fd });
    if (res.data.success) { GLRS.toast(res.data.message, 'success'); setTimeout(() => location.reload(), 600); }
    else GLRS.toast(res.data.message || 'Unable to delete.', 'error');
};
JS;
include __DIR__ . '/includes/footer.php';
