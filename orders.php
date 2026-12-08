<?php
/**
 * Orders Management - list of active quotations (pending, sent) that can be marked as completed.
 *
 * @package Quotations
 */

require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/icons.php';
require_login();

$user = current_user();
$page_title = 'Orders Management';
$page_subtitle = 'View and manage active customer orders';
$active_nav = 'orders';

$q        = trim((string) ($_GET['q'] ?? ''));
$status   = trim((string) ($_GET['status'] ?? ''));
$customer = (int) ($_GET['customer'] ?? 0);
$from     = trim((string) ($_GET['from'] ?? ''));
$to       = trim((string) ($_GET['to'] ?? ''));
$sort     = $_GET['sort'] ?? 'date';
$dir      = strtolower($_GET['dir'] ?? 'desc') === 'asc' ? 'ASC' : 'DESC';

$sortable = ['date' => 'q.quotation_date', 'no' => 'q.quotation_no', 'customer' => 'q.customer_name', 'amount' => 'q.grand_total', 'status' => 'q.status', 'completed' => 'q.status'];
$sortCol = $sortable[$sort] ?? 'q.quotation_date';
$dirOrder = strtolower($_GET['dir'] ?? 'desc') === 'asc' ? 'ASC' : 'DESC';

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
$pg = paginate($total, 10);

$quotations = db_all(
    "SELECT q.*, (SELECT COUNT(*) FROM quotation_items qi WHERE qi.quotation_id = q.id) AS item_count
     FROM quotations q
     $whereSql
     ORDER BY $sortCol $dirOrder, q.id DESC
     LIMIT {$pg['per_page']} OFFSET {$pg['offset']}",
    $params
);

$statusCounts = [];
foreach (db_all("SELECT status, COUNT(*) c FROM quotations GROUP BY status") as $r) {
    $statusCounts[$r['status']] = (int) $r['c'];
}

$customers = db_all('SELECT id, name FROM customers ORDER BY name');
$hasFilter = $q !== '' || $status !== '' || $customer > 0 || $from !== '' || $to !== '';

include __DIR__ . '/includes/header.php';
?>
<div class="page-header">
    <div class="page-title">
        <h1>Orders Management</h1>
        <p><?= number_format($total) ?> active order<?= $total === 1 ? '' : 's' ?> available &middot; total value <?= money($total > 0 ? db_value("SELECT COALESCE(SUM(q.grand_total),0) FROM quotations q $whereSql", $params) : 0) ?></p>
    </div>
    <div class="page-actions">
        <a class="btn btn-secondary" href="<?= e(BASE_URL) ?>/reports.php"><?= icon('bar-chart', 16) ?> Reports</a>
        <a class="btn btn-primary" href="<?= e(BASE_URL) ?>/quotation-form.php"><?= icon('plus', 16) ?> New Quotation</a>
    </div>
</div>

<div class="card">
    <form class="toolbar" method="get" action="<?= e(BASE_URL) ?>/orders.php">
        <div class="search-input" style="min-width:230px">
            <?= icon('search', 16) ?>
            <input class="input" type="text" name="q" placeholder="Search quotation # or customer…" value="<?= e($q) ?>">
        </div>
        <select class="select" name="status" style="width:auto;min-width:150px" onchange="this.form.submit()">
            <option value="">All statuses</option>
            <?php foreach (quotation_statuses() as $key => $info): ?>
                <option value="<?= e($key) ?>" <?= $status === $key ? 'selected' : '' ?>>
                    <?= e($info['label']) ?> <?= $statusCounts[$key] ? ' (' . $statusCounts[$key] . ')' : '' ?>
                </option>
            <?php endforeach; ?>
        </select>
        <select class="select" name="customer" style="width:auto;min-width:170px" onchange="this.form.submit()">
            <option value="">All customers</option>
            <?php foreach ($customers as $c): ?>
                <option value="<?= (int) $c['id'] ?>" <?= $customer === (int) $c['id'] ? 'selected' : '' ?>>
                    <?= e($c['name']) ?>
                </option>
            <?php endforeach; ?>
        </select>
        <div class="field-inline">
            <input class="input" type="date" name="from" value="<?= e($from) ?>" style="width:auto" title="From date">
            <span class="muted">to</span>
            <input class="input" type="date" name="to" value="<?= e($to) ?>" style="width:auto" title="To date">
        </div>
        <button class="btn btn-secondary btn-sm" type="submit"><?= icon('filter', 14) ?> Apply</button>
        <?php if ($hasFilter): ?>
            <a class="btn btn-ghost btn-sm" href="<?= e(BASE_URL) ?>/orders.php"><?= icon('x', 14) ?> Reset</a>
        <?php endif; ?>
        <span class="spacer"></span>
        <span class="muted" style="font-size:12.5px">Showing <?= count($quotations) ?> of <?= number_format($total) ?></span>
    </form>
