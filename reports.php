<?php
/**
 * Reports & analytics with date filters and CSV / Excel / PDF export.
 */

require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/icons.php';

require_login();

$user = current_user();

/* ------------------------------------------------------------------ *
 * Filters
 * ------------------------------------------------------------------ */
$preset = $_GET['preset'] ?? 'this_month';
$from = trim((string) ($_GET['from'] ?? ''));
$to   = trim((string) ($_GET['to'] ?? ''));
$statusFilter = trim((string) ($_GET['status'] ?? ''));

if ($from === '' || $to === '') {
    switch ($preset) {
        case 'today':
            $from = $to = date('Y-m-d');
            break;
        case 'this_week':
            $from = date('Y-m-d', strtotime('monday this week'));
            $to = date('Y-m-d', strtotime('sunday this week'));
            break;
        case 'this_year':
            $from = date('Y-01-01');
            $to = date('Y-12-31');
            break;
        case 'last_month':
            $from = date('Y-m-01', strtotime('first day of last month'));
            $to = date('Y-m-t', strtotime('last day of last month'));
            break;
        case 'this_month':
        default:
            $preset = 'this_month';
            $from = date('Y-m-01');
            $to = date('Y-m-t');
            break;
    }
}

// Guard against inverted ranges
if (strtotime($from) > strtotime($to)) {
    [$from, $to] = [$to, $from];
}

$where = ['q.quotation_date BETWEEN ? AND ?'];
$params = [$from, $to];
if ($statusFilter !== '' && array_key_exists($statusFilter, quotation_statuses())) {
    $where[] = 'q.status = ?';
    $params[] = $statusFilter;
}
$whereSql = 'WHERE ' . implode(' AND ', $where);

/* ------------------------------------------------------------------ *
 * Determine grouping
 * ------------------------------------------------------------------ */
$rangeDays = (int) floor((strtotime($to) - strtotime($from)) / 86400) + 1;
if ($rangeDays <= 31)      { $groupExpr = '%Y-%m-%d'; $groupLabel = 'Daily'; }
elseif ($rangeDays <= 180) { $groupExpr = '%x-W%v';  $groupLabel = 'Weekly'; }
elseif ($rangeDays <= 730) { $groupExpr = '%Y-%m';   $groupLabel = 'Monthly'; }
else                       { $groupExpr = '%Y';      $groupLabel = 'Yearly'; }

/* ------------------------------------------------------------------ *
 * Aggregates
 * ------------------------------------------------------------------ */
$totals = db_one(
    "SELECT COUNT(*) AS cnt,
            COALESCE(SUM(q.grand_total),0) AS value,
            COALESCE(SUM(q.subtotal),0) AS subtotal,
            COALESCE(SUM(q.discount_amount),0) AS discount,
            COALESCE(AVG(q.grand_total),0) AS avg_value
     FROM quotations q $whereSql",
    $params
);

$statusBreakdown = [];
foreach (db_all("SELECT q.status, COUNT(*) c, COALESCE(SUM(q.grand_total),0) v FROM quotations q $whereSql GROUP BY q.status", $params) as $r) {
    $statusBreakdown[$r['status']] = ['count' => (int) $r['c'], 'value' => (float) $r['v']];
}

$series = db_all(
    "SELECT DATE_FORMAT(q.quotation_date, '$groupExpr') AS bucket,
            MIN(q.quotation_date) AS start_date,
            COUNT(*) AS cnt,
            COALESCE(SUM(q.grand_total),0) AS value
     FROM quotations q $whereSql
     GROUP BY bucket ORDER BY bucket",
    $params
);

$topServices = db_all(
    "SELECT qi.name, COUNT(*) AS times_requested, COALESCE(SUM(qi.quantity),0) AS qty, COALESCE(SUM(qi.subtotal),0) AS value
     FROM quotation_items qi JOIN quotations q ON q.id = qi.quotation_id
     $whereSql GROUP BY qi.name ORDER BY value DESC LIMIT 10",
    $params
);

