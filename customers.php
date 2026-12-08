<?php
/**
 * Customer management.
 */

require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/icons.php';

require_login();

$page_title = 'Customers';
$page_subtitle = 'Your customer database and transaction history';
$active_nav = 'customers';

$q = trim((string) ($_GET['q'] ?? ''));
$sort = $_GET['sort'] ?? 'name';
$dir = strtolower($_GET['dir'] ?? 'asc') === 'desc' ? 'DESC' : 'ASC';
$sortable = ['name' => 'c.name', 'created_at' => 'c.created_at'];
$sortCol = $sortable[$sort] ?? 'c.name';

$where = '';
$params = [];
if ($q !== '') {
    $where = 'WHERE c.name LIKE ? OR c.contact_number LIKE ? OR c.email LIKE ? OR c.address LIKE ?';
    $like = '%' . $q . '%';
    $params = [$like, $like, $like, $like];
}

$total = (int) db_value("SELECT COUNT(*) FROM customers c $where", $params);
$pg = paginate($total, 10);

$customers = db_all(
    "SELECT c.*,
            (SELECT COUNT(*) FROM quotations q WHERE q.customer_id = c.id) AS quotation_count,
            (SELECT COALESCE(SUM(q.grand_total),0) FROM quotations q WHERE q.customer_id = c.id AND q.status <> 'cancelled') AS total_value,
            (SELECT MAX(q.quotation_date) FROM quotations q WHERE q.customer_id = c.id) AS last_quotation
     FROM customers c
     $where
     ORDER BY $sortCol $dir
     LIMIT {$pg['per_page']} OFFSET {$pg['offset']}",
    $params
);

include __DIR__ . '/includes/header.php';
?>

<div class="page-header">
    <div class="page-title">
        <h1>Customers</h1>
        <p><?= number_format($total) ?> registered customer<?= $total === 1 ? '' : 's' ?></p>
    </div>
    <div class="page-actions">
        <button class="btn btn-primary" onclick="openCustomerForm()"><?= icon('plus', 16) ?> Add Customer</button>
    </div>
</div>

<div class="card">
    <form class="toolbar" method="get" action="<?= e(BASE_URL) ?>/customers.php">
        <div class="search-input" style="min-width:280px">
            <?= icon('search', 16) ?>
            <input class="input" type="text" name="q" placeholder="Search by name, contact, email or address…" value="<?= e($q) ?>">
        </div>
        <button class="btn btn-secondary btn-sm" type="submit"><?= icon('search', 14) ?> Search</button>
        <?php if ($q !== ''): ?>
            <a class="btn btn-ghost btn-sm" href="<?= e(BASE_URL) ?>/customers.php"><?= icon('x', 14) ?> Clear</a>
        <?php endif; ?>
        <span class="spacer"></span>
        <span class="muted" style="font-size:12.5px">Showing <?= count($customers) ?> of <?= number_format($total) ?></span>
    </form>

    <div class="card-body flush">
        <?php if ($customers): ?>
            <div class="table-wrap">
                <table class="data">
                    <thead>
                        <tr>
                            <th>Customer</th>
                            <th>Contact</th>
                            <th>Address</th>
                            <th class="text-center">Quotations</th>
                            <th class="text-right">Total Value</th>
                            <th>Registered</th>
                            <th class="text-right">Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                    <?php foreach ($customers as $c): ?>
                        <tr>
                            <td>
                                <div class="cell-flex">
                                    <span class="avatar-tile"><?= e(strtoupper(substr($c['name'], 0, 1))) ?></span>
                                    <div>
                                        <div class="strong"><?= e($c['name']) ?></div>
                                        <div class="cell-sub"><?= e($c['email'] ?: 'No email') ?></div>
                                    </div>
                                </div>
                            </td>
                            <td class="nowrap"><?= e($c['contact_number'] ?: '—') ?></td>
                            <td><span class="muted" style="font-size:12.5px"><?= e($c['address'] ?: '—') ?></span></td>
                            <td class="text-center">
                                <a href="<?= e(BASE_URL) ?>/quotations.php?customer=<?= (int) $c['id'] ?>"
                                   class="strong" style="font-size:13.5px"><?= number_format((float) $c['quotation_count']) ?></a>
                                <?php if ($c['last_quotation']): ?>
                                    <div class="cell-sub">last <?= e(format_date($c['last_quotation'], 'M d, Y')) ?></div>
                                <?php endif; ?>
                            </td>
                            <td class="td-num strong <?= (float) $c['total_value'] > 0 ? '' : 'muted' ?>"><?= money($c['total_value']) ?></td>
                            <td class="nowrap muted"><?= e(format_date($c['created_at'])) ?></td>
                            <td>
                                <div class="row-actions">
                                    <button class="btn btn-icon btn-secondary" title="View details" onclick="viewCustomer(<?= (int) $c['id'] ?>)"><?= icon('eye', 15) ?></button>
                                    <button class="btn btn-icon btn-secondary" title="Edit" onclick='openCustomerForm(<?= json_encode($c, JSON_HEX_APOS | JSON_HEX_QUOT) ?>)'><?= icon('edit', 15) ?></button>
                                    <button class="btn btn-icon btn-danger" title="Delete" onclick="deleteCustomer(<?= (int) $c['id'] ?>, <?= htmlspecialchars(json_encode($c['name']), ENT_QUOTES) ?>)"><?= icon('trash', 15) ?></button>
                                </div>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php else: ?>
            <div class="empty-state">
                <div class="es-icon"><?= icon('users', 34) ?></div>
                <h3><?= $q !== '' ? 'No customers found' : 'No customers yet' ?></h3>
                <p><?= $q !== '' ? 'No customers match your search. Try a different keyword.' : 'Add your first customer to start creating quotations for them.' ?></p>
                <button class="btn btn-primary" onclick="openCustomerForm()"><?= icon('plus', 16) ?> Add Customer</button>
            </div>
        <?php endif; ?>
    </div>

    <?php if ($pg['pages'] > 1): ?>
        <div class="pagination" style="border-top:1px solid var(--border)">
            <span class="pg-info">Page <?= $pg['page'] ?> of <?= $pg['pages'] ?></span>
            <a class="<?= $pg['page'] <= 1 ? 'disabled' : '' ?>" href="?<?= e(query_with(['page' => $pg['page'] - 1])) ?>"><?= icon('chevron-left', 15) ?></a>
            <?php for ($i = 1; $i <= $pg['pages']; $i++): ?>
                <?php if ($i === $pg['page']): ?><span class="pg current"><?= $i ?></span>
                <?php else: ?><a href="?<?= e(query_with(['page' => $i])) ?>"><?= $i ?></a><?php endif; ?>
            <?php endfor; ?>
            <a class="<?= $pg['page'] >= $pg['pages'] ? 'disabled' : '' ?>" href="?<?= e(query_with(['page' => $pg['page'] + 1])) ?>"><?= icon('chevron-right', 15) ?></a>
        </div>
    <?php endif; ?>
