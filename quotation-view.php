<?php
/**
 * Quotation detail view with status tracking and actions.
 */

require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/icons.php';

require_login();

$id = (int) ($_GET['id'] ?? 0);
$byNo = trim((string) ($_GET['no'] ?? ''));

if ($id > 0) {
    $quotation = db_one('SELECT * FROM quotations WHERE id = ?', [$id]);
} elseif ($byNo !== '') {
    $quotation = db_one('SELECT * FROM quotations WHERE quotation_no = ?', [$byNo]);
} else {
    $quotation = null;
}

if (!$quotation) {
    set_flash('error', 'Quotation not found.');
    redirect('quotations.php');
}

$id = (int) $quotation['id'];
$items = db_all('SELECT * FROM quotation_items WHERE quotation_id = ? ORDER BY sort_order, id', [$id]);
$history = db_all(
    'SELECT qh.status, qh.notes, qh.created_at, u.full_name AS actor
     FROM quotation_status_history qh LEFT JOIN users u ON u.id = qh.changed_by
     WHERE qh.quotation_id = ? ORDER BY qh.created_at DESC, qh.id DESC',
    [$id]
);

$expired = !empty($quotation['valid_until']) && strtotime($quotation['valid_until']) < strtotime(date('Y-m-d'))
    && !in_array($quotation['status'], ['approved', 'completed', 'cancelled'], true);

$page_title = 'Quotation ' . $quotation['quotation_no'];
$page_subtitle = 'Issued ' . format_date($quotation['quotation_date']);
$active_nav = 'quotations';

// Pre-built share/email content
$emailSubject = 'Quotation ' . $quotation['quotation_no'] . ' from ' . get_setting('business_name', APP_NAME);
$emailBody = "Dear " . $quotation['customer_name'] . ",\n\n"
    . "Please find attached our quotation " . $quotation['quotation_no'] . " dated " . format_date($quotation['quotation_date']) . ".\n"
    . "Quotation Total: " . money($quotation['grand_total']) . "\n"
    . "Valid until: " . format_date($quotation['valid_until']) . "\n\n"
    . "Thank you for your interest.\n\n"
    . get_setting('business_name', APP_NAME) . "\n" . get_setting('contact_number', '');
$mailto = 'mailto:' . rawurlencode((string) $quotation['customer_email'])
    . '?subject=' . rawurlencode($emailSubject) . '&body=' . rawurlencode($emailBody);

$printUrl = BASE_URL . '/quotation-print.php?id=' . $id;

include __DIR__ . '/includes/header.php';
?>

<div class="page-header">
    <div class="page-title">
        <h1 style="display:flex;align-items:center;gap:12px">
            <span class="mono"><?= e($quotation['quotation_no']) ?></span>
            <?= status_badge($quotation['status']) ?>
        </h1>
        <p>Issued <?= e(format_date($quotation['quotation_date'])) ?>
            &middot; Valid until <?= e(format_date($quotation['valid_until'])) ?>
            <?php if ($expired): ?><span style="color:var(--danger);font-weight:600">&middot; Expired</span><?php endif; ?>
        </p>
    </div>
    <div class="page-actions">
        <a class="btn btn-secondary" href="<?= e(BASE_URL) ?>/quotations.php"><?= icon('chevron-left', 16) ?> All Quotations</a>
        <button class="btn btn-secondary" onclick="openStatusModal()"><?= icon('refresh', 16) ?> Update Status</button>
        <a class="btn btn-secondary" href="<?= e(BASE_URL) ?>/quotation-form.php?id=<?= $id ?>"><?= icon('edit', 16) ?> Edit</a>
        <a class="btn btn-primary" target="_blank" href="<?= e($printUrl) ?>"><?= icon('printer', 16) ?> Preview / PDF</a>
    </div>
</div>

