<?php

declare(strict_types=1);

require __DIR__ . '/includes/inventory_common.php';
$pageTitle = 'Add Inventory Item';
$pageSubtitle = 'Create a new stock item and its first batch.';
$currentNav = 'add';
require __DIR__ . '/includes/inventory_header.php';
?>
                <section class="box inv-section" id="add-item">
                    <div class="inv-section-head"><h2>Add Inventory Item</h2></div>
                    <p class="small-note">Items start at zero unless you enter an initial batch.</p>
                    <form method="post">
                        <input type="hidden" name="csrf_token" value="<?php echo escape(csrf_token()); ?>">
                        <input type="hidden" name="action" value="add_item">
                        <label class="f" for="item_name">Item name</label>
                        <input class="in" id="item_name" name="item_name" maxlength="100" required>
                        <div class="r2">
                            <div>
                                <label class="f" for="category">Category</label>
                                <select class="in" id="category" name="category" required>
                                    <option value="">Select a category</option>
                                    <?php foreach ($categoryOptions as $categoryOption): ?>
                                        <option value="<?php echo escape($categoryOption); ?>"><?php echo escape($categoryOption); ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <div>
                                <label class="f" for="unit">Unit</label>
                                <input class="in" id="unit" name="unit" maxlength="20" placeholder="kg, L, units" required>
                            </div>
                        </div>
                        <div class="r2">
                            <div>
                                <label class="f" for="reorder_level">Low-stock threshold</label>
                                <input class="in" id="reorder_level" name="reorder_level" type="number" min="0" step="0.0001" value="0" required>
                            </div>
                            <div>
                                <label class="f" for="initial_quantity">Initial quantity (optional)</label>
                                <input class="in" id="initial_quantity" name="initial_quantity" type="number" min="0" step="0.0001" value="0">
                            </div>
                        </div>
                        <div class="r2">
                            <div>
                                <label class="f" for="unit_cost">Unit cost (RM)</label>
                                <input class="in" id="unit_cost" name="unit_cost" type="number" min="0" step="0.01" value="0" required>
                            </div>
                            <div>
                                <label class="f" for="batch_code">Batch code</label>
                                <input class="in" id="batch_code" name="batch_code" maxlength="80" autocomplete="off"
                                       placeholder="ItemFirstLetter-InitialQty-DateAdded">
                                <div class="small-note">Required when an initial quantity is entered. Must be unique and cannot be edited later. e.g. T-50-<?php echo date('Ymd'); ?></div>
                            </div>
                        </div>
                        <label class="f" for="expiry_date">Expiry date (optional)</label>
                        <input class="in" id="expiry_date" name="expiry_date" type="date">
                        <div class="button-row"><button class="btn" type="submit">Add Inventory Item</button></div>
                    </form>
                </section>
<script>
(function () {
    var qty = document.getElementById('initial_quantity');
    var code = document.getElementById('batch_code');
    function sync() { code.required = parseFloat(qty.value || '0') > 0; }
    qty.addEventListener('input', sync);
    sync();
}());
</script>
<?php require __DIR__ . '/includes/inventory_footer.php';
