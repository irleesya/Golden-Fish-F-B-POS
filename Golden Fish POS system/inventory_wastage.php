<?php

declare(strict_types=1);

require __DIR__ . '/includes/inventory_common.php';
$pageTitle = 'Log Wastage';
$pageSubtitle = 'Record spoiled, expired, damaged or spilled stock.';
$currentNav = 'wastage';
require __DIR__ . '/includes/inventory_header.php';
?>
            <section class="box inv-section sec-wastage" id="log-wastage">
                <div class="inv-section-head"><h2>Log Wastage</h2></div>
                <p class="small-note">Stock is reduced from the earliest-expiring available batches first.</p>
                <form method="post">
                    <input type="hidden" name="csrf_token" value="<?php echo escape(csrf_token()); ?>">
                    <input type="hidden" name="action" value="wastage">
                    <label class="f" for="wastage_item">Inventory item</label>
                    <select class="in" id="wastage_item" name="inventory_item_id" required>
                        <option value="">Select an item</option>
                        <?php foreach ($activeItems as $item): ?>
                            <option value="<?php echo (int) $item['inventory_item_id']; ?>">
                                <?php echo escape((string) $item['item_name']); ?> (<?php echo escape((string) $item['unit']); ?>)
                            </option>
                        <?php endforeach; ?>
                    </select>
                    <div class="r2">
                        <div>
                            <label class="f" for="wastage_quantity">Quantity</label>
                            <input class="in" id="wastage_quantity" name="quantity" type="number" min="0.0001" step="0.0001" required>
                        </div>
                        <div>
                            <label class="f" for="wastage_type">Type</label>
                            <select class="in" id="wastage_type" name="wastage_type" required>
                                <?php foreach ($wastageTypes as $type): ?>
                                    <option value="<?php echo escape($type); ?>"><?php echo escape($type); ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                    </div>
                    <label class="f" for="wastage_reason">Reason</label>
                    <textarea class="in" id="wastage_reason" name="reason" maxlength="450" rows="2" required></textarea>
                    <label class="f" for="wastage_order_id">Related order ID (optional)</label>
                    <input class="in" id="wastage_order_id" name="order_id" inputmode="numeric">
                    <div class="button-row"><button class="btn dk" type="submit">Record Wastage</button></div>
                </form>
            </section>

<section class="box inv-section sec-history">
    <div class="inv-section-head"><h2>Recent Wastage Logs</h2></div>
    <div class="table-wrap">
        <table>
            <thead><tr><th>Date</th><th>Item / Batch</th><th>Type</th><th>Quantity</th><th>Reason</th><th>Staff</th></tr></thead>
            <tbody>
            <?php $wastageRows = array_values(array_filter($movements, static function (array $m): bool { return $m['movement_type'] === 'Wastage'; })); ?>
            <?php foreach (array_slice($wastageRows, 0, 15) as $movement): ?>
                <tr>
                    <td><?php echo escape((string) $movement['created_at']); ?></td>
                    <td><?php echo escape((string) $movement['item_name']); ?><div class="small-note"><?php echo $movement['batch_code'] !== null ? escape((string) $movement['batch_code']) : 'No batch code'; ?></div></td>
                    <td><?php echo escape((string) $movement['wastage_type']); ?></td>
                    <td><?php echo number_format((float) $movement['quantity_change'], 4); ?> <?php echo escape((string) $movement['unit']); ?></td>
                    <td><?php echo escape((string) $movement['reason']); ?></td>
                    <td><?php echo $movement['staff_name'] !== null ? escape((string) $movement['staff_name']) : 'Unknown'; ?></td>
                </tr>
            <?php endforeach; ?>
            <?php if ($wastageRows === []): ?>
                <tr><td colspan="6" class="note">No wastage logged yet.</td></tr>
            <?php endif; ?>
            </tbody>
        </table>
    </div>
</section>
<?php require __DIR__ . '/includes/inventory_footer.php';