$topCustomers = db_all(
    "SELECT q.customer_name, COUNT(*) AS cnt, COALESCE(SUM(q.grand_total),0) AS value
     FROM quotations q $whereSql GROUP BY q.customer_name ORDER BY value DESC LIMIT 8",
    $params
);

$recentInRange = db_all(
    "SELECT q.id, q.quotation_no, q.customer_name, q.quotation_date, q.grand_total, q.status
     FROM quotations q $whereSql ORDER BY q.quotation_date DESC, q.id DESC LIMIT 25",
    $params
);

/* ------------------------------------------------------------------ *
 * Exports (CSV / Excel)
 * ------------------------------------------------------------------ */
$export = $_GET['export'] ?? '';
if ($export === 'csv' || $export === 'excel') {
    $filename = 'glrs-report-' . $from . '_to_' . $to;

    if ($export === 'csv') {
        header('Content-Type: text/csv; charset=utf-8');
        header('Content-Disposition: attachment; filename="' . $filename . '.csv"');
        $out = fopen('php://output', 'w');
        fwrite($out, "\xEF\xBB\xBF"); // UTF-8 BOM for Excel
        fputcsv($out, ['Quotation No', 'Date', 'Customer', 'Amount', 'Status']);
        foreach ($recentInRange as $r) {
            fputcsv($out, [$r['quotation_no'], $r['quotation_date'], $r['customer_name'], number_format((float) $r['grand_total'], 2, '.', ''), $r['status']]);
        }
        fclose($out);
        exit;
    }

    // Excel: dependency-free HTML table export (.xls)
    header('Content-Type: application/vnd.ms-excel; charset=utf-8');
    header('Content-Disposition: attachment; filename="' . $filename . '.xls"');
    echo "\xEF\xBB\xBF";
    echo '<html><head><meta charset="utf-8"></head><body>';
    echo '<h3>' . e(get_setting('business_name', APP_NAME)) . ' &mdash; Quotation Report</h3>';
    echo '<p>Period: ' . e($from) . ' to ' . e($to) . ' &middot; Grouped ' . e(strtolower($groupLabel)) . '</p>';
    echo '<table border="1" cellspacing="0" cellpadding="4"><thead><tr>'
        . '<th>Quotation No</th><th>Date</th><th>Customer</th><th>Amount</th><th>Status</th></tr></thead><tbody>';
    foreach ($recentInRange as $r) {
        echo '<tr><td>' . e($r['quotation_no']) . '</td><td>' . e($r['quotation_date']) . '</td><td>'
            . e($r['customer_name']) . '</td><td>' . e(number_format((float) $r['grand_total'], 2)) . '</td><td>'
            . e($r['status']) . '</td></tr>';
    }
    echo '</tbody></table>';
    echo '<p><strong>Total quotations:</strong> ' . (int) $totals['cnt'] . ' &nbsp; <strong>Total value:</strong> '
        . e(number_format((float) $totals['value'], 2)) . '</p>';
    echo '</body></html>';
    exit;
}

/* ------------------------------------------------------------------ *
 * Chart data
 * ------------------------------------------------------------------ */
$chartLabels = [];
$chartCounts = [];
$chartValues = [];
foreach ($series as $s) {
    $bucket = $s['bucket'];
    if ($groupLabel === 'Daily') {
        $label = date('M d', strtotime($bucket));
    } elseif ($groupLabel === 'Weekly') {
        $label = 'W' . substr($bucket, -2) . ' ' . substr($bucket, 0, 4);
    } elseif ($groupLabel === 'Monthly') {
        $label = date('M Y', strtotime($bucket . '-01'));
    } else {
        $label = $bucket;
    }
    $chartLabels[] = $label;
    $chartCounts[] = (int) $s['cnt'];
    $chartValues[] = round((float) $s['value'], 2);
}

