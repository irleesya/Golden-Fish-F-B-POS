<?php

?>
<nav class="container-fluid px-3 px-lg-4 py-2 d-flex flex-wrap align-items-center gap-2 bg-white border-bottom">
    <?php if ($currentUser['role'] === 'staff'): ?>
        <a class="btn btn-fish-secondary btn-sm" href="<?php echo escape(project_url('ProdManage&odering/ordering/index.php')); ?>">Ordering</a>
        <a class="btn btn-fish-secondary btn-sm" href="<?php echo escape(project_url('ProdManage&odering/ordering/orders.php')); ?>">Orders</a>
        <a class="btn btn-fish-secondary btn-sm" href="<?php echo escape(project_url('Golden Fish POS system/members.php')); ?>">Member Registration</a>
    <?php else: ?>
        <a class="btn btn-fish-secondary btn-sm" href="<?php echo escape(project_url('index.php')); ?>">Dashboard</a>
        <a class="btn btn-fish-secondary btn-sm" href="<?php echo escape(project_url('ProdManage&odering/product_management/list.php')); ?>">Product Management</a>
        <a class="btn btn-fish-secondary btn-sm" href="<?php echo escape(project_url('Golden Fish POS system/inventory.php')); ?>">Inventory</a>
        <a class="btn btn-fish-secondary btn-sm" href="<?php echo escape(project_url('ProdManage&odering/ordering/orders.php')); ?>">Orders</a>
        <a class="btn btn-fish-secondary btn-sm" href="<?php echo escape(project_url('Golden Fish POS system/members.php')); ?>">Member Registration</a>
        <a class="btn btn-fish-secondary btn-sm" href="<?php echo escape(project_url('Golden Fish POS system/admin/sales_analytics.php')); ?>">Sales Analytics</a>
    <?php endif; ?>
    <form class="ms-auto" method="post" action="<?php echo escape(project_url('Golden Fish POS system/logout.php')); ?>">
        <input type="hidden" name="csrf_token" value="<?php echo escape(csrf_token()); ?>">
        <button class="btn btn-fish-secondary btn-sm" type="submit">Sign out</button>
    </form>
</nav>
