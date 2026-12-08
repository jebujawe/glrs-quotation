<?php
/**
 * Analytics dashboard.
 */

require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/icons.php';

require_login();

$page_title = 'Dashboard';
$page_subtitle = 'Overview of your quotations and business performance';
$active_nav = 'dashboard';

/* ------------------------------------------------------------------ *
 * Summary metrics
 * ------------------------------------------------------------------ */
$totalQuotations = (int) db_value('SELECT COUNT(*) FROM quotations');
$byStatus = [];
foreach (db_all('SELECT status, COUNT(*) AS c FROM quotations GROUP BY status') as $row) {
    $byStatus[$row['status']] = (int) $row['c'];
}
$statusCount = fn(string $s): int => $byStatus[$s] ?? 0;

$totalValue = (float) db_value('SELECT COALESCE(SUM(grand_total),0) FROM quotations WHERE status <> ?', ['cancelled']);
$approvedValue = (float) db_value('SELECT COALESCE(SUM(grand_total),0) FROM quotations WHERE status IN (?, ?)', ['approved', 'completed']);
$monthValue = (float) db_value(
    'SELECT COALESCE(SUM(grand_total),0) FROM quotations WHERE YEAR(quotation_date)=YEAR(CURDATE()) AND MONTH(quotation_date)=MONTH(CURDATE()) AND status <> ?',
    ['cancelled']
);
$thisMonthCount = (int) db_value(
    'SELECT COUNT(*) FROM quotations WHERE YEAR(quotation_date)=YEAR(CURDATE()) AND MONTH(quotation_date)=MONTH(CURDATE())'
);
$lastMonthCount = (int) db_value(
    'SELECT COUNT(*) FROM quotations WHERE quotation_date >= DATE_FORMAT(CURDATE() - INTERVAL 1 MONTH, "%Y-%m-01") AND quotation_date < DATE_FORMAT(CURDATE(), "%Y-%m-01")'
);
$trendPct = $lastMonthCount > 0 ? round((($thisMonthCount - $lastMonthCount) / $lastMonthCount) * 100) : ($thisMonthCount > 0 ? 100 : 0);
$customersCount = (int) db_value('SELECT COUNT(*) FROM customers');
$servicesCount = (int) db_value('SELECT COUNT(*) FROM services WHERE is_active = 1');
$pendingCount = $statusCount('pending') + $statusCount('sent');
$avgQuotation = $totalQuotations > 0 ? $totalValue / max(1, (int) db_value('SELECT COUNT(*) FROM quotations WHERE status <> ?', ['cancelled'])) : 0;

/* ------------------------------------------------------------------ *
 * Monthly statistics (last 12 months)
 * ------------------------------------------------------------------ */
$monthlyRows = db_all(
    "SELECT DATE_FORMAT(quotation_date, '%Y-%m') AS ym,
            COUNT(*) AS cnt,
            COALESCE(SUM(grand_total),0) AS total
     FROM quotations
     WHERE quotation_date >= DATE_FORMAT(CURDATE() - INTERVAL 11 MONTH, '%Y-%m-01')
     GROUP BY ym ORDER BY ym"
);
$monthlyMap = [];
foreach ($monthlyRows as $r) {
    $monthlyMap[$r['ym']] = $r;
}
$monthLabels = [];
$monthCounts = [];
$monthTotals = [];
for ($i = 11; $i >= 0; $i--) {
    $key = date('Y-m', strtotime("-$i month"));
    $monthLabels[] = date('M y', strtotime($key . '-01'));
    $monthCounts[] = isset($monthlyMap[$key]) ? (int) $monthlyMap[$key]['cnt'] : 0;
    $monthTotals[] = isset($monthlyMap[$key]) ? round((float) $monthlyMap[$key]['total'], 2) : 0;
}

/* ------------------------------------------------------------------ *
 * Status distribution
 * ------------------------------------------------------------------ */
$statusLabels = [];
$statusValues = [];
$statusColors = [
    'draft' => '#94a3b8', 'pending' => '#d97706', 'sent' => '#6d28d9',
    'approved' => '#15803d', 'rejected' => '#b91c1c', 'completed' => '#1d4ed8', 'cancelled' => '#cbd5e1',
];
$statusColorList = [];
foreach (quotation_statuses() as $key => $info) {
    $statusLabels[] = $info['label'];
    $statusValues[] = $statusCount($key);
    $statusColorList[] = $statusColors[$key] ?? '#94a3b8';
}

