<?php

declare(strict_types=1);

require __DIR__ . '/includes/inventory_common.php';
$pageTitle = 'Stock Movement History';
$pageSubtitle = 'Every change to stock, newest first.';
$currentNav = 'history';
require __DIR__ . '/includes/inventory_header.php';
?>
        <section class="box inv-section sec-history" id="history">
            <div class="inv-section-head"><h2>Stock Movement History</h2></div>
            <p class="small-note">Every stock change: restocks, sales, void reversals and wastage (latest 300).</p>
            <div class="table-wrap">
                <table>
                    <thead><tr><th>Date</th><th>Item / Batch</th><th>Movement</th><th>Quantity</th><th>Cost</th><th>Reference / Reason</th><th>Staff</th></tr></thead>
                    <tbody>
                    <?php foreach ($movements as $movement): ?>
                        <?php $movementCost = abs((float) $movement['quantity_change']) * (float) $movement['unit_cost']; ?>
                        <tr>
                            <td><?php echo escape((string) $movement['created_at']); ?></td>
                            <td><?php echo escape((string) $movement['item_name']); ?><div class="small-note"><?php echo $movement['batch_code'] !== null ? escape((string) $movement['batch_code']) : 'No batch code'; ?></div></td>
                            <td><?php echo escape((string) $movement['wastage_type'] ?: $movement['movement_type']); ?></td>
                            <td><?php echo number_format((float) $movement['quantity_change'], 4); ?> <?php echo escape((string) $movement['unit']); ?></td>
                            <td>RM <?php echo number_format($movementCost, 2); ?></td>
                            <td><?php if ($movement['order_id'] !== null): ?>Order #<?php echo (int) $movement['order_id']; ?> · <?php endif; ?><?php echo escape((string) $movement['reason']); ?></td>
                            <td><?php echo $movement['staff_name'] !== null ? escape((string) $movement['staff_name']) : 'Unknown'; ?></td>
                        </tr>
                    <?php endforeach; ?>
                    <?php if ($movements === []): ?>
                        <tr><td colspan="7" class="note">No stock movements have been recorded.</td></tr>
                    <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </section>
<?php require __DIR__ . '/includes/inventory_footer.php';