</div>

<!-- Customer form modal -->
<div class="modal-backdrop" id="customerModal">
    <div class="modal">
        <div class="modal-header">
            <h3 id="customerModalTitle">Add Customer</h3>
            <button class="close" data-close-modal>&times;</button>
        </div>
        <form onsubmit="return saveCustomer(event)">
            <input type="hidden" name="id" id="cust_id" value="0">
            <div class="modal-body">
                <div class="form-row">
                    <label class="form-label">Customer / Company Name <span class="req">*</span></label>
                    <input class="input" type="text" name="name" id="cust_name" required placeholder="e.g. Juan Dela Cruz or ABC Company">
                </div>
                <div class="form-grid">
                    <div class="form-row" style="margin-bottom:0">
                        <label class="form-label">Contact Number</label>
                        <input class="input" type="text" name="contact_number" id="cust_contact" placeholder="09XX XXX XXXX">
                    </div>
                    <div class="form-row" style="margin-bottom:0">
                        <label class="form-label">Email Address</label>
                        <input class="input" type="email" name="email" id="cust_email" placeholder="name@email.com">
                    </div>
                    <div class="form-row span-full" style="margin-bottom:0">
                        <label class="form-label">Address</label>
                        <input class="input" type="text" name="address" id="cust_address" placeholder="Street, Barangay, City">
                    </div>
                </div>
                <div class="form-row mt-2" style="margin-bottom:0">
                    <label class="form-label">Notes</label>
                    <textarea class="textarea" name="notes" id="cust_notes" rows="2" placeholder="Optional internal notes"></textarea>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-close-modal>Cancel</button>
                <button type="submit" class="btn btn-primary" id="custSubmitBtn"><?= icon('save', 16) ?> Save Customer</button>
            </div>
        </form>
    </div>
</div>

<!-- Customer detail modal -->
<div class="modal-backdrop" id="customerViewModal">
    <div class="modal modal-lg">
        <div class="modal-header">
            <h3>Customer Details</h3>
            <button class="close" data-close-modal>&times;</button>
        </div>
        <div class="modal-body" id="customerViewBody">
            <div class="muted">Loading…</div>
        </div>
        <div class="modal-footer">
            <a class="btn btn-secondary" id="custViewQuotations" href="#"><?= icon('file-text', 16) ?> All Quotations</a>
            <button type="button" class="btn btn-primary" data-close-modal>Close</button>
        </div>
    </div>
