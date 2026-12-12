<?php

declare(strict_types=1);

require __DIR__ . '/includes/inventory_common.php';
$showRecipeAlert = true;
$pageTitle = 'Product Recipes';
$pageSubtitle = 'Define how much stock each product uses.';
$currentNav = 'recipes';
require __DIR__ . '/includes/inventory_header.php';
?>
            <section class="box inv-section sec-recipes" id="recipes">
                <div class="inv-section-head"><h2>Product Recipes</h2></div>
                <p class="small-note">Set the quantity of each inventory item used by one product. Recipes drive stock deduction when an order is paid.</p>
                <?php if ($products === [] || $activeItems === []): ?>
                    <p class="note">Add products and active inventory items before configuring recipes.</p>
                <?php else: ?>
                    <form method="post" class="inv-grid">
                        <input type="hidden" name="csrf_token" value="<?php echo escape(csrf_token()); ?>">
                        <input type="hidden" name="action" value="save_recipe">
                        <div>
                            <label class="f" for="recipe_product">Product</label>
                            <select class="in" id="recipe_product" name="product_id" required>
                                <?php foreach ($products as $product): ?>
                                    <option value="<?php echo (int) $product['product_id']; ?>">
                                        <?php echo escape((string) $product['product_name']); ?> · <?php echo escape((string) $product['category']); ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div>
                            <label class="f" for="recipe_item">Inventory item</label>
                            <select class="in" id="recipe_item" name="inventory_item_id" required>
                                <?php foreach ($activeItems as $item): ?>
                                    <option value="<?php echo (int) $item['inventory_item_id']; ?>">
                                        <?php echo escape((string) $item['item_name']); ?> (<?php echo escape((string) $item['unit']); ?>)
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div>
                            <label class="f" for="quantity_per_product">Quantity used per product</label>
                            <input class="in" id="quantity_per_product" name="quantity_per_product" type="number" min="0.0001" step="0.0001" required>
                        </div>
                        <div class="button-row"><button class="btn" type="submit">Save Recipe Line</button></div>
                    </form>
                <?php endif; ?>
                <div class="table-wrap">
                    <table>
                        <thead><tr><th>Product</th><th>Inventory Item</th><th>Usage per product</th><th>Status</th><th></th></tr></thead>
                        <tbody>
                        <?php foreach ($recipes as $recipe): ?>
                            <tr>
                                <td><?php echo escape((string) $recipe['product_name']); ?></td>
                                <td><?php echo escape((string) $recipe['item_name']); ?></td>
                                <td><?php echo number_format((float) $recipe['quantity_per_product'], 4); ?> <?php echo escape((string) $recipe['unit']); ?></td>
                                <td><?php echo (bool) $recipe['is_active'] ? 'Active' : 'Inactive item'; ?></td>
                                <td>
                                    <form method="post">
                                        <input type="hidden" name="csrf_token" value="<?php echo escape(csrf_token()); ?>">
                                        <input type="hidden" name="action" value="delete_recipe">
                                        <input type="hidden" name="product_id" value="<?php echo (int) $recipe['product_id']; ?>">
                                        <input type="hidden" name="inventory_item_id" value="<?php echo (int) $recipe['inventory_item_id']; ?>">
                                        <button class="btn alt" type="submit" style="min-height:38px;padding:0 12px">Remove</button>
                                    </form>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                        <?php if ($recipes === []): ?>
                            <tr><td colspan="5" class="note">No product recipes configured.</td></tr>
                        <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </section>
<?php require __DIR__ . '/includes/inventory_footer.php';
