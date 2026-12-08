<?php
/**
 * Pricing Management - edit default prices for services.
 *
 * @package Quotations
 */

require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/icons.php';
require_login();

$user = current_user();
$page_title = 'Pricing Management';
$page_subtitle = 'Edit default prices for services, categories and prices';
$active_nav = 'pricing';

$q        = trim((string) ($_GET['q'] ?? ''));
$category = trim((string) ($_GET['category'] ?? ''));
$sort     = $_GET['sort'] ?? 'category';
$dir      = strtolower($_GET['dir'] ?? 'asc') === 'desc' ? 'DESC' : 'ASC';

$sortable = ['name' => 'name', 'category' => 'category', 'default_price' => 'default_price', 'created_at' => 'created_at'];
$sortCol = $sortable[$sort] ?? 'category';

$where = [];
$params = [];
if ($q !== '') {
    $where[] = '(name LIKE ? OR description LIKE ?)';
    $params[] = '%' . $q . '%';
    $params[] = '%' . $q . '%';
}
if ($category !== '') {
    $where[] = 'category = ?';
    $params[] = $category;
}
$whereSql = $where ? 'WHERE ' . implode(' AND ', $where) : '';

$total = (int) db_value("SELECT COUNT(*) FROM services $whereSql", $params);
$pg = paginate($total, 10);

$services = db_all(
    "SELECT * FROM services $whereSql ORDER BY $sortCol $dir, name ASC LIMIT {$pg['per_page']} OFFSET {$pg['offset']}",
    $params
);
$categories = db_all('SELECT category, COUNT(*) AS c FROM services GROUP BY category ORDER BY category');

if (!function_exists('sort_link')) {
    function sort_link(string $col, string $label, string $current, string $currentDir, string $key = ''): string
    {
        $isActive = $current === $col;
        $nextDir = ($isActive && $currentDir === 'asc') ? 'desc' : 'asc';
        $arrow = $isActive ? ($currentDir === 'asc' ? ' ▲' : ' ▼') : '';
        $url = BASE_URL . '/services-pricing.php?' . query_with(['sort' => $col, 'dir' => $nextDir, 'page' => 1]);
        return '<a href="' . e($url) . '" style="color:inherit;display:inline-flex;align-items:center">' . e($label) . $arrow . '</a>';
    }
}

include __DIR__ . '/includes/header.php';
?>
<div class="page-header">
    <div class="page-title">
        <h1>Pricing Management</h1>
        <p><?= number_format($total) ?> service<?= $total === 1 ? '' : 's' ?> available &middot; prices are fully editable</p>
    </div>
    <div class="page-actions">
        <button class="btn btn-secondary" data-modal="serviceModal" onclick="openServiceForm()"><?= icon('plus', 16) ?> Add Service</button>
        <a class="btn btn-primary" href="<?= e(BASE_URL) ?>/quotation-form.php"><?= icon('file-text', 16) ?> New Quotation</a>
    </div>
</div>

<div class="card mb-3">
    <form class="toolbar" method="get" action="<?= e(BASE_URL) ?>/services-pricing.php">
        <div class="search-input" style="min-width:240px">
            <?= icon('search', 16) ?>
            <input class="input" type="text" name="q" placeholder="Search services…" value="<?= e($q) ?>">
        </div>
        <select class="select" name="category" style="width:auto;min-width:180px" onchange="this.form.submit()">
            <option value="">All categories</option>
            <?php foreach ($categories as $c): ?>
                <option value="<?= e($c['category']) ?>" <?= $category === $c['category'] ? 'selected' : '' ?>>
                    <?= e($c['category']) ?> (<?= (int) $c['c'] ?>)
                </option>
            <?php endforeach; ?>
        </select>
        <button class="btn btn-secondary btn-sm" type="submit"><?= icon('filter', 14) ?> Filter</button>
        <?php if ($q !== '' || $category !== ''): ?>
            <a class="btn btn-ghost btn-sm" href="<?= e(BASE_URL) ?>/services-pricing.php"><?= icon('x', 14) ?> Clear</a>
        <?php endif; ?>
        <span class="spacer"></span>
        <span class="muted" style="font-size:12.5px">Showing <?= count($services) ?> of <?= number_format($total) ?></span>
    </form>
</div>