$page_title = 'Reports & Analytics';
$page_subtitle = 'Daily, weekly, monthly and yearly quotation performance';
$active_nav = 'reports';

$presets = [
    'today' => 'Today', 'this_week' => 'This Week', 'this_month' => 'This Month',
    'last_month' => 'Last Month', 'this_year' => 'This Year',
];

include __DIR__ . '/includes/header.php';
?>

<div class="page-header no-print">
    <div class="page-title">
        <h1><?= e($page_title) ?></h1>
        <p><?= e(format_date($from, 'M d, Y')) ?> &mdash; <?= e(format_date($to, 'M d, Y')) ?> &middot; Grouped <?= e(strtolower($groupLabel)) ?></p>
    </div>
    <div class="page-actions">
        <a class="btn btn-secondary" href="?<?= e(query_with(['export' => 'csv'])) ?>"><?= icon('file-excel', 16) ?> Export CSV</a>
        <a class="btn btn-secondary" href="?<?= e(query_with(['export' => 'excel'])) ?>"><?= icon('file-excel', 16) ?> Export Excel</a>
        <button class="btn btn-primary" onclick="window.print()"><?= icon('file-pdf', 16) ?> Export PDF</button>
    </div>
</div>

<div class="card mb-3 no-print">
    <form class="toolbar" method="get" action="<?= e(BASE_URL) ?>/reports.php">
        <div class="segmented">
            <?php foreach ($presets as $key => $label): ?>
                <a class="<?= (!isset($_GET['from']) && $preset === $key) ? 'active' : '' ?>"
                   href="<?= e(BASE_URL) ?>/reports.php?preset=<?= e($key) ?>"><?= e($label) ?></a>
            <?php endforeach; ?>
        </div>
        <span class="spacer"></span>
        <div class="field-inline">
            <label class="form-label" style="margin:0">From</label>
            <input class="input" type="date" name="from" value="<?= e($from) ?>" style="width:auto">
            <label class="form-label" style="margin:0">To</label>
            <input class="input" type="date" name="to" value="<?= e($to) ?>" style="width:auto">
        </div>
        <select class="select" name="status" style="width:auto;min-width:140px">
            <option value="">All statuses</option>
            <?php foreach (quotation_statuses() as $key => $info): ?>
                <option value="<?= e($key) ?>" <?= $statusFilter === $key ? 'selected' : '' ?>><?= e($info['label']) ?></option>
            <?php endforeach; ?>
        </select>
        <button class="btn btn-primary btn-sm" type="submit"><?= icon('filter', 14) ?> Generate</button>
    </form>
</div>

<div class="grid grid-stats mb-3">
    <div class="stat-card">
        <div class="stat-head"><span class="stat-label">Quotations</span><span class="stat-icon"><?= icon('file-text', 20) ?></span></div>
        <div class="stat-value"><?= number_format((int) $totals['cnt']) ?></div>
        <div class="stat-foot"><span>in selected period</span></div>
    </div>
    <div class="stat-card c-value">
        <div class="stat-head"><span class="stat-label">Total Value</span><span class="stat-icon"><?= icon('trending-up', 20) ?></span></div>
        <div class="stat-value"><?= money($totals['value']) ?></div>
        <div class="stat-foot"><span>Avg. <?= money($totals['avg_value']) ?></span></div>
    </div>
    <div class="stat-card c-approved">
        <div class="stat-head"><span class="stat-label">Approved</span><span class="stat-icon"><?= icon('check-circle', 20) ?></span></div>
        <div class="stat-value"><?= number_format($statusBreakdown['approved']['count'] ?? 0) ?></div>
        <div class="stat-foot"><span><?= money($statusBreakdown['approved']['value'] ?? 0) ?></span></div>
    </div>
    <div class="stat-card c-rejected">
        <div class="stat-head"><span class="stat-label">Rejected</span><span class="stat-icon"><?= icon('x-circle', 20) ?></span></div>
        <div class="stat-value"><?= number_format($statusBreakdown['rejected']['count'] ?? 0) ?></div>
        <div class="stat-foot"><span><?= money($statusBreakdown['rejected']['value'] ?? 0) ?></span></div>
    </div>
    <div class="stat-card c-completed">
        <div class="stat-head"><span class="stat-label">Completed</span><span class="stat-icon"><?= icon('check', 20) ?></span></div>
        <div class="stat-value"><?= number_format($statusBreakdown['completed']['count'] ?? 0) ?></div>
        <div class="stat-foot"><span><?= money($statusBreakdown['completed']['value'] ?? 0) ?></span></div>
    </div>
    <div class="stat-card c-pending">
        <div class="stat-head"><span class="stat-label">Discounts Given</span><span class="stat-icon"><?= icon('percent', 20) ?></span></div>
        <div class="stat-value"><?= money($totals['discount']) ?></div>
        <div class="stat-foot"><span>Total discount amount</span></div>
    </div>