<div class="grid grid-main-aside">
    <div>
        <div class="card mb-3">
            <div class="card-header"><h3><?= icon('users', 18) ?> Customer &amp; Quotation Details</h3></div>
            <div class="card-body">
                <div class="q-detail-meta">
                    <div class="meta-item">
                        <div class="mi-label">Customer</div>
                        <div class="mi-value"><?= e($quotation['customer_name']) ?></div>
                        <?php if ($quotation['customer_id']): ?>
                            <a href="<?= e(BASE_URL) ?>/quotations.php?customer=<?= (int) $quotation['customer_id'] ?>" style="font-size:12px">View customer quotations</a>
                        <?php endif; ?>
                    </div>
                    <div class="meta-item"><div class="mi-label">Contact</div><div class="mi-value"><?= e($quotation['customer_contact'] ?: '—') ?></div></div>
                    <div class="meta-item"><div class="mi-label">Email</div><div class="mi-value"><?= e($quotation['customer_email'] ?: '—') ?></div></div>
                    <div class="meta-item"><div class="mi-label">Prepared By</div><div class="mi-value"><?= e($quotation['prepared_by'] ?: '—') ?></div></div>
                    <div class="meta-item span-full" style="grid-column:1/-1"><div class="mi-label">Address</div><div class="mi-value"><?= e($quotation['customer_address'] ?: '—') ?></div></div>
                </div>
            </div>
        </div>

        <div class="card mb-3">
            <div class="card-header"><h3><?= icon('package', 18) ?> Items (<?= count($items) ?>)</h3></div>
            <div class="card-body flush">
                <div class="table-wrap">
                    <table class="data">
                        <thead>
                            <tr>
                                <th style="width:38px">#</th>
                                <th>Item / Service</th>
                                <th>Size</th>
                                <th class="text-center">Qty</th>
                                <th>Unit</th>
                                <th class="text-right">Unit Price</th>
                                <th class="text-right">Subtotal</th>
                            </tr>
                        </thead>
                        <tbody>
                        <?php foreach ($items as $i => $it): ?>
                            <tr>
                                <td class="muted"><?= $i + 1 ?></td>
                                <td>
                                    <div class="strong"><?= e($it['name']) ?></div>
                                    <?php if ($it['description']): ?><div class="cell-sub"><?= e($it['description']) ?></div><?php endif; ?>
                                </td>
                                <td><?= e($it['size'] ?: '—') ?></td>
                                <td class="text-center"><?= e(rtrim(rtrim(number_format((float) $it['quantity'], 2, '.', ''), '0'), '.')) ?></td>
                                <td><?= e($it['unit']) ?></td>
                                <td class="td-num"><?= money($it['unit_price']) ?></td>
                                <td class="td-num strong"><?= money($it['subtotal']) ?></td>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
                <div class="card-body">
                    <div class="totals-panel">
                        <div class="total-row"><span class="tr-label">Subtotal</span><span class="tr-value"><?= money($quotation['subtotal']) ?></span></div>
                        <div class="total-row">
                            <span class="tr-label">Discount<?= $quotation['discount_type'] === 'percent' ? ' (' . e(rtrim(rtrim(number_format((float) $quotation['discount_value'], 2, '.', ''), '0'), '.')) . '%)' : '' ?></span>
                            <span class="tr-value" style="color:var(--accent-600)">- <?= money($quotation['discount_amount']) ?></span>
                        </div>
                        <div class="total-row"><span class="tr-label"><?= e($quotation['additional_charges_label'] ?: 'Additional Charges') ?></span><span class="tr-value">+ <?= money($quotation['additional_charges']) ?></span></div>
                        <div class="total-row grand"><span class="tr-label">Grand Total</span><span class="tr-value"><?= money($quotation['grand_total']) ?></span></div>
                    </div>
                </div>
            </div>
        </div>

        <?php if ($quotation['remarks'] || $quotation['terms']): ?>
        <div class="grid grid-2">
            <?php if ($quotation['remarks']): ?>
                <div class="card">
                    <div class="card-header"><h3><?= icon('info', 18) ?> Remarks / Instructions</h3></div>
                    <div class="card-body"><p class="mb-0" style="white-space:pre-line"><?= e($quotation['remarks']) ?></p></div>
                </div>
            <?php endif; ?>
            <?php if ($quotation['terms']): ?>
                <div class="card">
                    <div class="card-header"><h3><?= icon('file-text', 18) ?> Terms &amp; Conditions</h3></div>
                    <div class="card-body"><p class="mb-0" style="white-space:pre-line;font-size:13px"><?= e($quotation['terms']) ?></p></div>
                </div>
            <?php endif; ?>
        </div>
        <?php endif; ?>
    </div>

    <!-- Aside -->
    <div>
        <div class="card mb-3">
            <div class="card-body">
                <div class="q-amount">
                    <div class="amt-label">Grand Total</div>
                    <div class="amt-value"><?= money($quotation['grand_total']) ?></div>
                </div>
                <div class="form-actions mt-3" style="flex-direction:column;gap:8px">
                    <a class="btn btn-primary btn-block" target="_blank" href="<?= e($printUrl) ?>"><?= icon('printer', 16) ?> Preview Quotation</a>
                    <a class="btn btn-secondary btn-block" target="_blank" href="<?= e($printUrl) ?>?auto=1"><?= icon('download', 16) ?> Download as PDF</a>
                    <a class="btn btn-secondary btn-block" href="<?= e($printUrl) ?>?print=1" target="_blank"><?= icon('printer', 16) ?> Print Quotation</a>
                    <a class="btn btn-secondary btn-block" href="<?= e($mailto) ?>"><?= icon('mail', 16) ?> Send via Email</a>
                    <button class="btn btn-secondary btn-block" onclick="shareQuotation()"><?= icon('send', 16) ?> Share Link</button>
                    <button class="btn btn-secondary btn-block" onclick="duplicateQuotation(<?= $id ?>)"><?= icon('copy', 16) ?> Duplicate Quotation</button>
                    <a class="btn btn-secondary btn-block" href="<?= e(BASE_URL) ?>/reports.php?export=csv&id=<?= $id ?>"><?= icon('file-excel', 16) ?> Export CSV</a>
                    <button class="btn btn-danger btn-block" onclick="deleteQuotation(<?= $id ?>, <?= htmlspecialchars(json_encode($quotation['quotation_no']), ENT_QUOTES) ?>)"><?= icon('trash', 16) ?> Delete Quotation</button>
                </div>
            </div>
        </div>

        <div class="card">
            <div class="card-header">
                <h3><?= icon('clock', 18) ?> Status History</h3>
                <?php if (count($history) > 5): ?>
                    <button class="btn btn-ghost btn-sm" onclick="openHistoryModal()" style="margin-left:auto">Show More (<?= count($history) ?>)</button>
                <?php endif; ?>
            </div>
            <div class="card-body">
                <?php if ($history): ?>
                    <div class="timeline">
                        <?php foreach (array_slice($history, 0, 5) as $h): ?>
                            <div class="timeline-item">
                                <div class="ti-title"><?= e(quotation_statuses()[$h['status']]['label'] ?? ucfirst($h['status'])) ?></div>
                                <div class="ti-time"><?= e(format_datetime($h['created_at'])) ?><?= $h['actor'] ? ' &middot; ' . e($h['actor']) : '' ?></div>
                                <?php if ($h['notes']): ?><div class="ti-time" style="font-style:italic"><?= e($h['notes']) ?></div><?php endif; ?>
                            </div>
                        <?php endforeach; ?>
                    </div>
                <?php else: ?>
                    <p class="muted mb-0">No status history recorded.</p>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>