<div class="card-body">
    <?php if ($services): ?>
        <div class="grid grid-3">
            <?php foreach ($services as $s): ?>
                <div class="card">
                    <div class="card-body" style="padding:16px">
                        <div style="display:flex;justify-content:space-between;gap:10px;align-items:flex-start">
                            <div style="min-width:0">
                                <div style="font-weight:700;font-size:14.5px;color:var(--ink-900)"><?= e($s['name']) ?></div>
                                <div class="cell-sub" style="margin-top:3px">
                                    <span class="status-pill status-draft" style="font-size:10.5px"><?= e($s['category']) ?></span>
                                </div>
                            </div>
                            <?php if (!$s['is_active']): ?>
                                <span class="status-pill status-cancelled">Inactive</span>
                            <?php endif; ?>
                        </div>
                        <p class="muted" style="font-size:12.5px;margin:10px 0 12px;min-height:34px;line-height:1.45">
                            <?= e($s['description'] ?: 'No description provided.') ?>
                        </p>
                        <div style="display:flex;align-items:flex-end;justify-content:space-between;gap:10px;border-top:1px dashed var(--border);padding-top:12px">
                            <div>
                                <div class="mi-label" style="font-size:10px;color:var(--ink-500);text-transform:uppercase;letter-spacing:.5px;font-weight:700">Default Price</div>
                                <div style="font-size:19px;font-weight:800;color:var(--brand-800)"><?= money($s['default_price']) ?>
                                    <span class="muted" style="font-size:12px;font-weight:600">/ <?= e($s['unit']) ?></span>
                                </div>
                            </div>
                            <div class="row-actions">
                                <button class="btn btn-icon btn-secondary" title="Edit price" onclick="openPriceModal(<?= (int) $s['id'] ?>)">
                                    <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M17 11v8a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-8"></path><polyline points="12 4 12 6 12 8"></path></svg>
                                </button>
                                <button class="btn btn-icon btn-secondary" title="Full Edit" onclick='openServiceForm(<?= json_encode($s, JSON_HEX_APOS | JSON_HEX_QUOT) ?>)'><?= icon('edit', 15) ?></button>
                            </div>
                        </div>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>
    <?php else: ?>
        <div class="empty-state">
            <div class="es-icon"><?= icon('grid', 34) ?></div>
            <h3>No services found</h3>
            <p><?= ($q !== '' || $category !== '') ? 'No services match your filters. Try adjusting your search.' : 'Start building your catalog by adding your first printing or embroidery service.' ?></p>
            <button class="btn btn-primary" data-modal="serviceModal" onclick="openServiceForm()"><?= icon('plus', 16) ?> Add Service</button>
        </div>
    <?php endif; ?>
</div>

<!-- Service modal -->
<div class="modal-backdrop" id="serviceModal">
    <div class="modal">
        <div class="modal-header">
            <h3 id="serviceModalTitle">Add Service</h3>
            <button class="close" data-close-modal>&times;</button>
        </div>
        <form id="serviceForm" onsubmit="return saveService(event)">
            <input type="hidden" name="id" id="service_id" value="0">
            <div class="modal-body">
                <div class="form-row">
                    <label class="form-label">Service Name <span class="req">*</span></label>
                    <input class="input" type="text" name="name" id="service_name" required placeholder="e.g. Full Sublimation - Jersey">
                </div>
                <div class="form-grid">
                    <div class="form-row" style="margin-bottom:0">
                        <label class="form-label">Category</label>
                        <input class="input" type="text" name="category" id="service_category" list="categoryList" placeholder="e.g. Full Sublimation">
                        <datalist id="categoryList">
                            <?php foreach ($categories as $c): ?><option value="<?= e($c['category']) ?>"><?php endforeach; ?>
                        </datalist>
                    </div>
                    <div class="form-row" style="margin-bottom:0">
                        <label class="form-label">Unit</label>
                        <input class="input" type="text" name="unit" id="service_unit" placeholder="pc / set / sq.ft">
                    </div>
                    <div class="form-row span-2" style="margin-bottom:0">
                        <label class="form-label">Default Price</label>
                        <div class="input-group">
                            <input class="input" type="number" step="0.01" min="0" name="default_price" id="service_price" value="0.00">
                            <span class="addon" id="priceAddon"><?= e(get_setting('currency_symbol', DEFAULT_CURRENCY_SYMBOL)) ?></span>
                        </div>
                        <div class="form-hint">Used as the starting price when added to a quotation. Always editable per quotation.</div>
                    </div>
                </div>
                <div class="form-row mt-2" style="margin-bottom:0">
                    <label class="form-label">Description / Specifications</label>
                    <textarea class="textarea" name="description" id="service_description" rows="3" placeholder="Fabric, print type, inclusions, etc."></textarea>
                </div>
                <label class="checkbox mt-2">
                    <input type="checkbox" name="is_active" id="service_active" value="1" checked> Active (available for quotations)
                </label>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-close-modal>Cancel</button>
                <button type="submit" class="btn btn-primary" id="serviceSubmitBtn"><?= icon('save', 16) ?> Save Service</button>
            </div>
        </form>
    </div>