/* ------------------------------------------------------------------ *
 * Most requested services (by item count)
 * ------------------------------------------------------------------ */
$topServices = db_all(
    "SELECT qi.name,
            COUNT(*) AS times_requested,
            COALESCE(SUM(qi.quantity),0) AS total_qty,
            COALESCE(SUM(qi.subtotal),0) AS total_value
     FROM quotation_items qi
     JOIN quotations q ON q.id = qi.quotation_id
     WHERE q.status <> 'cancelled'
     GROUP BY qi.name
     ORDER BY total_value DESC
     LIMIT 6"
);
$topServiceMax = 0;
foreach ($topServices as $s) { $topServiceMax = max($topServiceMax, (float) $s['total_value']); }

/* ------------------------------------------------------------------ *
 * Recent activity (status history + newest quotations)
 * ------------------------------------------------------------------ */
$recentActivity = db_all(
    'SELECT qh.status, qh.created_at, qh.notes, q.quotation_no, q.customer_name, q.grand_total, u.full_name AS actor
     FROM quotation_status_history qh
     JOIN quotations q ON q.id = qh.quotation_id
     LEFT JOIN users u ON u.id = qh.changed_by
     ORDER BY qh.created_at DESC, qh.id DESC
     LIMIT 8'
);
if (!$recentActivity) {
    $recentActivity = db_all(
        'SELECT q.status, q.created_at, NULL AS notes, q.quotation_no, q.customer_name, q.grand_total, u.full_name AS actor
         FROM quotations q LEFT JOIN users u ON u.id = q.created_by
         ORDER BY q.created_at DESC LIMIT 8'
    );
}

$recentQuotations = db_all(
    'SELECT id, quotation_no, customer_name, quotation_date, valid_until, grand_total, status
     FROM quotations ORDER BY created_at DESC LIMIT 5'
);

$pendingList = db_all(
    'SELECT id, quotation_no, customer_name, valid_until, grand_total, status
     FROM quotations WHERE status IN (?, ?) ORDER BY quotation_date DESC LIMIT 5',
    ['pending', 'sent']
);

$chartData = [
    'months' => ['labels' => $monthLabels, 'counts' => $monthCounts, 'totals' => $monthTotals],
    'status' => ['labels' => $statusLabels, 'values' => $statusValues, 'colors' => $statusColorList],
];

include __DIR__ . '/includes/header.php';
?>

<div class="grid grid-stats mb-3">
    <div class="stat-card">
        <div class="stat-head">
            <span class="stat-label">Total Quotations</span>
            <span class="stat-icon"><?= icon('file-text', 20) ?></span>
        </div>
        <div class="stat-value"><?= number_format($totalQuotations) ?></div>
        <div class="stat-foot">
            <span class="trend <?= $trendPct >= 0 ? 'up' : 'down' ?>"><?= ($trendPct >= 0 ? '▲' : '▼') . ' ' . abs($trendPct) ?>%</span>
            <span><?= number_format($thisMonthCount) ?> this month</span>
        </div>
    </div>
    <div class="stat-card c-pending">
        <div class="stat-head">
            <span class="stat-label">Pending</span>
            <span class="stat-icon"><?= icon('clock', 20) ?></span>
        </div>
        <div class="stat-value"><?= number_format($pendingCount) ?></div>
        <div class="stat-foot"><span>Awaiting customer response</span></div>
    </div>
    <div class="stat-card c-approved">
        <div class="stat-head">
            <span class="stat-label">Approved</span>
            <span class="stat-icon"><?= icon('check-circle', 20) ?></span>
        </div>
        <div class="stat-value"><?= number_format($statusCount('approved')) ?></div>
        <div class="stat-foot"><span><?= money($approvedValue) ?> approved value</span></div>
    </div>
    <div class="stat-card c-rejected">
        <div class="stat-head">
            <span class="stat-label">Rejected</span>
            <span class="stat-icon"><?= icon('x-circle', 20) ?></span>
        </div>
        <div class="stat-value"><?= number_format($statusCount('rejected')) ?></div>
        <div class="stat-foot"><span>Declined quotations</span></div>
    </div>
    <div class="stat-card c-completed">
        <div class="stat-head">
            <span class="stat-label">Completed</span>
            <span class="stat-icon"><?= icon('check', 20) ?></span>
        </div>
        <div class="stat-value"><?= number_format($statusCount('completed')) ?></div>
        <div class="stat-foot"><span>Served transactions</span></div>
    </div>
    <div class="stat-card c-value">
        <div class="stat-head">
            <span class="stat-label">Quotation Value</span>
            <span class="stat-icon"><?= icon('trending-up', 20) ?></span>
        </div>
        <div class="stat-value"><?= money($totalValue) ?></div>
        <div class="stat-foot"><span>Avg. <?= money($avgQuotation) ?> per quotation</span></div>
    </div>