</div>

<div class="card mb-3">
    <div class="card-header">
        <div><h3>Quotation Trend (<?= e($groupLabel) ?>)</h3><p class="card-sub">Count and value over the selected period</p></div>
    </div>
    <div class="card-body">
        <?php if ($series): ?>
            <div class="chart-box"><canvas id="reportChart"></canvas></div>
        <?php else: ?>
            <div class="empty-state" style="padding:40px"><div class="es-icon"><?= icon('bar-chart', 30) ?></div><h3 style="font-size:15px">No data for this period</h3><p style="font-size:13px">Try selecting a different date range.</p></div>
        <?php endif; ?>
    </div>
</div>

<div class="grid grid-2">
    <div class="card">
        <div class="card-header"><h3><?= e($groupLabel) ?> Breakdown</h3></div>
        <div class="card-body flush">
            <?php if ($series): ?>
                <div class="table-wrap">
                    <table class="data">
                        <thead><tr><th>Period</th><th class="text-center">Quotations</th><th class="text-right">Total Value</th></tr></thead>
                        <tbody>
                        <?php foreach ($series as $s):
                            $bucket = $s['bucket'];
                            if ($groupLabel === 'Daily') { $label = date('M d, Y', strtotime($bucket)); }
                            elseif ($groupLabel === 'Weekly') { $label = 'Week ' . substr($bucket, -2) . ', ' . substr($bucket, 0, 4); }
                            elseif ($groupLabel === 'Monthly') { $label = date('F Y', strtotime($bucket . '-01')); }
                            else { $label = $bucket; }
                        ?>
                            <tr>
                                <td class="strong"><?= e($label) ?></td>
                                <td class="text-center"><?= (int) $s['cnt'] ?></td>
                                <td class="td-num strong"><?= money($s['value']) ?></td>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                        <tfoot>
                            <tr style="background:var(--ink-50)">
                                <td class="strong">Total</td>
                                <td class="text-center strong"><?= number_format((int) $totals['cnt']) ?></td>
                                <td class="td-num strong"><?= money($totals['value']) ?></td>
                            </tr>
                        </tfoot>
                    </table>
                </div>
            <?php else: ?>
                <div class="empty-state" style="padding:40px"><p class="mb-0">No records in this period.</p></div>
            <?php endif; ?>
        </div>
    </div>

    <div class="card">
        <div class="card-header"><h3>Most Requested Services</h3></div>
        <div class="card-body flush">
            <?php if ($topServices): ?>
                <div class="table-wrap">
                    <table class="data">
                        <thead><tr><th>Service / Item</th><th class="text-center">Times</th><th class="text-center">Qty</th><th class="text-right">Value</th></tr></thead>
                        <tbody>
                        <?php foreach ($topServices as $s): ?>
                            <tr>
                                <td class="strong"><?= e($s['name']) ?></td>
                                <td class="text-center"><?= number_format((float) $s['times_requested']) ?></td>
                                <td class="text-center"><?= e(rtrim(rtrim(number_format((float) $s['qty'], 2, '.', ''), '0'), '.')) ?></td>
                                <td class="td-num strong"><?= money($s['value']) ?></td>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php else: ?>
                <div class="empty-state" style="padding:40px"><p class="mb-0">No service data in this period.</p></div>
            <?php endif; ?>
        </div>
    </div>
