<?php
/**
 * Quotation builder - create or edit a quotation with dynamic items.
 * The form posts to itself; totals are always recomputed server-side.
 */

require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/icons.php';

require_login();

$user = current_user();
$id = (int) ($_GET['id'] ?? 0);
$isEdit = $id > 0;
$errors = [];

$validityDays = (int) get_setting('default_validity_days', 15);
$defaultTerms = (string) get_setting('default_terms', '');

/* ------------------------------------------------------------------ *
 * Defaults
 * ------------------------------------------------------------------ */
$form = [
    'id' => 0,
    'quotation_no' => '',
    'customer_id' => 0,
    'customer_name' => '',
    'customer_contact' => '',
    'customer_email' => '',
    'customer_address' => '',
    'quotation_date' => date('Y-m-d'),
    'valid_until' => date('Y-m-d', strtotime('+' . $validityDays . ' days')),
    'prepared_by' => $user['full_name'] ?? '',
    'discount_type' => 'amount',
    'discount_value' => '0.00',
    'additional_charges' => '0.00',
    'additional_charges_label' => 'Additional Charges',
    'remarks' => '',
    'terms' => $defaultTerms,
    'status' => 'draft',
];
$items = [];

/* ------------------------------------------------------------------ *
 * Load existing quotation
 * ------------------------------------------------------------------ */
if ($isEdit) {
    $existing = db_one('SELECT * FROM quotations WHERE id = ?', [$id]);
    if (!$existing) {
        set_flash('error', 'Quotation not found.');
        redirect('quotations.php');
    }
    $form = array_merge($form, $existing);
    $form['id'] = (int) $existing['id'];
    $form['prepared_by'] = $user['full_name'] ?? '';
    $items = db_all('SELECT * FROM quotation_items WHERE quotation_id = ? ORDER BY sort_order, id', [$id]);
}