<!-- Status modal -->
<div class="modal-backdrop" id="statusModal">
    <div class="modal">
        <div class="modal-header"><h3>Update Quotation Status</h3><button class="close" data-close-modal>&times;</button></div>
        <form onsubmit="return submitStatus(event)">
            <div class="modal-body">
                <div class="form-row">
                    <label class="form-label">New Status</label>
                    <select class="select" name="status" id="newStatus">
                        <?php foreach (quotation_statuses() as $key => $info): ?>
                            <option value="<?= e($key) ?>" <?= $quotation['status'] === $key ? 'selected' : '' ?>><?= e($info['label']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="form-row mb-0">
                    <label class="form-label">Notes (optional)</label>
                    <textarea class="textarea" name="notes" rows="2" placeholder="e.g. Approved via phone call, customer requested changes…"></textarea>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-close-modal>Cancel</button>
                <button type="submit" class="btn btn-primary"><?= icon('check', 16) ?> Update Status</button>
            </div>
        </form>
    </div>
</div>

<?php
$inline_script = <<<JS
window.openStatusModal = function () { GLRS.openModal('statusModal'); };

window.submitStatus = async function (e) {
    e.preventDefault();
    const fd = new FormData(e.target);
    fd.append('id', {$id});
    const res = await GLRS.request(GLRS.baseUrl + '/api/quotations.php?action=status', { method: 'POST', data: fd });
    if (res.data.success) {
        GLRS.toast(res.data.message, 'success');
        GLRS.closeModal('statusModal');
        setTimeout(() => location.reload(), 800);
    } else {
        GLRS.toast(res.data.message || 'Unable to update status.', 'error');
    }
    return false;
};

window.duplicateQuotation = async function (id) {
    const fd = new FormData(); fd.append('id', id);
    const res = await GLRS.request(GLRS.baseUrl + '/api/quotations.php?action=duplicate', { method: 'POST', data: fd });
    if (res.data.success) {
        GLRS.toast(res.data.message, 'success');
        setTimeout(() => window.location.href = GLRS.baseUrl + '/quotation-form.php?id=' + res.data.id, 900);
    } else GLRS.toast(res.data.message || 'Unable to duplicate.', 'error');
};

window.deleteQuotation = async function (id, no) {
    const ok = await GLRS.confirm({ title: 'Delete quotation?', message: no + ' and all of its items will be permanently deleted.', confirmText: 'Delete' });
    if (!ok) return;
    const fd = new FormData(); fd.append('id', id);
    const res = await GLRS.request(GLRS.baseUrl + '/api/quotations.php?action=delete', { method: 'POST', data: fd });
    if (res.data.success) { GLRS.toast(res.data.message, 'success'); setTimeout(() => window.location.href = GLRS.baseUrl + '/quotations.php', 700); }
    else GLRS.toast(res.data.message || 'Unable to delete.', 'error');
};

window.shareQuotation = async function () {
    const url = '{$printUrl}';
    const shareData = { title: 'Quotation {$quotation['quotation_no']}', text: 'Quotation for {$quotation['customer_name']}', url: url };
    try {
        if (navigator.share) { await navigator.share(shareData); }
        else if (navigator.clipboard) { await navigator.clipboard.writeText(url); GLRS.toast('Quotation link copied to clipboard.', 'success'); }
        else { window.prompt('Copy this link:', url); }
    } catch (err) { /* user cancelled */ }
};
JS;
include __DIR__ . '/includes/footer.php';
