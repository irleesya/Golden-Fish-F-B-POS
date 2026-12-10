<?php

$orderingUrl = project_url('ProdManage&odering/ordering/index.php');
$dashboardUrl = $user['role'] === 'staff' ? $orderingUrl : project_url('index.php');
$inventoryActive = ($activeModule ?? '') === 'inventory';
$dashboardActive = ($activeModule ?? '') === 'dashboard';
$ordersActive = ($activeModule ?? '') === 'orders';
$membersActive = ($activeModule ?? '') === 'members';
$staffActive = ($activeModule ?? '') === 'staff';
$productsActive = ($activeModule ?? '') === 'products';
$salesActive = ($activeModule ?? '') === 'sales';
$passwordActive = ($activeModule ?? '') === 'password';
$orderingActive = ($activeModule ?? '') === 'ordering';
?>
<aside class="side" aria-label="Main navigation">
    <a class="brand" href="<?php echo escape($dashboardUrl); ?>">
        <img class="logo" src="<?php echo escape(project_url('ProdManage&odering/assets/brand/golden-fish-logo.png')); ?>" alt="Golden Fish"><b>Golden Fish</b>
    </a>
    <p class="nav-label">POS SYSTEM</p>
    <nav>
        <?php if ($user['role'] === 'admin'): ?>
            <a class="nv<?php echo $dashboardActive ? ' on' : ''; ?>" href="<?php echo escape($dashboardUrl); ?>">
                <span class="ico">🏠</span><span class="t">Dashboard</span>
            </a>
            <a class="nv<?php echo $staffActive ? ' on' : ''; ?>" href="<?php echo escape(project_url('Golden Fish POS system/admin/staff.php')); ?>">
                <span class="ico">👥</span><span class="t">Staff Accounts</span>
            </a>
            <a class="nv<?php echo $productsActive ? ' on' : ''; ?>" href="<?php echo escape(project_url('ProdManage&odering/product_management/list.php')); ?>">
                <span class="ico">🍽️</span><span class="t">Product Management</span>
            </a>
            <a class="nv<?php echo $inventoryActive ? ' on' : ''; ?>" href="<?php echo escape(project_url('Golden Fish POS system/inventory.php')); ?>">
                <span class="ico">📦</span><span class="t">Inventory</span>
            </a>
            <a class="nv<?php echo $ordersActive ? ' on' : ''; ?>" href="<?php echo escape(project_url('ProdManage&odering/ordering/orders.php')); ?>">
                <span class="ico">🧾</span><span class="t">Orders</span>
            </a>
            <a class="nv<?php echo $membersActive ? ' on' : ''; ?>" href="<?php echo escape(project_url('Golden Fish POS system/members.php')); ?>">
                <span class="ico">💳</span><span class="t">Member Registration</span>
            </a>
            <a class="nv<?php echo $salesActive ? ' on' : ''; ?>" href="<?php echo escape(project_url('Golden Fish POS system/admin/sales_analytics.php')); ?>">
                <span class="ico">📈</span><span class="t">Sales Analytics</span>
            </a>
            <a class="nv<?php echo $passwordActive ? ' on' : ''; ?>" href="<?php echo escape(project_url('Golden Fish POS system/change_password.php')); ?>">
                <span class="ico">⚙️</span><span class="t">Change Password</span>
            </a>
        <?php else: ?>
            <a class="nv<?php echo $orderingActive ? ' on' : ''; ?>" href="<?php echo escape($orderingUrl); ?>">
                <span class="ico">🛒</span><span class="t">Ordering</span>
            </a>
            <a class="nv<?php echo $ordersActive ? ' on' : ''; ?>" href="<?php echo escape(project_url('ProdManage&odering/ordering/orders.php')); ?>">
                <span class="ico">🧾</span><span class="t">Orders</span>
            </a>
            <a class="nv<?php echo $membersActive ? ' on' : ''; ?>" href="<?php echo escape(project_url('Golden Fish POS system/members.php')); ?>">
                <span class="ico">💳</span><span class="t">Member Registration</span>
            </a>
        <?php endif; ?>
    </nav>
    <div class="sp"></div>
    <hr>
    <form method="post" action="<?php echo escape(project_url('Golden Fish POS system/logout.php')); ?>">
        <input type="hidden" name="csrf_token" value="<?php echo escape(csrf_token()); ?>">
        <button class="nv logout-button" type="submit"><span class="ico">↪</span><span class="t">Sign out</span></button>
    </form>
</aside>