/* ------------------------------------------------------------------ *
 * Handle submission
 * ------------------------------------------------------------------ */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verify_csrf()) {
        $errors[] = 'Your session expired. Please submit the form again.';
    } else {
        // Collect header fields
        $form['customer_id']       = (int) post('customer_id', 0);
        $form['customer_name']     = post('customer_name', '');
        $form['customer_contact']  = post('customer_contact', '');
        $form['customer_email']    = post('customer_email', '');
        $form['customer_address']  = post('customer_address', '');
        $form['quotation_date']    = post('quotation_date', date('Y-m-d'));
        $form['valid_until']       = post('valid_until', date('Y-m-d'));
        $form['prepared_by']       = $user['full_name'] ?? '';
        $form['discount_type']     = post('discount_type', 'amount') === 'percent' ? 'percent' : 'amount';
        $form['discount_value']    = post('discount_value', '0');
        $form['additional_charges'] = post('additional_charges', '0');
        $form['additional_charges_label'] = post('additional_charges_label', 'Additional Charges');
        $form['remarks']           = post('remarks', '');
        $form['terms']             = (string) ($_POST['terms'] ?? '');
        $form['status']            = post('status', 'draft');

        // Collect items
        $names   = $_POST['item_name'] ?? [];
        $descs   = $_POST['item_description'] ?? [];
        $sizes   = $_POST['item_size'] ?? [];
        $qtys    = $_POST['item_quantity'] ?? [];
        $units   = $_POST['item_unit'] ?? [];
        $prices  = $_POST['item_unit_price'] ?? [];
        $svcIds  = $_POST['item_service_id'] ?? [];

        $items = [];
        foreach ((array) $names as $i => $name) {
            $name = trim((string) $name);
            $desc = trim((string) ($descs[$i] ?? ''));
            $size = trim((string) ($sizes[$i] ?? ''));
            $qty  = to_decimal($qtys[$i] ?? 0);
            $unit = trim((string) ($units[$i] ?? 'pc')) ?: 'pc';
            $price = to_decimal($prices[$i] ?? 0);
            $svc = (int) ($svcIds[$i] ?? 0);

            if ($name === '' && $qty == 0 && $price == 0 && $desc === '') {
                continue; // skip empty rows
            }
            $items[] = [
                'service_id' => $svc > 0 ? $svc : null,
                'name' => $name,
                'description' => $desc,
                'size' => $size,
                'quantity' => $qty,
                'unit' => $unit,
                'unit_price' => $price,
                'subtotal' => round($qty * $price, 2),
            ];
        }

        /* Validation */
        if ($form['customer_name'] === '') {
            $errors[] = 'Customer name is required.';
        }
        if (!$items) {
            $errors[] = 'Add at least one item to the quotation.';
        }
        foreach ($items as $it) {
            if ($it['name'] === '') {
                $errors[] = 'Every item must have a name.';
                break;
            }
        }
        if ($form['quotation_date'] === '' || !strtotime($form['quotation_date'])) {
            $errors[] = 'Please provide a valid quotation date.';
        }
        if (!array_key_exists($form['status'], quotation_statuses())) {
            $form['status'] = 'draft';
        }

        if (!$errors) {
            /* Totals */
            $subtotal = 0.0;
            foreach ($items as $it) { $subtotal += $it['subtotal']; }
            $subtotal = round($subtotal, 2);

            $discountValue = to_decimal($form['discount_value']);
            $discountAmount = $form['discount_type'] === 'percent'
                ? round($subtotal * ($discountValue / 100), 2)
                : round($discountValue, 2);
            if ($discountAmount < 0) { $discountAmount = 0; }
            if ($discountAmount > $subtotal && $form['discount_type'] === 'percent') { $discountAmount = $subtotal; }

            $additional = round(to_decimal($form['additional_charges']), 2);
            if ($additional < 0) { $additional = 0; }
            $grandTotal = round($subtotal - $discountAmount + $additional, 2);
            if ($grandTotal < 0) { $grandTotal = 0; }

            /* Resolve / create the customer record */
            $customerId = $form['customer_id'];
            if ($customerId > 0) {
                db_query(
                    'UPDATE customers SET contact_number = ?, email = ?, address = ? WHERE id = ? AND (contact_number = "" OR contact_number IS NULL OR name = ?)',
                    [$form['customer_contact'], $form['customer_email'], $form['customer_address'], $customerId, $form['customer_name']]
                );
            } else {
                $linked = db_one('SELECT id FROM customers WHERE name = ? LIMIT 1', [$form['customer_name']]);
                if ($linked) {
                    $customerId = (int) $linked['id'];
                } else {
                    db_query(
                        'INSERT INTO customers (name, contact_number, email, address) VALUES (?, ?, ?, ?)',
                        [$form['customer_name'], $form['customer_contact'], $form['customer_email'], $form['customer_address']]
                    );
                    $customerId = (int) db()->lastInsertId();
                }
            }

            db()->beginTransaction();
            try {
                if ($isEdit) {
                    $previousStatus = (string) db_value('SELECT status FROM quotations WHERE id = ?', [$id]);
                    db_query(
                        'UPDATE quotations SET customer_id=?, customer_name=?, customer_contact=?, customer_email=?, customer_address=?,
                            quotation_date=?, valid_until=?, prepared_by=?, subtotal=?, discount_type=?, discount_value=?, discount_amount=?,
                            additional_charges=?, additional_charges_label=?, grand_total=?, remarks=?, terms=?, status=?
                         WHERE id=?',
                        [
                            $customerId, $form['customer_name'], $form['customer_contact'], $form['customer_email'], $form['customer_address'],
                            $form['quotation_date'], $form['valid_until'] ?: null, $form['prepared_by'], $subtotal, $form['discount_type'],
                            $discountValue, $discountAmount, $additional, $form['additional_charges_label'], $grandTotal,
                            $form['remarks'], $form['terms'], $form['status'], $id,
                        ]
                    );
                    db_query('DELETE FROM quotation_items WHERE quotation_id = ?', [$id]);
                    $quotationId = $id;
                    if ($previousStatus !== $form['status']) {
                        db_query(
                            'INSERT INTO quotation_status_history (quotation_id, status, notes, changed_by) VALUES (?, ?, ?, ?)',
                            [$id, $form['status'], 'Status updated while editing the quotation.', $user['id'] ?? null]
                        );
                    }
                } else {
                    $form['quotation_no'] = generate_quotation_no($form['quotation_date']);
                    db_query(
                        'INSERT INTO quotations
                           (quotation_no, customer_id, customer_name, customer_contact, customer_email, customer_address,
                            quotation_date, valid_until, prepared_by, subtotal, discount_type, discount_value, discount_amount,
                            additional_charges, additional_charges_label, grand_total, remarks, terms, status, created_by)
                         VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)',
                        [
                            $form['quotation_no'], $customerId, $form['customer_name'], $form['customer_contact'],
                            $form['customer_email'], $form['customer_address'], $form['quotation_date'],
                            $form['valid_until'] ?: null, $form['prepared_by'], $subtotal, $form['discount_type'],
                            $discountValue, $discountAmount, $additional, $form['additional_charges_label'],
                            $grandTotal, $form['remarks'], $form['terms'], $form['status'], $user['id'] ?? null,
                        ]
                    );
                    $quotationId = (int) db()->lastInsertId();
                    db_query(
                        'INSERT INTO quotation_status_history (quotation_id, status, notes, changed_by) VALUES (?, ?, ?, ?)',
                        [$quotationId, $form['status'], 'Quotation created.', $user['id'] ?? null]
                    );
                }

                foreach ($items as $i => $it) {
                    db_query(
                        'INSERT INTO quotation_items (quotation_id, service_id, name, description, size, quantity, unit, unit_price, subtotal, sort_order)
                         VALUES (?,?,?,?,?,?,?,?,?,?)',
                        [$quotationId, $it['service_id'], $it['name'], $it['description'], $it['size'],
                         $it['quantity'], $it['unit'], $it['unit_price'], $it['subtotal'], $i]
                    );
                }

                db()->commit();
                set_flash('success', $isEdit ? 'Quotation updated successfully.' : 'Quotation created successfully.');
                redirect('quotation-view.php?id=' . $quotationId);
            } catch (Throwable $e) {
                db()->rollBack();
                $errors[] = 'Unable to save the quotation. ' . (APP_DEBUG ? $e->getMessage() : 'Please try again.');
            }
        }
    }
}

