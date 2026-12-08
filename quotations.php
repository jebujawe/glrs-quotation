<?php
/**
 * Quotation list with search, filters, sorting and pagination.
 */

require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/icons.php';

require_login();

$page_title = 'Quotations';
$page_subtitle = 'Create, track and manage all customer quotations';
$active_nav = 'quotations';

$q        = trim((string) ($_GET['q'] ?? ''));
$status   = trim((string) ($_GET['status'] ?? ''));
$customer = (int) ($_GET['customer'] ?? 0);
$from     = trim((string) ($_GET['from'] ?? ''));
$to       = trim((string) ($_GET['to'] ?? ''));
$sort     = $_GET['sort'] ?? 'date';
$dir      = strtolower($_GET['dir'] ?? 'desc') === 'asc' ? 'ASC' : 'DESC';

$sortable = ['date' => 'q.quotation_date', 'no' => 'q.quotation_no', 'customer' => 'q.customer_name', 'amount' => 'q.grand_total', 'status' => 'q.status'];
$sortCol = $sortable[$sort] ?? 'q.quotation_date';

$where = [];
$params = [];
if ($q !== '') {
    $where[] = '(q.quotation_no LIKE ? OR q.customer_name LIKE ?)';
    $params[] = '%' . $q . '%';
    $params[] = '%' . $q . '%';
}
if ($status !== '' && array_key_exists($status, quotation_statuses())) {
    $where[] = 'q.status = ?';
    $params[] = $status;
}
if ($customer > 0) {
    $where[] = 'q.customer_id = ?';
    $params[] = $customer;
}
if ($from !== '') {
    $where[] = 'q.quotation_date >= ?';
    $params[] = $from;
}
if ($to !== '') {
    $where[] = 'q.quotation_date <= ?';
    $params[] = $to;
}
$whereSql = $where ? 'WHERE ' . implode(' AND ', $where) : '';

$total = (int) db_value("SELECT COUNT(*) FROM quotations q $whereSql", $params);
$sumValue = (float) db_value("SELECT COALESCE(SUM(q.grand_total),0) FROM quotations q $whereSql", $params);
$pg = paginate($total, 10);

$quotations = db_all(
    "SELECT q.*, (SELECT COUNT(*) FROM quotation_items qi WHERE qi.quotation_id = q.id) AS item_count
     FROM quotations q
     $whereSql
     ORDER BY $sortCol $dir, q.id DESC
     LIMIT {$pg['per_page']} OFFSET {$pg['offset']}",
    $params
);

$customers = db_all('SELECT id, name FROM customers ORDER BY name');
$customerName = '';
if ($customer > 0) {
    $customerName = (string) db_value('SELECT name FROM customers WHERE id = ?', [$customer]);
}
$statusCounts = [];
foreach (db_all('SELECT status, COUNT(*) c FROM quotations GROUP BY status') as $r) {
    $statusCounts[$r['status']] = (int) $r['c'];
}

$hasFilter = $q !== '' || $status !== '' || $customer > 0 || $from !== '' || $to !== '';

include __DIR__ . '/includes/header.php';
?>

<div class="page-header">
    <div class="page-title">
        <h1>Quotations</h1>
        <p><?= number_format($total) ?> record<?= $total === 1 ? '' : 's' ?><?= $hasFilter ? ' (filtered)' : '' ?> &middot; Total <?= money($sumValue) ?></p>
    </div>
    <div class="page-actions">
        <a class="btn btn-secondary" href="<?= e(BASE_URL) ?>/reports.php"><?= icon('bar-chart', 16) ?> Reports</a>
        <a class="btn btn-primary" href="<?= e(BASE_URL) ?>/quotation-form.php"><?= icon('plus', 16) ?> New Quotation</a>
    </div>
</div>

