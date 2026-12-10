<?php
$staffTopbarActiveModule = isset($activeModule) && is_string($activeModule) ? $activeModule : '';
?>
<header class="staff-topbar">
    <a class="staff-brand" href="<?php echo escape(project_url('ProdManage&odering/ordering/index.php')); ?>">
        <img class="logo" src="<?php echo escape(project_url('ProdManage&odering/assets/brand/golden-fish-logo.png')); ?>" alt="Golden Fish">
        <strong>Golden Fish</strong>
    </a>
    <nav class="staff-topbar-nav" aria-label="Staff navigation">
        <?php if ($staffTopbarActiveModule === 'ordering'): ?>
            <span class="staff-page-action is-active" aria-current="page">Ordering</span>
        <?php else: ?>
            <a class="staff-page-action" href="<?php echo escape(project_url('ProdManage&odering/ordering/index.php')); ?>">Ordering</a>
        <?php endif; ?>

        <?php if ($staffTopbarActiveModule === 'orders'): ?>
            <span class="staff-page-action is-active" aria-current="page">Order Management</span>
        <?php else: ?>
            <a class="staff-page-action" href="<?php echo escape(project_url('ProdManage&odering/ordering/orders.php')); ?>">Order Management</a>
        <?php endif; ?>

        <?php if ($staffTopbarActiveModule === 'members'): ?>
            <button class="staff-page-action is-active" id="member-registration-toggle" type="button"
                    aria-current="page" aria-controls="member-registration"
                    aria-expanded="<?php echo !empty($registerSectionOpen) ? 'true' : 'false'; ?>">
                Member Registration
            </button>
        <?php else: ?>
            <a class="staff-page-action" href="<?php echo escape(project_url('Golden Fish POS system/members.php') . '?register=1'); ?>">
                Member Registration
            </a>
        <?php endif; ?>
    </nav>
    <form method="post" action="<?php echo escape(project_url('Golden Fish POS system/logout.php')); ?>">
        <input type="hidden" name="csrf_token" value="<?php echo escape(csrf_token()); ?>">
        <button class="staff-signout" type="submit">
            <span aria-hidden="true">↪</span>
            <span>Sign out</span>
        </button>
    </form>
</header>