</div>

<div class="grid grid-main-aside mb-3">
    <div class="card">
        <div class="card-header">
            <div>
                <h3>Quotation Performance</h3>
                <p class="card-sub">Monthly quotation count and estimated value (last 12 months)</p>
            </div>
            <div class="spacer"></div>
            <div class="legend-inline">
                <span class="li"><span class="dot" style="background:#0d9488"></span> Quotations</span>
                <span class="li"><span class="dot" style="background:#f0b429"></span> Value (₱)</span>
            </div>
        </div>
        <div class="card-body">
            <div class="chart-box"><canvas id="performanceChart"></canvas></div>
        </div>
    </div>
    <div class="card">
        <div class="card-header"><h3>Status Distribution</h3></div>
        <div class="card-body">
            <div class="chart-box sm"><canvas id="statusChart"></canvas></div>
            <div class="legend-inline mt-2" style="justify-content:center;margin-top:14px">
                <?php foreach (quotation_statuses() as $key => $info):
                    if ($statusCount($key) === 0) continue; ?>
                    <span class="li"><span class="dot" style="background:<?= e($statusColors[$key]) ?>"></span>
                        <?= e($info['label']) ?> (<?= $statusCount($key) ?>)</span>
                <?php endforeach; ?>
            </div>
        </div>
    </div>
</div>

<div class="grid grid-main-aside">
    <div class="card">
        <div class="card-header">
            <div>
                <h3>Recent Quotations</h3>
                <p class="card-sub">Latest records added to the system</p>
            </div>
            <div class="spacer"></div>
            <a class="btn btn-secondary btn-sm" href="<?= e(BASE_URL) ?>/quotations.php">View all <?= icon('chevron-right', 14) ?></a>
        </div>
        <div class="card-body flush">
            <?php if ($recentQuotations): ?>
                <div class="table-wrap">
                    <table class="data">
                        <thead>
                            <tr><th>Quotation #</th><th>Customer</th><th>Date</th><th>Status</th><th class="text-right">Amount</th></tr>
                        </thead>
                        <tbody>
                        <?php foreach ($recentQuotations as $q): ?>
                            <tr>
                                <td><a class="strong mono" href="<?= e(BASE_URL) ?>/quotation-view.php?id=<?= (int) $q['id'] ?>"><?= e($q['quotation_no']) ?></a></td>
                                <td><?= e($q['customer_name']) ?></td>
                                <td class="nowrap"><?= e(format_date($q['quotation_date'])) ?></td>
                                <td><?= status_badge($q['status']) ?></td>
                                <td class="td-num strong"><?= money($q['grand_total']) ?></td>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php else: ?>
                <div class="empty-state">
                    <div class="es-icon"><?= icon('file-text', 34) ?></div>
                    <h3>No quotations yet</h3>
                    <p>Create your first quotation to start tracking your printing and embroidery orders.</p>
                    <a class="btn btn-primary" href="<?= e(BASE_URL) ?>/quotation-form.php"><?= icon('plus', 16) ?> New Quotation</a>
                </div>
            <?php endif; ?>
        </div>
    </div>

    <div class="card dashboard-activity-card">
        <div class="card-header"><h3>Recent Activity</h3></div>
        <div class="card-body">
            <?php if ($recentActivity): ?>
                <div class="activity-list">
                    <?php
                    $actIcons = ['draft' => 'edit', 'pending' => 'clock', 'sent' => 'send', 'approved' => 'check-circle', 'rejected' => 'x-circle', 'completed' => 'check', 'cancelled' => 'x-square'];
                    foreach ($recentActivity as $a): ?>
                        <div class="activity-item">
                            <span class="a-ic"><?= icon($actIcons[$a['status']] ?? 'activity', 17) ?></span>
                            <div class="a-body">
                                <div class="a-title">
                                    <a href="<?= e(BASE_URL) ?>/quotation-view.php?no=<?= urlencode($a['quotation_no']) ?>"><?= e($a['quotation_no']) ?></a>
                                    &mdash; <?= e(quotation_statuses()[$a['status']]['label'] ?? ucfirst($a['status'])) ?>
                                </div>
                                <div class="a-meta">
                                    <?= e($a['customer_name']) ?> &middot; <?= money($a['grand_total']) ?>
                                    <?= $a['actor'] ? ' &middot; by ' . e($a['actor']) : '' ?>
                                    &middot; <?= e(time_ago($a['created_at'])) ?>
                                </div>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php else: ?>
                <p class="muted mb-0">No activity recorded yet.</p>
            <?php endif; ?>
        </div>
    </div>