<div class="card">
    <form class="toolbar" method="get" action="<?= e(BASE_URL) ?>/quotations.php">
        <div class="search-input" style="min-width:230px">
            <?= icon('search', 16) ?>
            <input class="input" type="text" name="q" placeholder="Search quotation # or customer…" value="<?= e($q) ?>">
        </div>
        <select class="select" name="status" style="width:auto;min-width:150px" onchange="this.form.submit()">
            <option value="">All statuses</option>
            <?php foreach (quotation_statuses() as $key => $info): ?>
                <option value="<?= e($key) ?>" <?= $status === $key ? 'selected' : '' ?>>
                    <?= e($info['label']) ?><?= isset($statusCounts[$key]) ? ' (' . $statusCounts[$key] . ')' : '' ?>
                </option>
            <?php endforeach; ?>
        </select>
        <select class="select" name="customer" style="width:auto;min-width:170px" onchange="this.form.submit()">
            <option value="">All customers</option>
            <?php foreach ($customers as $c): ?>
                <option value="<?= (int) $c['id'] ?>" <?= $customer === (int) $c['id'] ? 'selected' : '' ?>><?= e($c['name']) ?></option>
            <?php endforeach; ?>
        </select>
        <div class="field-inline">
            <input class="input" type="date" name="from" value="<?= e($from) ?>" style="width:auto" title="From date">
            <span class="muted">to</span>
            <input class="input" type="date" name="to" value="<?= e($to) ?>" style="width:auto" title="To date">
        </div>
        <button class="btn btn-secondary btn-sm" type="submit"><?= icon('filter', 14) ?> Apply</button>
        <?php if ($hasFilter): ?>
            <a class="btn btn-ghost btn-sm" href="<?= e(BASE_URL) ?>/quotations.php"><?= icon('x', 14) ?> Reset</a>
        <?php endif; ?>
        <span class="spacer"></span>
        <span class="muted nowrap" style="font-size:12.5px">Showing <?= count($quotations) ?> of <?= number_format($total) ?></span>
    </form>

    <?php if ($statusCounts && !$hasFilter): ?>
        <div class="toolbar" style="padding-top:12px;padding-bottom:12px;border-bottom:1px solid var(--border);gap:8px">
            <div class="segmented">
                <a class="<?= $status === '' ? 'active' : '' ?>" href="<?= e(BASE_URL) ?>/quotations.php">All</a>
                <?php foreach (['pending', 'approved', 'completed', 'rejected'] as $s): ?>
                    <a class="<?= $status === $s ? 'active' : '' ?>" href="<?= e(BASE_URL) ?>/quotations.php?status=<?= e($s) ?>">
                        <?= e(quotation_statuses()[$s]['label']) ?><?= isset($statusCounts[$s]) ? ' · ' . $statusCounts[$s] : '' ?>
                    </a>
                <?php endforeach; ?>
            </div>
        </div>
    <?php endif; ?>

    <div class="card-body flush">
        <?php if ($quotations): ?>
            <div class="table-wrap">
                <table class="data">
                    <thead>
                        <tr>
                            <th><a href="?<?= e(query_with(['sort' => 'no', 'dir' => ($sort === 'no' && $dir === 'ASC') ? 'desc' : 'asc', 'page' => 1])) ?>" style="color:inherit">Quotation #</a></th>
                            <th><a href="?<?= e(query_with(['sort' => 'customer', 'dir' => ($sort === 'customer' && $dir === 'ASC') ? 'desc' : 'asc', 'page' => 1])) ?>" style="color:inherit">Customer</a></th>
                            <th><a href="?<?= e(query_with(['sort' => 'date', 'dir' => ($sort === 'date' && $dir === 'DESC') ? 'asc' : 'desc', 'page' => 1])) ?>" style="color:inherit">Date</a></th>
                            <th>Valid Until</th>
                            <th class="text-center">Items</th>
                            <th class="text-right"><a href="?<?= e(query_with(['sort' => 'amount', 'dir' => ($sort === 'amount' && $dir === 'ASC') ? 'desc' : 'asc', 'page' => 1])) ?>" style="color:inherit">Amount</a></th>
                            <th>Status</th>
                            <th class="text-right">Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                    <?php foreach ($quotations as $qt):
                        $expired = !empty($qt['valid_until']) && strtotime($qt['valid_until']) < time()
                            && !in_array($qt['status'], ['approved', 'completed', 'cancelled'], true); ?>
                        <tr>
                            <td>
                                <a class="strong mono" href="<?= e(BASE_URL) ?>/quotation-view.php?id=<?= (int) $qt['id'] ?>"><?= e($qt['quotation_no']) ?></a>
                                <div class="cell-sub">by <?= e($qt['prepared_by'] ?: '—') ?></div>
                            </td>
                            <td>
                                <div class="strong"><?= e($qt['customer_name']) ?></div>
                                <div class="cell-sub"><?= e($qt['customer_contact'] ?: 'No contact') ?></div>
                            </td>
                            <td class="nowrap"><?= e(format_date($qt['quotation_date'])) ?></td>
                            <td class="nowrap">
                                <span style="color:<?= $expired ? 'var(--danger)' : 'inherit' ?>"><?= e(format_date($qt['valid_until'])) ?></span>
                                <?php if ($expired): ?><div class="cell-sub" style="color:var(--danger)">Expired</div><?php endif; ?>
                            </td>
                            <td class="text-center"><?= (int) $qt['item_count'] ?></td>
                            <td class="td-num strong"><?= money($qt['grand_total']) ?></td>
                            <td>
                                <select class="select" style="width:auto;min-width:120px;padding:5px 28px 5px 10px;font-size:12px"
                                        onchange="changeStatus(<?= (int) $qt['id'] ?>, this.value, this)">
                                    <?php foreach (quotation_statuses() as $key => $info): ?>
                                        <option value="<?= e($key) ?>" <?= $qt['status'] === $key ? 'selected' : '' ?>><?= e($info['label']) ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </td>
                            <td>
                                <div class="row-actions">
                                    <a class="btn btn-icon btn-secondary" title="View" href="<?= e(BASE_URL) ?>/quotation-view.php?id=<?= (int) $qt['id'] ?>"><?= icon('eye', 15) ?></a>
                                    <a class="btn btn-icon btn-secondary" title="Print / PDF" target="_blank" href="<?= e(BASE_URL) ?>/quotation-print.php?id=<?= (int) $qt['id'] ?>"><?= icon('printer', 15) ?></a>
                                    <a class="btn btn-icon btn-secondary" title="Edit" href="<?= e(BASE_URL) ?>/quotation-form.php?id=<?= (int) $qt['id'] ?>"><?= icon('edit', 15) ?></a>
                                    <button class="btn btn-icon btn-secondary" title="Duplicate" onclick="duplicateQuotation(<?= (int) $qt['id'] ?>)"><?= icon('copy', 15) ?></button>
                                    <button class="btn btn-icon btn-danger" title="Delete" onclick="deleteQuotation(<?= (int) $qt['id'] ?>, <?= htmlspecialchars(json_encode($qt['quotation_no']), ENT_QUOTES) ?>)"><?= icon('trash', 15) ?></button>
                                </div>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php else: ?>
            <div class="empty-state">
                <div class="es-icon"><?= icon('file-text', 34) ?></div>
                <h3><?= $hasFilter ? 'No quotations match your filters' : 'No quotations yet' ?></h3>
                <p><?= $hasFilter ? 'Try adjusting or resetting the filters above.' : 'Create your first quotation to get started. It takes less than a minute.' ?></p>
                <?php if ($hasFilter): ?>
                    <a class="btn btn-secondary" href="<?= e(BASE_URL) ?>/quotations.php"><?= icon('refresh', 16) ?> Reset Filters</a>
                <?php else: ?>
                    <a class="btn btn-primary" href="<?= e(BASE_URL) ?>/quotation-form.php"><?= icon('plus', 16) ?> New Quotation</a>
                <?php endif; ?>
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