/* ------------------------------------------------------------------ *
 * Data for rendering
 * ------------------------------------------------------------------ */
if (!$isEdit && !$_POST) {
    $form['quotation_no'] = generate_quotation_no();
}
if (!$form['quotation_no']) {
    $form['quotation_no'] = '(auto-generated)';
}
if (!$items) {
    $items = [[
        'service_id' => null, 'name' => '', 'description' => '', 'size' => '',
        'quantity' => 1, 'unit' => 'pc', 'unit_price' => 0, 'subtotal' => 0,
    ]];
}

$services = db_all('SELECT id, name, category, description, unit, default_price FROM services WHERE is_active = 1 ORDER BY category, name');
$customers = db_all('SELECT id, name, contact_number, email, address FROM customers ORDER BY name');
$servicesJson = json_encode($services, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
$customersJson = json_encode($customers, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
$unitsList = ['pc', 'set', 'pair', 'sheet', 'sq.ft', 'sq.m', 'roll', 'meter', 'yard', 'box', 'dozen', 'lot', 'hour', 'job'];

$page_title = $isEdit ? 'Edit Quotation' : 'New Quotation';
$page_subtitle = $isEdit ? 'Editing ' . $form['quotation_no'] : 'Build an itemised quotation with live totals';
$active_nav = 'new-quotation';

include __DIR__ . '/includes/header.php';
?>

<?php if ($errors): ?>
    <div class="alert alert-error">
        <?= icon('alert', 18) ?>
        <div>
            <strong>Please fix the following:</strong>
            <ul style="margin:6px 0 0 16px;padding:0">
                <?php foreach ($errors as $err): ?><li><?= e($err) ?></li><?php endforeach; ?>
            </ul>
        </div>
    </div>
<?php endif; ?>

<form method="post" action="" id="quotationForm" novalidate>
    <?= csrf_field() ?>
    <input type="hidden" name="customer_id" id="customer_id" value="<?= (int) $form['customer_id'] ?>">

    <div class="grid grid-main-aside">
        <!-- Main column -->
        <div>
            <div class="card mb-3">
                <div class="card-header">
                    <h3><?= icon('users', 18) ?> Customer Information</h3>
                    <div class="spacer"></div>
                    <select class="select" id="customerPicker" style="width:auto;min-width:200px">
                        <option value="">— Select existing customer —</option>
                        <?php foreach ($customers as $c): ?>
                            <option value="<?= (int) $c['id'] ?>"><?= e($c['name']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="card-body">
                    <div class="form-grid">
                        <div class="form-row span-2" style="margin-bottom:0">
                            <label class="form-label">Customer / Company Name <span class="req">*</span></label>
                            <input class="input" type="text" name="customer_name" id="customer_name" value="<?= e($form['customer_name']) ?>" placeholder="e.g. Juan Dela Cruz or ABC Company" required>
                        </div>
                        <div class="form-row" style="margin-bottom:0">
                            <label class="form-label">Contact Number</label>
                            <input class="input" type="text" name="customer_contact" id="customer_contact" value="<?= e($form['customer_contact']) ?>" placeholder="09XX XXX XXXX">
                        </div>
                        <div class="form-row" style="margin-bottom:0">
                            <label class="form-label">Email Address</label>
                            <input class="input" type="email" name="customer_email" id="customer_email" value="<?= e($form['customer_email']) ?>" placeholder="name@email.com">
                        </div>
                        <div class="form-row span-full" style="margin-bottom:0">
                            <label class="form-label">Customer Address</label>
                            <input class="input" type="text" name="customer_address" id="customer_address" value="<?= e($form['customer_address']) ?>" placeholder="Street, Barangay, City">
                        </div>
                    </div>
                </div>
            </div>

            <div class="card mb-3">
                <div class="card-header">
                    <h3><?= icon('package', 18) ?> Products &amp; Services</h3>
                    <div class="spacer"></div>
                    <select class="select" id="catalogPicker" style="width:auto;min-width:210px">
                        <option value="">+ Add from service catalog…</option>
                        <?php $currentCat = null; foreach ($services as $s):
                            if ($currentCat !== $s['category']) { $currentCat = $s['category']; }
                        ?>
                            <option value="<?= (int) $s['id'] ?>"><?= e($s['category']) ?> — <?= e($s['name']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="card-body flush">
                    <div class="table-wrap">
                        <table class="items-table" id="itemsTable">
                            <thead>
                                <tr>
                                    <th class="col-no">#</th>
                                    <th class="col-item">Item / Service</th>
                                    <th class="col-desc">Description / Specifications</th>
                                    <th class="col-size">Size</th>
                                    <th class="col-qty">Qty</th>
                                    <th class="col-unit">Unit</th>
                                    <th class="col-price" style="text-align:right">Unit Price</th>
                                    <th class="col-sub" style="text-align:right">Subtotal</th>
                                    <th class="col-x"></th>
                                </tr>
                            </thead>
                            <tbody id="itemsBody">
                            <?php foreach ($items as $i => $it): ?>
                                <tr class="item-row">
                                    <td class="col-no row-no"><?= $i + 1 ?></td>
                                    <td class="col-item">
                                        <div class="item-name-wrap">
                                            <input class="input item-name" list="serviceNames" type="text" name="item_name[]" value="<?= e($it['name']) ?>" placeholder="Service or product name" required>
                                            <button type="button" class="clear-name" title="Clear item / re-pick from list">&times;</button>
                                        </div>
                                        <input type="hidden" name="item_service_id[]" class="item-service-id" value="<?= e($it['service_id'] ?? '') ?>">
                                    </td>
                                    <td class="col-desc"><textarea class="textarea item-desc" name="item_description[]" rows="1" placeholder="Specifications, material, inclusions"><?= e($it['description']) ?></textarea></td>
                                    <td class="col-size"><input class="input item-size" type="text" name="item_size[]" value="<?= e($it['size']) ?>" placeholder="—"></td>
                                    <td class="col-qty"><input class="input item-qty text-right" type="number" step="0.01" min="0" name="item_quantity[]" value="<?= e(rtrim(rtrim(number_format((float) $it['quantity'], 2, '.', ''), '0'), '.')) ?>" placeholder="0"></td>
                                    <td class="col-unit">
                                        <input class="input item-unit" list="unitList" type="text" name="item_unit[]" value="<?= e($it['unit']) ?>" placeholder="pc">
                                    </td>
                                    <td class="col-price"><input class="input item-price text-right" type="number" step="0.01" min="0" name="item_unit_price[]" value="<?= e(number_format((float) $it['unit_price'], 2, '.', '')) ?>" placeholder="0.00"></td>
                                    <td class="col-sub subtotal-cell"><?= money($it['subtotal']) ?></td>
                                    <td class="col-x"><button type="button" class="remove-item" title="Remove item"><?= icon('trash', 15) ?></button></td>
                                </tr>
                            <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                    <div style="padding:14px 18px;display:flex;gap:10px;flex-wrap:wrap;border-top:1px solid var(--border)">
                        <button type="button" class="btn btn-secondary btn-sm" id="addItemBtn"><?= icon('plus', 15) ?> Add Item</button>
                        <button type="button" class="btn btn-ghost btn-sm" id="clearItemsBtn"><?= icon('x', 15) ?> Clear All Items</button>
                    </div>
                </div>
            </div>

            <div class="card">
                <div class="card-header"><h3><?= icon('file-text', 18) ?> Instructions &amp; Remarks</h3></div>
                <div class="card-body">
                    <div class="form-row">
                        <label class="form-label">Special Instructions / Remarks</label>
                        <textarea class="textarea" name="remarks" rows="3" placeholder="Design notes, deadlines, delivery instructions, etc."><?= e($form['remarks']) ?></textarea>
                    </div>
                    <div class="form-row mb-0">
                        <label class="form-label">Terms &amp; Conditions</label>
                        <textarea class="textarea" name="terms" rows="6" placeholder="Terms and conditions shown on the quotation"><?= e($form['terms']) ?></textarea>
                        <div class="form-hint">These terms appear on the printed quotation. Edit the default under Business Settings.</div>
                    </div>
                </div>
            </div>
        </div>

        <!-- Aside column -->
        <div>
            <div class="card mb-3">
                <div class="card-header"><h3><?= icon('file-text', 18) ?> Quotation Details</h3></div>
                <div class="card-body">
                    <div class="form-row">
                        <label class="form-label">Quotation No.</label>
                        <input class="input mono" type="text" value="<?= e($form['quotation_no']) ?>" readonly style="background:var(--ink-50);font-weight:700">
                    </div>
                    <div class="form-grid">
                        <div class="form-row" style="margin-bottom:0">
                            <label class="form-label">Date Issued <span class="req">*</span></label>
                            <input class="input" type="date" name="quotation_date" id="quotation_date" value="<?= e($form['quotation_date']) ?>" required>
                        </div>
                        <div class="form-row" style="margin-bottom:0">
                            <label class="form-label">Valid Until</label>
                            <input class="input" type="date" name="valid_until" id="valid_until" value="<?= e($form['valid_until']) ?>">
                        </div>
                    </div>
                    <div class="field-inline mt-1" style="gap:6px">
                        <span class="form-hint" style="margin:0">Quick validity:</span>
                        <button type="button" class="btn btn-light btn-sm" onclick="setValidity(7)">7d</button>
                        <button type="button" class="btn btn-light btn-sm" onclick="setValidity(15)">15d</button>
                        <button type="button" class="btn btn-light btn-sm" onclick="setValidity(30)">30d</button>
                    </div>
                    <div class="form-row mt-2" style="margin-bottom:0">
                        <label class="form-label">Prepared By</label>
                        <input class="input" type="text" value="<?= e($user['full_name']) ?>" readonly style="background:var(--ink-50)">
                        <input type="hidden" name="prepared_by" value="<?= e($user['full_name']) ?>">
                    </div>
                    <div class="form-row mt-2" style="margin-bottom:0">
                        <label class="form-label">Status</label>
                        <select class="select" name="status">
                            <?php foreach (quotation_statuses() as $key => $info): ?>
                                <option value="<?= e($key) ?>" <?= $form['status'] === $key ? 'selected' : '' ?>><?= e($info['label']) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                </div>
            </div>

            <div class="card">
                <div class="card-header"><h3><?= icon('dollar', 18) ?> Summary</h3></div>
                <div class="card-body">
                    <div class="totals-panel" style="max-width:none;padding-top:0">
                        <div class="total-row">
                            <span class="tr-label">Subtotal</span>
                            <span class="tr-value" id="sumSubtotal"><?= money(0) ?></span>
                        </div>
                        <div class="total-row">
                            <span class="tr-label">
                                Discount
                                <select class="select" id="discountType" name="discount_type" style="width:auto;padding:4px 24px 4px 8px;font-size:12px">
                                    <option value="amount" <?= $form['discount_type'] === 'amount' ? 'selected' : '' ?>>₱</option>
                                    <option value="percent" <?= $form['discount_type'] === 'percent' ? 'selected' : '' ?>>%</option>
                                </select>
                                <input class="input inline-input" type="number" step="0.01" min="0" id="discountValue" name="discount_value" value="<?= e($form['discount_value']) ?>" style="width:96px;padding:5px 8px">
                            </span>
                            <span class="tr-value" id="sumDiscount" style="color:var(--accent-600)">- <?= money(0) ?></span>
                        </div>
                        <div class="total-row">
                            <span class="tr-label" style="flex:1">
                                <input class="input" type="text" id="chargesLabel" name="additional_charges_label" value="<?= e($form['additional_charges_label']) ?>" style="width:130px;padding:5px 8px;font-size:12px">
                                <input class="input inline-input" type="number" step="0.01" min="0" id="additionalCharges" name="additional_charges" value="<?= e($form['additional_charges']) ?>" style="width:96px;padding:5px 8px">
                            </span>
                            <span class="tr-value" id="sumCharges">+ <?= money(0) ?></span>
                        </div>
                        <div class="total-row grand">
                            <span class="tr-label">Grand Total</span>
                            <span class="tr-value" id="sumGrand"><?= money(0) ?></span>
                        </div>
                    </div>

                    <div class="form-actions mt-3">
                        <button type="submit" class="btn btn-primary btn-block btn-lg"><?= icon('save', 18) ?> <?= $isEdit ? 'Update Quotation' : 'Save Quotation' ?></button>
                    </div>
                    <div class="form-actions mt-1">
                        <a class="btn btn-secondary btn-block" href="<?= e(BASE_URL) ?>/quotations.php">Cancel</a>
                    </div>
                </div>
            </div>
        </div>
    </div>
</form>

<datalist id="serviceNames">
    <?php foreach ($services as $s): ?><option value="<?= e($s['name']) ?>" data-id="<?= (int) $s['id'] ?>" data-price="<?= e($s['default_price']) ?>" data-unit="<?= e($s['unit']) ?>" data-desc="<?= e($s['description']) ?>"><?php endforeach; ?>
</datalist>
<datalist id="unitList">
    <?php foreach ($unitsList as $u): ?><option value="<?= e($u) ?>"><?php endforeach; ?>
</datalist>

<script>
window.GLRS_SERVICES = <?= $servicesJson ?>;
window.GLRS_CUSTOMERS = <?= $customersJson ?>;
window.GLRS_UNITS = <?= json_encode($unitsList) ?>;
window.GLRS_CURRENCY = <?= json_encode(get_setting('currency_symbol', DEFAULT_CURRENCY_SYMBOL)) ?>;
window.GLRS_VALIDITY_DAYS = <?= (int) $validityDays ?>;
</script>
<?php
$page_scripts = ['quotation-form.js'];
include __DIR__ . '/includes/footer.php';