</div>

<?php
$inline_script = <<<'JS'
window.openCustomerForm = function (data) {
    const form = document.querySelector('#customerModal form');
    form.reset();
    if (data) {
        document.getElementById('customerModalTitle').textContent = 'Edit Customer';
        document.getElementById('cust_id').value = data.id;
        document.getElementById('cust_name').value = data.name;
        document.getElementById('cust_contact').value = data.contact_number || '';
        document.getElementById('cust_email').value = data.email || '';
        document.getElementById('cust_address').value = data.address || '';
        document.getElementById('cust_notes').value = data.notes || '';
    } else {
        document.getElementById('customerModalTitle').textContent = 'Add Customer';
        document.getElementById('cust_id').value = 0;
    }
    GLRS.openModal('customerModal');
};

window.saveCustomer = async function (e) {
    e.preventDefault();
    const btn = document.getElementById('custSubmitBtn');
    btn.disabled = true;
    const res = await GLRS.request(GLRS.baseUrl + '/api/customers.php?action=save', {
        method: 'POST', data: new FormData(e.target),
    });
    btn.disabled = false;
    if (res.data.success) {
        GLRS.toast(res.data.message, 'success');
        GLRS.closeModal('customerModal');
        setTimeout(() => location.reload(), 700);
    } else {
        GLRS.toast(res.data.message || 'Unable to save customer.', 'error');
    }
    return false;
};

window.deleteCustomer = async function (id, name) {
    const fd = new FormData(); fd.append('id', id);
    let res = await GLRS.request(GLRS.baseUrl + '/api/customers.php?action=delete', { method: 'POST', data: fd });
    if (!res.data.success && res.data.require_confirm) {
        const ok = await GLRS.confirm({ title: 'Delete customer?', message: res.data.message, confirmText: 'Delete anyway' });
        if (!ok) return;
        fd.append('force', '1');
        res = await GLRS.request(GLRS.baseUrl + '/api/customers.php?action=delete', { method: 'POST', data: fd });
    }
    if (res.data.success) { GLRS.toast(res.data.message, 'success'); setTimeout(() => location.reload(), 650); }
    else GLRS.toast(res.data.message || 'Unable to delete.', 'error');
};

window.viewCustomer = async function (id) {
    const body = document.getElementById('customerViewBody');
    body.innerHTML = '<div class="muted">Loading…</div>';
    document.getElementById('custViewQuotations').href = GLRS.baseUrl + '/quotations.php?customer=' + id;
    GLRS.openModal('customerViewModal');
    const res = await GLRS.request(GLRS.baseUrl + '/api/customers.php?action=get&id=' + id);
    if (!res.data.success) { body.innerHTML = '<div class="muted">Unable to load customer.</div>'; return; }
    const c = res.data.data;
    const statusMap = { draft:'Draft', pending:'Pending', sent:'Sent', approved:'Approved', rejected:'Rejected', completed:'Completed', cancelled:'Cancelled' };
    body.innerHTML =
        '<div class="q-detail-meta mb-3">' +
            '<div class="meta-item"><div class="mi-label">Name</div><div class="mi-value">' + GLRS.escapeHtml(c.name) + '</div></div>' +
            '<div class="meta-item"><div class="mi-label">Contact</div><div class="mi-value">' + GLRS.escapeHtml(c.contact_number || '—') + '</div></div>' +
            '<div class="meta-item"><div class="mi-label">Email</div><div class="mi-value">' + GLRS.escapeHtml(c.email || '—') + '</div></div>' +
            '<div class="meta-item"><div class="mi-label">Registered</div><div class="mi-value">' + GLRS.escapeHtml(c.created_at || '') + '</div></div>' +
        '</div>' +
        '<div class="form-row"><div class="mi-label" style="font-size:11px;color:var(--ink-500);text-transform:uppercase;font-weight:700">Address</div>' +
            '<div style="font-size:14px">' + GLRS.escapeHtml(c.address || '—') + '</div></div>' +
        (c.notes ? '<div class="form-row"><div class="mi-label" style="font-size:11px;color:var(--ink-500);text-transform:uppercase;font-weight:700">Notes</div><div>' + GLRS.escapeHtml(c.notes) + '</div></div>' : '') +
        '<div class="grid grid-2 mt-2">' +
            '<div class="stat-card"><div class="stat-label">Total Quotations</div><div class="stat-value" style="font-size:22px">' + c.quotation_count + '</div></div>' +
            '<div class="stat-card c-value"><div class="stat-label">Total Transaction Value</div><div class="stat-value" style="font-size:22px">' + GLRS.money(c.total_value) + '</div></div>' +
        '</div>';
};
JS;
include __DIR__ . '/includes/footer.php';