<?php
$inline_script = <<<'JS'
window.changeStatus = async function (id, status, el) {
    const fd = new FormData(); fd.append('id', id); fd.append('status', status);
    const res = await GLRS.request(GLRS.baseUrl + '/api/quotations.php?action=status', { method: 'POST', data: fd });
    if (res.data.success) GLRS.toast(res.data.message, 'success');
    else { GLRS.toast(res.data.message || 'Unable to update status.', 'error'); }
};

window.deleteQuotation = async function (id, no) {
    const ok = await GLRS.confirm({ title: 'Delete quotation?', message: no + ' and all of its items will be permanently deleted.', confirmText: 'Delete' });
    if (!ok) return;
    const fd = new FormData(); fd.append('id', id);
    const res = await GLRS.request(GLRS.baseUrl + '/api/quotations.php?action=delete', { method: 'POST', data: fd });
    if (res.data.success) { GLRS.toast(res.data.message, 'success'); setTimeout(() => location.reload(), 650); }
    else GLRS.toast(res.data.message || 'Unable to delete.', 'error');
};

window.duplicateQuotation = async function (id) {
    const fd = new FormData(); fd.append('id', id);
    const res = await GLRS.request(GLRS.baseUrl + '/api/quotations.php?action=duplicate', { method: 'POST', data: fd });
    if (res.data.success) {
        GLRS.toast(res.data.message, 'success');
        setTimeout(() => window.location.href = GLRS.baseUrl + '/quotation-form.php?id=' + res.data.id, 900);
    } else GLRS.toast(res.data.message || 'Unable to duplicate.', 'error');
};
JS;
include __DIR__ . '/includes/footer.php';
