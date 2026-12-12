<?php

declare(strict_types=1);

require __DIR__ . '/includes/inventory_common.php';
$showRecipeAlert = true;
$allItems = $items;
$filterQ = trim((string) ($_GET['q'] ?? ''));
$filterCategory = trim((string) ($_GET['category'] ?? ''));
$filterStock = trim((string) ($_GET['stock'] ?? ''));
$filtersActive = $filterQ !== '' || $filterCategory !== '' || $filterStock !== '';
if ($filtersActive) {
    $needle = mb_strtolower($filterQ);
    $items = array_values(array_filter($items, static function (array $item) use ($needle, $filterCategory, $filterStock, $batchesByItem): bool {
        if ($filterCategory !== '' && $item['category'] !== $filterCategory) {
            return false;
        }
        if ($filterStock !== '' && is_numeric($filterStock)
            && abs((float) $item['on_hand'] - (float) $filterStock) > 0.00005) {
            return false;
        }
        if ($needle !== '') {
            $haystack = [mb_strtolower((string) $item['item_name']), mb_strtolower((string) $item['category'])];
            foreach ($batchesByItem[(int) $item['inventory_item_id']] ?? [] as $batch) {
                $haystack[] = mb_strtolower((string) ($batch['batch_code'] ?? ''));
            }
            foreach ($haystack as $text) {
                if (strpos($text, $needle) !== false) {
                    return true;
                }
            }
            return false;
        }
        return true;
    }));
}
$pageTitle = 'Inventory Management';
$pageSubtitle = 'Current stock for every item. Add stock, log wastage, manage recipes or review history from the buttons below.';
$currentNav = 'items';
require __DIR__ . '/includes/inventory_header.php';
?>
<div class="inv-stats">
    <div class="inv-stat"><span class="note">Active inventory items</span><b><?php echo number_format($totalItems); ?></b></div>
    <div class="inv-stat"><span class="note">Low or out of usable stock</span><b><?php echo number_format($lowStockCount); ?></b></div>
    <div class="inv-stat"><span class="note">Available products missing recipes</span><b><?php echo number_format(count($missingRecipes)); ?></b></div>
</div>
<div class="button-row" style="margin:0 0 20px">
    <a class="btn" href="<?php echo escape(project_url('Golden Fish POS system/inventory_add.php')); ?>">Add Item</a>
    <a class="btn" href="<?php echo escape(project_url('Golden Fish POS system/inventory_wastage.php')); ?>">Log Wastage</a>
    <a class="btn" href="<?php echo escape(project_url('Golden Fish POS system/inventory_recipes.php')); ?>">Recipes</a>
    <a class="btn" href="<?php echo escape(project_url('Golden Fish POS system/inventory_history.php')); ?>">Movement History</a>