</div>

<?php
$inline_script = <<<'JS'
window.openServiceForm = function (data) {
    const form = document.getElementById('serviceForm');
    form.reset();
    const title = document.getElementById('serviceModalTitle');
    if (data) {
        title.textContent = 'Edit Service';
        document.getElementById('service_id').value = data.id;
        document.getElementById('service_name').value = data.name;
        document.getElementById('service_category').value = data.category;
        document.getElementById('service_unit').value = data.unit;
        document.getElementById('service_price').value = parseFloat(data.default_price).toFixed(2);
        document.getElementById('service_description').value = data.description || '';
        document.getElementById('service_active').checked = parseInt(data.is_active) === 1;
        GLRS.openModal('serviceModal');
    } else {
        title.textContent = 'Add Service';
        document.getElementById('service_id').value = 0;
        document.getElementById('service_active').checked = true;
    }
    GLRS.openModal('serviceModal');
};

window.saveService = async function (e) {
    e.preventDefault();
    const form = e.target;
    const btn = document.getElementById('serviceSubmitBtn');
    btn.disabled = true;
    const res = await GLRS.request(GLRS.baseUrl + '/api/services.php?action=save', {
        method: 'POST',
        data: new FormData(form),
    });
    btn.disabled = false;
    if (res.data.success) {
        GLRS.toast(res.data.message, 'success');
        GLRS.closeModal('serviceModal');
        setTimeout(() => window.location.reload(), 700);
    } else {
        GLRS.toast(res.data.message || 'Unable to save service.', 'error');
    }
    return false;
};

window.deleteService = async function (id, name) {
    const ok = await GLRS.confirm({
        title: 'Delete service?',
        message: '"' + name + '" will be removed from the catalog. Existing quotations keep their saved details.',
        confirmText: 'Delete',
    });
    if (!ok) return;
    const fd = new FormData(); fd.append('id', id); fd.append('action', 'delete');
    const res = await GLRS.request(GLRS.baseUrl + '/api/services.php?action=delete', { method: 'POST', data: fd });
    if (res.data.success) { GLRS.toast(res.data.message, 'success'); setTimeout(() => location.reload(), 650); }
    else GLRS.toast(res.data.message || 'Unable to delete.', 'error');
};

window.toggleService = async function (id) {
    const fd = new FormData(); fd.append('id', id);
    const res = await GLRS.request(GLRS.baseUrl + '/api/services.php?action=toggle', { method: 'POST', data: fd });
    if (res.data.success) { GLRS.toast(res.data.message, 'success'); setTimeout(() => location.reload(), 500); }
    else GLRS.toast(res.data.message || 'Unable to update.', 'error');
};

window.openPriceModal = async function (id) {
    const res = await GLRS.request(GLRS.baseUrl + '/api/services.php?action=get&id=' + encodeURIComponent(id));
    if (res.data.success) {
        const data = res.data.data;
        const title = document.getElementById('serviceModalTitle');
        title.textContent = 'Edit Price';
        document.getElementById('service_id').value = data.id;
        document.getElementById('service_name').value = data.name;
        document.getElementById('service_category').value = data.category;
        document.getElementById('service_unit').value = data.unit;
        document.getElementById('service_price').value = parseFloat(data.default_price).toFixed(2);
        document.getElementById('service_description').value = data.description || '';
        document.getElementById('service_active').checked = parseInt(data.is_active) === 1;
        GLRS.openModal('serviceModal');
    } else {
        alert('Unable to load service data.');
    }
};
JS;
include __DIR__ . '/includes/footer.php';
?>
</file>
</tool_call>