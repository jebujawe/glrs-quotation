<?php
/**
 * Official quotation document - screen preview, print and "Save as PDF".
 * Uses the browser's print engine for pixel-perfect A4 output.
 */

require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/icons.php';

require_login();

$id = (int) ($_GET['id'] ?? 0);
$quotation = $id > 0 ? db_one('SELECT * FROM quotations WHERE id = ?', [$id]) : null;

if (!$quotation) {
    set_flash('error', 'Quotation not found.');
    redirect('quotations.php');
}

$id = (int) $quotation['id'];
$items = db_all('SELECT * FROM quotation_items WHERE quotation_id = ? ORDER BY sort_order, id', [$id]);

$autoPrint = isset($_GET['print']) || isset($_GET['auto']);

$businessName = get_setting('business_name', APP_NAME);
$businessAddress = get_setting('business_address', '');
$contactNumber = get_setting('contact_number', '');
$emailAddress = get_setting('email_address', '');
$tin = get_setting('tin', '');
$signatory = get_setting('signatory', '');

// The prepared-by name and the e-signature must resolve from the same
// person (the quotation's creator) so the signature image and the name
// always match, even when another user later edits the quotation.
$preparerId = (int) ($quotation['created_by'] ?? 0);
$preparer = $preparerId > 0 ? db_one('SELECT full_name, role FROM users WHERE id = ?', [$preparerId]) : null;
$preparedByName = $preparer['full_name'] ?? ($quotation['prepared_by'] ?: $signatory);
$preparerRole = $preparer['role']
    ? ($preparer['role'] === 'admin' ? 'Owner' : ucfirst($preparer['role']))
    : 'Prepared By';

$sig = quotation_signature_url($preparerId);
$signatureUrl = $sig['url'];
$logo = business_logo_url() ?: ASSETS_URL . '/img/logo-default.svg';
$currencySymbol = get_setting('currency_symbol', DEFAULT_CURRENCY_SYMBOL);

$statusKey = $quotation['status'];
$showStamp = in_array($statusKey, ['approved', 'rejected', 'completed', 'cancelled'], true);
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Quotation <?= e($quotation['quotation_no']) ?> &middot; <?= e($businessName) ?></title>
<link rel="icon" href="<?= e($logo) ?>">
<link rel="stylesheet" href="<?= e(ASSETS_URL) ?>/fonts/inter.css?v=<?= e(APP_VERSION) ?>">
<link rel="stylesheet" href="<?= e(ASSETS_URL) ?>/css/quotation-doc.css?v=<?= e(APP_VERSION) ?>">
</head>
<body class="doc-body">

<div class="doc-toolbar">
    <span class="tb-brand"><?= icon('file-text', 16) ?> Quotation <span><?= e($quotation['quotation_no']) ?></span></span>
    <span class="spacer"></span>
    <button class="doc-btn primary" onclick="window.print()"><?= icon('printer', 15) ?> Print</button>
    <button class="doc-btn accent" onclick="downloadPdf()"><?= icon('download', 15) ?> Download as PDF</button>
    <a class="doc-btn" href="<?= e(BASE_URL) ?>/quotation-view.php?id=<?= $id ?>"><?= icon('eye', 15) ?> Back to details</a>
    <a class="doc-btn" href="<?= e(BASE_URL) ?>/quotation-form.php?id=<?= $id ?>"><?= icon('edit', 15) ?> Edit</a>
</div>

