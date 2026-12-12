<?php // expects $currentNav, $pageTitle ?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?php echo escape($pageHeading ?? $pageTitle); ?> | Golden Fish POS</title>
    <link rel="stylesheet" href="<?php echo escape(project_url('theme.css')); ?>">
    <style>
        .inv-app { display:flex; min-height:100vh; height:100vh; }
        .inv-main { flex:1; min-width:0; overflow:auto; padding:28px 34px 44px; }
        .inv-head { display:flex; justify-content:space-between; align-items:center; gap:16px; margin-bottom:22px; }
        .inv-head h1 { margin:0; font-size:32px; }
        .inv-user { color:var(--ink-muted); text-align:right; }
        .inv-stats { display:grid; grid-template-columns:repeat(auto-fit,minmax(170px,1fr)); gap:14px; margin-bottom:20px; }
        .inv-stat { background:var(--surface-card); border:1px solid var(--border-warm); border-radius:16px; padding:16px; }
        .inv-stat b { display:block; font-size:24px; color:var(--brand-red-dark); }
        .inv-grid { display:grid; grid-template-columns:repeat(auto-fit,minmax(310px,1fr)); gap:18px; align-items:start; }
        .inv-main .box { margin-bottom:20px; }
        .inv-main input, .inv-main select, .inv-main textarea { font:inherit; }
        .inv-main .button-row { display:flex; flex-wrap:wrap; gap:8px; margin-top:12px; }
        .inv-main .button-row .btn { min-height:42px; }
        .inv-main details { margin-top:10px; }
        .inv-main summary { cursor:pointer; color:var(--brand-red-dark); font-weight:700; padding:6px 0; }
        .inv-main .subform { margin-top:8px; }
        .inv-main .status-chip { display:inline-block; padding:4px 10px; border-radius:99px; font-size:13px; font-weight:700; }
        .inv-main .status-ok { color:var(--status-ok-text); background:var(--status-ok-bg); }
        .inv-main .status-warn { color:var(--status-warn-text); background:var(--status-warn-bg); }
        .inv-main .status-bad { color:var(--status-danger-text); background:var(--status-danger-bg); }
        .inv-main .table-wrap { overflow:auto; }
        .inv-main td, .inv-main th { vertical-align:top; }
        .inv-main .small-note { color:var(--ink-muted); font-size:13px; }
        .inv-main .alert-note { border-left:4px solid var(--brand-orange); background:#fff4dc; padding:12px 14px; border-radius:8px; margin-bottom:16px; }
        .inv-main .alert-note.flash-success { border-left-color:#2f7d4f; background:#e6f4ea; }
        .inv-main .alert-note.flash-danger { border-left-color:#c0392b; background:#fdeaea; }
        .inv-main input::placeholder { color:#9a9a9a; opacity:1; }
        .inv-filter { display:grid; grid-template-columns:2fr 1fr 1fr auto; gap:12px; align-items:end; margin-bottom:16px; }
        .inv-filter .btn { min-height:42px; }
        @media(max-width:900px) { .inv-filter { grid-template-columns:1fr; } }
        .inv-nav { position:sticky; top:0; z-index:5; display:flex; flex-wrap:wrap; gap:8px; margin:0 0 22px; padding:10px 0; background:var(--bg, #fff8ea); }
        .inv-nav a { padding:7px 14px; border:1px solid var(--border-warm); border-radius:99px; background:#fff; color:var(--ink-primary); font-weight:700; font-size:14px; text-decoration:none; }
        .inv-nav a:hover { border-color:var(--brand-red); color:var(--brand-red-dark); }
        .inv-main section.inv-section { margin:0 0 36px; padding:24px 26px; border:1px solid var(--border-warm); border-top:5px solid var(--brand-red); border-radius:16px; background:#fff; box-shadow:0 4px 16px #5a3a0012; scroll-margin-top:70px; }
        .inv-section-head { display:flex; align-items:center; gap:12px; margin:0 0 6px; }
        .inv-section-head h2 { margin:0; }
        .inv-step { display:inline-flex; align-items:center; justify-content:center; width:30px; height:30px; border-radius:50%; background:var(--brand-red); color:#fff; font-weight:800; font-size:14px; }
        .inv-section > .small-note { margin:0 0 16px; padding-bottom:14px; border-bottom:1px solid var(--border-warm); }
        .inv-section.sec-wastage { border-top-color:var(--brand-orange, #e8890c); }
        .inv-section.sec-recipes { border-top-color:#2f7d4f; }
        .inv-section.sec-items { border-top-color:#2b5fa8; }
        .inv-section.sec-history { border-top-color:#6b6359; }
        .inv-main .batch-table { margin-top:8px; font-size:13px; }
        .inv-main .batch-table td, .inv-main .batch-table th { padding:4px 8px; }
        .inv-main .row-action { display:flex; width:100%; min-height:34px; margin:0 0 6px; padding:0 14px; font-size:13px; }
        .inv-main td.actions-cell { min-width:130px; }
        .inv-modal .batch-table { width:100%; }
        .inv-modal { border:0; max-height:90vh; overflow:auto; border-radius:16px; padding:24px; max-width:460px; width:92%; box-shadow:0 20px 60px #0004; }
        .inv-modal::backdrop { background:#0006; }
        .inv-modal h3 { margin:0 0 8px; }
        .inv-modal .confirm-name { font-weight:800; background:#f4eee0; padding:1px 6px; border-radius:6px; user-select:all; }
        @media(max-width:900px) { .inv-main { padding:18px 16px 40px; } .inv-head { align-items:flex-start; flex-direction:column; } .inv-user { text-align:left; } }
    </style>
    <link rel="icon" type="image/png" href="<?php echo htmlspecialchars(project_url('ProdManage&odering/assets/brand/golden-fish-favicon.png'), ENT_QUOTES, 'UTF-8'); ?>">
</head>
<body>
<div class="inv-app">
    <?php require __DIR__ . '/app_sidebar.php'; ?>
    <main class="inv-main">
        <header class="inv-head">
            <div>
                <h1><?php echo escape($pageHeading ?? $pageTitle); ?></h1>
                <p class="note mb-0"><?php echo escape($pageSubtitle ?? 'Manage stock batches, recipes, restocks and wastage for this branch.'); ?></p>
            </div>
            <div class="inv-user"><?php echo escape(ucfirst($user['role'])); ?> · <?php echo escape($user['full_name']); ?></div>
        </header>

        <?php if (is_array($flash)): ?>
            <div class="alert-note flash-<?php echo escape((string) ($flash['type'] ?? 'success')); ?>" role="status"><?php echo escape((string) $flash['message']); ?></div>
        <?php endif; ?>

        <?php if ($missingRecipes !== [] && ($showRecipeAlert ?? false)): ?>
            <div class="alert-note">
                <strong>Recipe setup needed:</strong>
                <?php echo count($missingRecipes); ?> available product(s) have no active inventory recipe.
                Their sales will not deduct stock until a recipe is configured.
                <div class="small-note"><?php echo escape(implode(', ', array_column($missingRecipes, 'product_name'))); ?></div>
            </div>
        <?php endif; ?>

        <nav class="inv-nav" aria-label="Inventory pages">
            <?php
            $navPages = [
                'items' => ['inventory.php', 'Inventory Items'],
                'add' => ['inventory_add.php', 'Add Item'],
                'wastage' => ['inventory_wastage.php', 'Log Wastage'],
                'recipes' => ['inventory_recipes.php', 'Recipes'],
                'history' => ['inventory_history.php', 'Movement History'],
            ];
            foreach ($navPages as $navKey => $navPage): ?>
                <a href="<?php echo escape(project_url('Golden Fish POS system/' . $navPage[0])); ?>"<?php echo $navKey === $currentNav ? ' aria-current="page" style="background:var(--brand-red);color:#fff;border-color:var(--brand-red)"' : ''; ?>><?php echo escape($navPage[1]); ?></a>
            <?php endforeach; ?>
        </nav>