</div>

<div class="grid grid-stats mb-3">
    <div class="stat-card">
        <div class="stat-head"><span class="stat-label">Orders</span><span class="stat-icon"><?= icon('file-text', 20) ?></span></div>
        <div class="stat-value"><?= number_format((int) $total) ?></div>
        <div class="stat-foot"><span>in selected period</span></div>
    </div>
    <div class="stat-card c-approved">
        <div class="stat-head"><span class="stat-label">Pending</span><span class="stat-icon"><?= icon('clock', 20) ?></span></div>
        <div class="stat-value"><?= number_format($statusCounts['pending'] ?? 0) ?></div>
        <div class="stat-foot"><span>awaiting confirmation</span></div>
    </div>
    <div class="stat-card c-sent">
        <div class="stat-head"><span class="stat-label">Active</span><span class="stat-icon"><?= icon('credit-card', 20) ?></span></div>
        <div class="stat-value"><?= number_format($statusCounts['sent'] ?? 0) ?></div>
        <div class="stat-foot"><span>being processed</span></div>
    </div>
    <div class="stat-card c-completed">
        <div class="stat-head"><span class="stat-label">Completed</span><span class="stat-icon"><?= icon('check-circle', 20) ?></span></div>
        <div class="stat-value"><?= number_format($statusCounts['completed'] ?? 0) ?></div>
        <div class="stat-foot"><span>ready for delivery</span></div>
    </div>
</div>

<div class="grid grid-2">
    <div class="card">
        <div class="card-header"><h3>Active Orders</h3></div>
        <div class="card-body flush">
            <?php if ($quotations): ?>
                <div class="table-wrap">
                    <table class="data" id="ordersTable">
                        <thead>
                            <tr>
                                <th class="col-no">#</th>
                                <th class="col-no">Date</th>
                                <th class="col-customer">Customer</th>
                                <th class="col-status">Status</th>
                                <th class="col-amount">Total</th>
                                <th class="col-actions">Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($quotations as $i => $q): ?>
                                <tr class="item-row" data-id="<?= (int) $q['id'] ?>">
                                    <td class="col-no row-no"><?= $i + 1 ?></td>
                                    <td class="col-date nowrap"><?= format_date($q['quotation_date']) ?></td>
                                    <td class="col-customer">
                                        <?php if ($q['customer_id'] > 0): ?>
                                            <a class="strong" href="<?= e(BASE_URL) ?>/quotation-view.php?id=<?= (int) $q['id'] ?>"><?= e($q['customer_name']) ?></a>
                                        <?php else: ?>
                                            <span class="text-muted"> walk-in </span>
                                        <?php endif; ?>
                                    </td>
                                    <td class="col-status">
                                        <?= status_badge($q['status']) ?>
                                        <?php if ($q['status'] === 'draft' || $q['status'] === 'sent'): ?>
                                            <button class="btn btn-sm btn-warning" onclick="markCompleted(<?= (int) $q['id'] ?>)">
                                                Mark Completed
                                            </button>
                                        <?php endif; ?>
                                    </td>
                                    <td class="col-amount text-right">
                                        <strong><?= money($q['grand_total']) ?></strong>
                                    </td>
                                    <td class="col-actions">
                                        <a class="btn btn-icon btn-secondary" href="<?= e(BASE_URL) ?>/quotation-view.php?id=<?= (int) $q['id'] ?>">
                                            <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M21 21L16 16M21 12H8M8 8H16M8 16H16"></path></svg>
                                        </a>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php else: ?>
                <div class="empty-state">
                    <div class="es-icon"><?= icon('file-text', 34) ?></div>
                    <h3>No active orders found</h3>
                    <p>Filter by status or date to see active orders.</p>
                </div>
            <?php endif; ?>
        </div>
    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function() {
    // Mark order as completed
    window.markCompleted = async function(id) {
        if (!confirm('Are you sure you want to mark this order as completed? This action cannot be undone.')) return;
        const fd = new FormData(); fd.append('id', id); fd.append('status', 'completed');
        const res = await GLRS.request(GLRS.baseUrl + '/api/quotations.php?action=status', { method: 'POST', data: fd });
        if (res.data.success) {
            location.reload();
        } else {
            alert('Unable to update status: ' + (res.data.message || 'Unknown error'));
        }
    };
});
</script>

<?php include __DIR__ . '/includes/footer.php'; ?>