</div>

<div class="grid grid-2 mt-3">
    <div class="card">
        <div class="card-header"><h3>Top Customers</h3></div>
        <div class="card-body flush">
            <?php if ($topCustomers): ?>
                <div class="table-wrap">
                    <table class="data">
                        <thead><tr><th>Customer</th><th class="text-center">Quotations</th><th class="text-right">Total Value</th></tr></thead>
                        <tbody>
                        <?php foreach ($topCustomers as $c): ?>
                            <tr>
                                <td class="strong"><?= e($c['customer_name']) ?></td>
                                <td class="text-center"><?= (int) $c['cnt'] ?></td>
                                <td class="td-num strong"><?= money($c['value']) ?></td>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php else: ?>
                <div class="empty-state" style="padding:40px"><p class="mb-0">No customer data in this period.</p></div>
            <?php endif; ?>
        </div>
    </div>

    <div class="card">
        <div class="card-header"><h3>Status Summary</h3></div>
        <div class="card-body">
            <div class="progress-list">
                <?php $maxCount = max(1, (int) $totals['cnt']);
                foreach (quotation_statuses() as $key => $info):
                    $c = $statusBreakdown[$key]['count'] ?? 0;
                    if ($c === 0) continue;
                    $pct = round(($c / $maxCount) * 100); ?>
                    <div class="pl-item">
                        <div class="pl-head">
                            <span><?= e($info['label']) ?></span>
                            <span class="v"><?= $c ?> &middot; <?= money($statusBreakdown[$key]['value']) ?></span>
                        </div>
                        <div class="progress-track"><div class="progress-bar" style="width:<?= max(3, $pct) ?>%"></div></div>
                    </div>
                <?php endforeach; ?>
                <?php if ((int) $totals['cnt'] === 0): ?><p class="muted mb-0">No status data in this period.</p><?php endif; ?>
            </div>
        </div>
    </div>
</div>

<div class="card mt-3">
    <div class="card-header"><h3>Quotation Records (<?= count($recentInRange) ?>)</h3><div class="spacer"></div><span class="muted" style="font-size:12.5px">Showing latest 25</span></div>
    <div class="card-body flush">
        <?php if ($recentInRange): ?>
            <div class="table-wrap">
                <table class="data">
                    <thead><tr><th>Quotation #</th><th>Date</th><th>Customer</th><th>Status</th><th class="text-right">Amount</th></tr></thead>
                    <tbody>
                    <?php foreach ($recentInRange as $r): ?>
                        <tr>
                            <td><a class="strong mono" href="<?= e(BASE_URL) ?>/quotation-view.php?id=<?= (int) $r['id'] ?>"><?= e($r['quotation_no']) ?></a></td>
                            <td class="nowrap"><?= e(format_date($r['quotation_date'])) ?></td>
                            <td><?= e($r['customer_name']) ?></td>
                            <td><?= status_badge($r['status']) ?></td>
                            <td class="td-num strong"><?= money($r['grand_total']) ?></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php else: ?>
            <div class="empty-state"><div class="es-icon"><?= icon('bar-chart', 34) ?></div><h3>No records found</h3><p>Adjust the date range to see quotation records.</p></div>
        <?php endif; ?>
    </div>
</div>

<script>
window.GLRS_REPORT = {
    labels: <?= json_encode($chartLabels) ?>,
    counts: <?= json_encode($chartCounts) ?>,
    values: <?= json_encode($chartValues) ?>,
    groupLabel: <?= json_encode($groupLabel) ?>
};
</script>
<?php
$page_scripts = ['reports.js'];
include __DIR__ . '/includes/footer.php';