<div class="doc-scroll">
    <div class="doc-page" id="docPage">
        <div class="doc-watermark"><img src="<?= e($logo) ?>" alt=""></div>

        <?php if ($showStamp): ?>
            <div class="doc-stamp <?= e($statusKey) ?>">
                <span><?= e(strtoupper(quotation_statuses()[$statusKey]['label'] ?? $statusKey)) ?></span>
            </div>
        <?php endif; ?>

        <!-- Letterhead -->
        <div class="doc-head">
            <img class="doc-logo" src="<?= e($logo) ?>" alt="Business logo">
            <div class="doc-biz">
                <h1><?= e($businessName) ?></h1>
                <div class="contact">
                    <span><?= icon('map-pin', 12) ?> <?= e($businessAddress) ?></span>
                    <span><?= icon('phone', 12) ?> <?= e($contactNumber) ?><?= $emailAddress ? ' &nbsp;|&nbsp; ' . icon('mail', 12) . ' ' . e($emailAddress) : '' ?></span>
                    <?php if ($tin): ?><span>TIN: <?= e($tin) ?></span><?php endif; ?>
                </div>
            </div>
        </div>

        <!-- Title -->
        <div class="doc-title-band">
            <div class="doc-title">
                QUOTATION
                <small>Official Price Estimate</small>
            </div>
            <div class="doc-no">
                <div class="dn-label">Quotation No.</div>
                <div class="dn-value"><?= e($quotation['quotation_no']) ?></div>
            </div>
        </div>

        <!-- Parties -->
        <div class="doc-parties">
            <div class="doc-party">
                <div class="dp-label">Prepared For</div>
                <div class="dp-name"><?= e($quotation['customer_name']) ?></div>
                <?php if ($quotation['customer_address']): ?><div class="dp-line"><?= e($quotation['customer_address']) ?></div><?php endif; ?>
                <?php if ($quotation['customer_contact']): ?><div class="dp-line">Contact: <?= e($quotation['customer_contact']) ?></div><?php endif; ?>
                <?php if ($quotation['customer_email']): ?><div class="dp-line">Email: <?= e($quotation['customer_email']) ?></div><?php endif; ?>
            </div>
            <div class="doc-party">
                <div class="dp-label">Quotation Details</div>
                <div class="dp-dates">
                    <div>
                        <div class="dd-label">Date Issued</div>
                        <div class="dd-value"><?= e(format_date($quotation['quotation_date'], 'F d, Y')) ?></div>
                    </div>
                    <div>
                        <div class="dd-label">Valid Until</div>
                        <div class="dd-value"><?= e(format_date($quotation['valid_until'], 'F d, Y')) ?></div>
                    </div>
                </div>
                <div class="dp-dates" style="border-top:0;padding-top:6px">
                    <div>
                        <div class="dd-label">Prepared By</div>
                        <div class="dd-value" style="font-size:12px"><?= e($preparedByName ?: '—') ?></div>
                    </div>
                    <div>
                        <div class="dd-label">Status</div>
                        <div class="dd-value" style="font-size:12px"><?= e(quotation_statuses()[$statusKey]['label'] ?? ucfirst($statusKey)) ?></div>
                    </div>
                </div>
            </div>
        </div>

        <!-- Items -->
        <table class="doc-table">
            <thead>
                <tr>
                    <th style="width:26px" class="ctr">#</th>
                    <th>Item / Service Description</th>
                    <th style="width:70px">Size</th>
                    <th style="width:44px" class="ctr">Qty</th>
                    <th style="width:52px" class="ctr">Unit</th>
                    <th style="width:86px" class="num">Unit Price</th>
                    <th style="width:96px" class="num">Subtotal</th>
                </tr>
            </thead>
            <tbody>
            <?php foreach ($items as $i => $it): ?>
                <tr>
                    <td class="ctr"><?= $i + 1 ?></td>
                    <td>
                        <div class="it-name"><?= e($it['name']) ?></div>
                        <?php if ($it['description']): ?><div class="it-desc"><?= e($it['description']) ?></div><?php endif; ?>
                    </td>
                    <td class="it-size"><?= e($it['size'] ?: '—') ?></td>
                    <td class="ctr"><?= e(rtrim(rtrim(number_format((float) $it['quantity'], 2, '.', ''), '0'), '.')) ?></td>
                    <td class="ctr"><?= e($it['unit']) ?></td>
                    <td class="num"><?= money($it['unit_price']) ?></td>
                    <td class="num it-sub"><?= money($it['subtotal']) ?></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>

        <!-- Summary -->
        <div class="doc-summary">
            <div>
                <?php if ($quotation['remarks']): ?>
                    <div class="doc-notes-block">
                        <div class="dnb-title">Special Instructions / Remarks</div>
                        <div class="dnb-body"><?= e($quotation['remarks']) ?></div>
                    </div>
                <?php endif; ?>
                <?php if ($quotation['terms']): ?>
                    <div class="doc-notes-block">
                        <div class="dnb-title">Terms &amp; Conditions</div>
                        <div class="dnb-body"><?= e($quotation['terms']) ?></div>
                    </div>
                <?php endif; ?>
            </div>
            <div>
                <div class="doc-totals">
                    <div class="dt-row">
                        <span class="dt-label">Subtotal</span>
                        <span class="dt-value"><?= money($quotation['subtotal']) ?></span>
                    </div>
                    <?php if ((float) $quotation['discount_amount'] > 0): ?>
                    <div class="dt-row discount">
                        <span class="dt-label">Discount<?= $quotation['discount_type'] === 'percent' ? ' (' . e(rtrim(rtrim(number_format((float) $quotation['discount_value'], 2, '.', ''), '0'), '.')) . '%)' : '' ?></span>
                        <span class="dt-value">- <?= money($quotation['discount_amount']) ?></span>
                    </div>
                    <?php endif; ?>
                    <?php if ((float) $quotation['additional_charges'] > 0): ?>
                    <div class="dt-row">
                        <span class="dt-label"><?= e($quotation['additional_charges_label'] ?: 'Additional Charges') ?></span>
                        <span class="dt-value">+ <?= money($quotation['additional_charges']) ?></span>
                    </div>
                    <?php endif; ?>
                    <div class="dt-row grand">
                        <span class="dt-label">Grand Total</span>
                        <span class="dt-value"><?= money($quotation['grand_total']) ?></span>
                    </div>
                </div>
                <div class="doc-words">
                    <strong>Amount in words:</strong> <?= e(amount_in_words($quotation['grand_total'])) ?>
                </div>
            </div>
        </div>

        <!-- Signatures -->
        <div class="doc-signs">
            <div class="doc-sign">
                <div class="sign-cap">Prepared By</div>
                <?php if ($signatureUrl): ?>
                    <img class="sign-image" src="<?= e($signatureUrl) ?>" alt="Signature">
                <?php endif; ?>
                <div class="sign-line"></div>
                <div class="sign-name"><?= e($preparedByName ?: $signatory) ?></div>
                <div class="sign-role"><?= e($preparerRole) ?></div>
            </div>
            <div class="doc-sign right">
                <div class="sign-cap">Customer Approval</div>
                <div class="sign-line"></div>
                <div class="sign-name"><?= e($quotation['customer_name']) ?></div>
                <div class="sign-role">Signature over Printed Name / Date</div>
            </div>
        </div>

        <!-- Footer -->
        <div class="doc-footer">
            <div class="fnote">
                <?php
                // Footer signatory is the business owner / authorized signatory,
                // not the quotation preparer. Resolve its role from the users table.
                $footerSignatory = $signatory ?: $preparedByName;
                $footerRole = 'Owner';
                if ($footerSignatory) {
                    if ($signatory) {
                        $matched = db_one('SELECT role FROM users WHERE full_name = ? LIMIT 1', [$signatory]);
                        $footerRole = $matched && $matched['role'] === 'admin' ? 'Owner' : ($matched['role'] ? ucfirst($matched['role']) : 'Owner');
                    } else {
                        $footerRole = $preparerRole;
                    }
                }
                ?>
                <?php if ($footerSignatory): ?>
                    Authorized Signatory: <strong><?= e($footerSignatory) ?></strong> &middot; <?= e($footerRole) ?><br>
                <?php endif; ?>
                This quotation is an estimate only and is not a receipt. Prices are subject to change without prior notice.
            </div>
            <div style="text-align:right">
                <?= e($quotation['quotation_no']) ?><br>
                Page 1 of 1
            </div>
        </div>
    </div>
</div>

<script>
<?php if ($autoPrint): ?>
window.addEventListener('load', function () { setTimeout(function () { window.print(); }, 500); });
<?php endif; ?>

function downloadPdf() {
    // The browser's print dialog provides "Save as PDF" for a downloadable
    // PDF copy of this document.
    window.print();
}
</script>
</body>
</html>