</div>

<div class="grid grid-2 mt-3">
    <div class="card">
        <div class="card-header">
            <div><h3>Most Requested Services</h3><p class="card-sub">Ranked by total quoted value</p></div>
        </div>
        <div class="card-body">
            <?php if ($topServices): ?>
                <div class="progress-list">
                    <?php foreach ($topServices as $s):
                        $pct = $topServiceMax > 0 ? max(4, round(((float) $s['total_value'] / $topServiceMax) * 100)) : 0; ?>
                        <div class="pl-item">
                            <div class="pl-head">
                                <span><?= e($s['name']) ?> <span class="muted">(<?= number_format((float) $s['times_requested']) ?>x)</span></span>
                                <span class="v"><?= money($s['total_value']) ?></span>
                            </div>
                            <div class="progress-track"><div class="progress-bar" style="width:<?= $pct ?>%"></div></div>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php else: ?>
                <p class="muted mb-0">No service data available yet.</p>
            <?php endif; ?>
        </div>
    </div>

    <div class="card">
        <div class="card-header">
            <div><h3>Needs Attention</h3><p class="card-sub">Pending &amp; sent quotations</p></div>
            <div class="spacer"></div>
            <a class="btn btn-secondary btn-sm" href="<?= e(BASE_URL) ?>/quotations.php?status=pending">Open</a>
        </div>
        <div class="card-body flush">
            <?php if ($pendingList): ?>
                <div class="table-wrap">
                    <table class="data">
                        <thead><tr><th>Quotation #</th><th>Customer</th><th>Valid Until</th><th class="text-right">Amount</th></tr></thead>
                        <tbody>
                        <?php foreach ($pendingList as $p): ?>
                            <tr>
                                <td><a class="strong mono" href="<?= e(BASE_URL) ?>/quotation-view.php?id=<?= (int) $p['id'] ?>"><?= e($p['quotation_no']) ?></a></td>
                                <td><?= e($p['customer_name']) ?></td>
                                <td class="nowrap <?= (!empty($p['valid_until']) && strtotime($p['valid_until']) < time()) ? 'text-right' : '' ?>">
                                    <span style="color:<?= (!empty($p['valid_until']) && strtotime($p['valid_until']) < time()) ? 'var(--danger)' : 'inherit' ?>">
                                        <?= e(format_date($p['valid_until'])) ?>
                                    </span>
                                </td>
                                <td class="td-num strong"><?= money($p['grand_total']) ?></td>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php else: ?>
                <div class="empty-state" style="padding:38px 20px">
                    <div class="es-icon"><?= icon('check-circle', 30) ?></div>
                    <h3 style="font-size:15px">All caught up</h3>
                    <p style="font-size:13px">No pending quotations at the moment.</p>
                </div>
            <?php endif; ?>
        </div>
    </div>
</div>

<script>
window.GLRS_DASHBOARD = <?= json_encode($chartData, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?>;
</script>
<?php
$page_scripts = ['dashboard.js'];
include __DIR__ . '/includes/footer.php';