</div>
        <section class="box inv-section sec-items" id="items">
            <div class="inv-section-head"><h2>Inventory Items</h2></div>
            <p class="small-note">Current stock per item. Batch codes are permanent identifiers and cannot be edited.</p>
            <form method="get" class="inv-filter">
                <div>
                    <label class="f" for="f_q">Search name, batch code or category</label>
                    <input class="in" id="f_q" name="q" value="<?php echo escape($filterQ); ?>" placeholder="e.g. tomato, T-50-20261212, dairy">
                </div>
                <div>
                    <label class="f" for="f_cat">Category</label>
                    <select class="in" id="f_cat" name="category">
                        <option value="">All categories</option>
                        <?php foreach ($categoryOptions as $categoryOption): ?>
                            <option value="<?php echo escape($categoryOption); ?>"<?php echo $filterCategory === $categoryOption ? ' selected' : ''; ?>><?php echo escape($categoryOption); ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div>
                    <label class="f" for="f_stock">Stock amount (exact)</label>
                    <input class="in" id="f_stock" name="stock" type="number" min="0" step="any" value="<?php echo escape($filterStock); ?>" placeholder="e.g. 50">
                </div>
                <div class="button-row" style="margin-top:0">
                    <button class="btn" type="submit">Filter</button>
                    <a class="btn alt" href="<?php echo escape(project_url('Golden Fish POS system/inventory.php')); ?>">Clear</a>
                </div>
            </form>
            <?php if ($filtersActive): ?><p class="small-note">Showing <?php echo count($items); ?> of <?php echo count($allItems); ?> item(s).</p><?php endif; ?>
            <div class="table-wrap">
                <table>
                    <thead>
                        <tr><th>Item</th><th>Category</th><th>On Hand</th><th>Usable</th><th>Reorder At</th><th>Next Expiry</th><th>Status</th><?php if ($isManager): ?><th>Actions</th><?php endif; ?></tr>
                    </thead>
                    <tbody>
                    <?php foreach ($items as $item): ?>
                        <?php
                        $onHand = (float) $item['on_hand'];
                        $usable = (float) $item['usable_stock'];
                        $reorder = (float) $item['reorder_level'];
                        $isActive = (bool) $item['is_active'];
                        $isLow = $usable <= $reorder;
                        $statusClass = !$isActive || $usable <= 0 ? 'status-bad' : ($isLow ? 'status-warn' : 'status-ok');
                        $statusText = !$isActive ? 'Inactive' : ($usable <= 0 ? 'Out of Stock' : ($isLow ? 'Low Stock' : 'In Stock'));
                        ?>
                        <tr>
                            <td><strong><?php echo escape((string) $item['item_name']); ?></strong><div class="small-note"><?php echo (int) $item['batch_count']; ?> batch(es) · RM <?php echo number_format((float) $item['stock_value'], 2); ?> stock value</div></td>
                            <td><?php echo escape((string) $item['category']); ?></td>
                            <td><?php echo number_format($onHand, 4); ?> <?php echo escape((string) $item['unit']); ?><?php if ((float) $item['expired_stock'] > 0): ?><div class="small-note"><?php echo number_format((float) $item['expired_stock'], 4); ?> expired</div><?php endif; ?></td>
                            <td><?php echo number_format($usable, 4); ?> <?php echo escape((string) $item['unit']); ?></td>
                            <td><?php echo number_format($reorder, 4); ?> <?php echo escape((string) $item['unit']); ?></td>
                            <td><?php echo $item['next_expiry'] !== null ? escape((string) $item['next_expiry']) : 'N/A'; ?></td>
                            <td><span class="status-chip <?php echo $statusClass; ?>"><?php echo $statusText; ?></span></td>
                            <?php if ($isManager): ?>
                                <td class="actions-cell">
                                    <?php if ($isActive): ?>
                                        <button type="button" class="btn alt row-action" data-dialog="restock-<?php echo (int) $item['inventory_item_id']; ?>">Restock</button>
                                        <dialog class="inv-modal" id="restock-<?php echo (int) $item['inventory_item_id']; ?>">
                                            <h3>Restock &middot; <?php echo escape((string) $item['item_name']); ?></h3>
                                            <form method="post" class="subform">
                                                <input type="hidden" name="csrf_token" value="<?php echo escape(csrf_token()); ?>">
                                                <input type="hidden" name="action" value="restock">
                                                <input type="hidden" name="inventory_item_id" value="<?php echo (int) $item['inventory_item_id']; ?>">
                                                <label class="f">Quantity (<?php echo escape((string) $item['unit']); ?>)</label>
                                                <input class="in" name="quantity" type="number" min="0.0001" step="0.0001" required>
                                                <label class="f">Unit cost (RM)</label>
                                                <input class="in" name="unit_cost" type="number" min="0" step="0.01" required>
                                                <label class="f">Batch code</label>
                                                <input class="in" name="batch_code" maxlength="80" required autocomplete="off" placeholder="ItemFirstLetter-InitialQty-DateAdded">
                                                <label class="f">Expiry date</label>
                                                <input class="in" name="expiry_date" type="date">
                                                <div class="button-row"><button class="btn" type="submit">Receive Stock</button></div>
                                            </form>
                                            <div class="button-row"><button type="button" class="btn alt close-dialog">Close</button></div>
                                        </dialog>
                                    <?php endif; ?>
                                    <button type="button" class="btn alt row-action" data-dialog="batches-<?php echo (int) $item['inventory_item_id']; ?>">Batches (<?php echo count($batchesByItem[(int) $item['inventory_item_id']] ?? []); ?>)</button>
                                    <dialog class="inv-modal" id="batches-<?php echo (int) $item['inventory_item_id']; ?>">
                                        <h3>Batches &middot; <?php echo escape((string) $item['item_name']); ?></h3>
                                        <?php $itemBatches = $batchesByItem[(int) $item['inventory_item_id']] ?? []; ?>
                                        <?php if ($itemBatches === []): ?>
                                            <div class="small-note">No batches yet.</div>
                                        <?php else: ?>
                                            <table class="batch-table">
                                                <thead><tr><th>Batch code</th><th>Qty</th><th>Expiry</th></tr></thead>
                                                <tbody>
                                                <?php foreach ($itemBatches as $batch): ?>
                                                    <tr>
                                                        <td><?php echo $batch['batch_code'] !== null ? escape((string) $batch['batch_code']) : '<span class="small-note">No code</span>'; ?></td>
                                                        <td><?php echo number_format((float) $batch['quantity'], 4); ?></td>
                                                        <td><?php echo $batch['expiry_date'] !== null ? escape((string) $batch['expiry_date']) : 'N/A'; ?></td>
                                                    </tr>
                                                <?php endforeach; ?>
                                                </tbody>
                                            </table>
                                        <?php endif; ?>
                                        <div class="button-row"><button type="button" class="btn alt close-dialog">Close</button></div>
                                    </dialog>
                                    <button type="button" class="btn alt row-action" data-dialog="edit-<?php echo (int) $item['inventory_item_id']; ?>">Edit</button>
                                    <dialog class="inv-modal" id="edit-<?php echo (int) $item['inventory_item_id']; ?>">
                                        <h3>Edit &middot; <?php echo escape((string) $item['item_name']); ?></h3>
                                        <form method="post" class="subform">
                                            <input type="hidden" name="csrf_token" value="<?php echo escape(csrf_token()); ?>">
                                            <input type="hidden" name="action" value="update_item">
                                            <input type="hidden" name="inventory_item_id" value="<?php echo (int) $item['inventory_item_id']; ?>">
                                            <label class="f">Item name</label>
                                            <input class="in" name="item_name" maxlength="100" value="<?php echo escape((string) $item['item_name']); ?>" required>
                                            <label class="f">Category</label>
                                            <select class="in" name="category" required>
                                                <?php foreach ($categoryOptions as $categoryOption): ?>
                                                    <option value="<?php echo escape($categoryOption); ?>"<?php echo $categoryOption === $item['category'] ? ' selected' : ''; ?>><?php echo escape($categoryOption); ?></option>
                                                <?php endforeach; ?>
                                            </select>
                                            <label class="f">Unit</label>
                                            <input class="in" name="unit" maxlength="20" value="<?php echo escape((string) $item['unit']); ?>" required>
                                            <label class="f">Low-stock threshold</label>
                                            <input class="in" name="reorder_level" type="number" min="0" step="0.0001" value="<?php echo number_format($reorder, 4, '.', ''); ?>" required>
                                            <label class="f">Status</label>
                                            <select class="in" name="is_active">
                                                <option value="1"<?php echo $isActive ? ' selected' : ''; ?>>Active</option>
                                                <option value="0"<?php echo !$isActive ? ' selected' : ''; ?>>Inactive</option>
                                            </select>
                                            <div class="button-row"><button class="btn" type="submit">Save Changes</button></div>
                                        </form>
                                        <div class="button-row"><button type="button" class="btn alt close-dialog">Close</button></div>
                                    </dialog>
                                </td>
                            <?php endif; ?>
                        </tr>
                    <?php endforeach; ?>
                    <?php if ($items === []): ?>
                        <tr><td colspan="<?php echo $isManager ? 8 : 7; ?>" class="note"><?php echo $filtersActive ? 'No items match your search.' : 'No inventory records yet. Add real stock items to begin tracking inventory.'; ?></td></tr>
                    <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </section>
<?php require __DIR__ . '/includes/inventory_footer.php';
