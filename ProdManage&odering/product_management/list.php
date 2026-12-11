<?php
require_once __DIR__ . '/../includes/bootstrap.php';
require_role($pdo, 'admin');
$user = $currentUser;
$activeModule = 'products';

function escapeOutput(string $value): string
{
    return htmlspecialchars($value, ENT_QUOTES, 'UTF-8');
}

$search = trim($_GET['search'] ?? '');
$category = trim($_GET['category'] ?? '');
$status = trim($_GET['status'] ?? '');

$sql = "SELECT product_id, product_name, category, price, description, image_path, status
        FROM products
        WHERE 1 = 1";
$parameters = [];

if ($search !== '') {
    $sql .= " AND (product_name LIKE ? OR description LIKE ?)";
    $searchTerm = '%' . $search . '%';
    $parameters[] = $searchTerm;
    $parameters[] = $searchTerm;
}

if (in_array($category, ['Milk Tea', 'Waffle', 'Popcorn', 'Other'], true)) {
    $sql .= " AND category = ?";
    $parameters[] = $category;
}

if (in_array($status, ['Available', 'Unavailable'], true)) {
    $sql .= " AND status = ?";
    $parameters[] = $status;
}

$sql .= " ORDER BY product_name ASC";

$statement = $pdo->prepare($sql);
$statement->execute($parameters);
$products = $statement->fetchAll();
$filtersOpen = $category !== '' || $status !== '';
$clearFiltersUrl = 'list.php' . ($search !== '' ? '?' . http_build_query(['search' => $search]) : '');
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Product Management | Golden Fish F&amp;B POS</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
    <style>
        :root {
            --gold-fish-red: #b73a2f;
            --gold-fish-dark: #262a35;
            --gold-fish-cream: #faf8f4;
            --gold-fish-border: #e8e4dc;
            --gold-fish-muted: #77766f;
        }

        body {
            min-height: 100vh;
            background: #f5f4ef;
            color: var(--gold-fish-dark);
            font-family: Inter, system-ui, -apple-system, "Segoe UI", sans-serif;
        }

        .topbar {
            height: 72px;
            background: #fff;
            border-bottom: 1px solid var(--gold-fish-border);
        }

        .brand-mark {
            width: 42px;
            height: 42px;
            border-radius: 12px;
            background: var(--gold-fish-red);
            color: #fff;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            font-weight: 800;
            letter-spacing: -1px;
        }

        .brand-name {
            font-size: 15px;
            font-weight: 800;
            line-height: 1.1;
            letter-spacing: .3px;
        }

        .brand-name small {
            display: block;
            color: var(--gold-fish-muted);
            font-size: 11px;
            font-weight: 600;
            margin-top: 4px;
        }

        .page-shell {
            max-width: 1180px;
        }

        .page-title {
            font-size: 28px;
            font-weight: 800;
            letter-spacing: -.5px;
        }

        .page-subtitle {
            color: var(--gold-fish-muted);
            font-size: 14px;
        }

        .filter-card,
        .product-card {
            border: 1px solid var(--gold-fish-border);
            border-radius: 18px;
            background: #fff;
            box-shadow: 0 10px 30px rgba(38, 42, 53, .05);
        }

        .filter-card {
            padding: 14px;
        }

        .form-control,
        .form-select {
            min-height: 48px;
            border: 1px solid #ddd8cd;
            border-radius: 10px;
            font-size: 14px;
        }

        .form-control:focus,
        .form-select:focus {
            border-color: #c75a50;
            box-shadow: 0 0 0 3px rgba(183, 58, 47, .10);
        }

        .search-wrap {
            position: relative;
        }

        .search-wrap i {
            position: absolute;
            left: 15px;
            top: 50%;
            transform: translateY(-50%);
            color: #97958c;
        }

        .search-wrap input {
            padding-left: 43px;
        }

        .btn-fish-primary {
            background: var(--gold-fish-red);
            border: 1px solid var(--gold-fish-red);
            color: #fff;
            min-height: 48px;
            border-radius: 10px;
            font-weight: 800;
        }

        .btn-fish-primary:hover {
            background: #9f3027;
            border-color: #9f3027;
            color: #fff;
        }

        .btn-fish-secondary {
            min-height: 48px;
            border: 1px solid #ddd8cd;
            border-radius: 10px;
            color: #68675f;
            font-weight: 800;
        }

        .btn-fish-secondary:hover {
            background: #f7f5ef;
            color: var(--gold-fish-dark);
        }

        .product-card {
            overflow: hidden;
            height: 100%;
            transition: transform .15s ease, box-shadow .15s ease;
        }

        .product-card:hover {
            transform: translateY(-2px);
            box-shadow: 0 14px 34px rgba(38, 42, 53, .09);
        }

        .product-image {
            height: 190px;
            background: #ebe6dc;
            display: flex;
            align-items: center;
            justify-content: center;
            color: #aaa69b;
            overflow: hidden;
        }

        .product-image img {
            width: 100%;
            height: 100%;
            object-fit: cover;
        }

        .product-content {
            padding: 18px;
        }

        .product-name {
            min-height: 24px;
            margin: 0;
            font-size: 17px;
            font-weight: 800;
        }

        .inline-edit {
            border-radius: 8px;
            cursor: text;
        }

        .inline-edit:hover {
            background: #faf8f4;
            box-shadow: 0 0 0 6px #faf8f4;
        }

        .inline-edit-input,
        .inline-price-input {
            min-height: 38px;
            border: 1px solid #c75a50;
            border-radius: 8px;
            font-size: 14px;
            padding: 6px 9px;
            outline: none;
            box-shadow: 0 0 0 3px rgba(183, 58, 47, .10);
        }

        .inline-edit-input {
            width: 100%;
            font-weight: 800;
        }

        .inline-price-input {
            width: 90px;
            text-align: right;
            font-weight: 900;
        }

        .inline-actions {
            display: flex;
            gap: 4px;
            margin-top: 6px;
        }

        .inline-action {
            width: 32px;
            height: 32px;
            border: 1px solid #ddd8cd;
            border-radius: 8px;
            background: #fff;
            color: #68675f;
            display: inline-flex;
            align-items: center;
            justify-content: center;
        }

        .inline-action.save {
            color: #277b54;
        }

        .inline-action.cancel {
            color: #a33a31;
        }

        .quick-edit-error {
            display: none;
            margin-top: 6px;
            color: #a33a31;
            font-size: 12px;
            font-weight: 700;
        }

        .product-category {
            color: var(--gold-fish-muted);
            font-size: 13px;
        }

        .product-price {
            color: var(--gold-fish-red);
            font-size: 19px;
            font-weight: 900;
        }

        .status-badge {
            display: inline-flex;
            align-items: center;
            gap: 7px;
            border-radius: 999px;
            background: #edf7f1;
            color: #277b54;
            font-size: 12px;
            font-weight: 800;
            padding: 7px 10px;
        }

        .status-badge.unavailable {
            background: #efefec;
            color: #77766f;
        }

        .status-dot {
            width: 8px;
            height: 8px;
            border-radius: 50%;
            background: #3ba272;
        }

        .status-badge.unavailable .status-dot {
            background: #9a9a94;
        }

        .card-actions {
            border-top: 1px solid var(--gold-fish-border);
            padding: 12px 18px;
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 8px;
        }

        .action-button {
            min-height: 40px;
            border: 1px solid #ddd8cd;
            border-radius: 9px;
            background: #fff;
            color: #68675f;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: 6px;
            text-decoration: none;
            font-size: 13px;
            font-weight: 800;
        }

        .action-button:hover {
            background: #f7f5ef;
            color: var(--gold-fish-dark);
        }

        .action-button.delete {
            color: #a33a31;
        }

        .empty-state {
            border: 1px solid var(--gold-fish-border);
            border-radius: 18px;
            background: #fff;
            padding: 64px 20px;
            text-align: center;
            color: var(--gold-fish-muted);
        }

        .empty-state i {
            display: block;
            font-size: 38px;
            color: #bbb7aa;
            margin-bottom: 10px;
        }

        @media (max-width: 575.98px) {
            .topbar {
                height: 64px;
            }

            .page-title {
                font-size: 23px;
            }

            .header-actions {
                width: 100%;
            }

            .header-actions a {
                width: 100%;
            }
        }
    </style>
    <link href="../assets/css/golden-fish-brand.css" rel="stylesheet">
    <link rel="stylesheet" href="<?php echo escape(project_url('theme.css') . '?v=4'); ?>">
    <link rel="icon" type="image/png" href="<?php echo htmlspecialchars(project_url('ProdManage&odering/assets/brand/golden-fish-favicon.png'), ENT_QUOTES, 'UTF-8'); ?>">
</head>
<body>
    <div class="home-app">
        <?php require __DIR__ . '/../../Golden Fish POS system/includes/app_sidebar.php'; ?>
        <main class="home-main product-main">
        <?php if (($_GET['deleted'] ?? '') === '1'): ?>
            <div class="alert alert-success d-flex align-items-center gap-2" role="alert">
                <i class="bi bi-check-circle-fill"></i>
                <span>Product deleted successfully.</span>
            </div>
        <?php endif; ?>

        <header class="home-header">
            <div>
                <h1>Product Management</h1>
                <p class="note mb-0">Manage products available in the Golden Fish menu.</p>
            </div>
            <div class="header-actions d-flex align-items-center gap-2">
                <a href="add.php" class="btn btn-fish-primary px-4 d-inline-flex align-items-center justify-content-center gap-2">
                    <i class="bi bi-plus-lg"></i>
                    Add Product
                </a>
            </div>
        </header>

        <form action="list.php" method="GET" class="filter-card mb-4">
            <div class="row g-2 align-items-center">
                <div class="col-lg-10">
                    <div class="search-wrap">
                        <i class="bi bi-search"></i>
                        <input
                            type="search"
                            class="form-control"
                            name="search"
                            value="<?php echo escapeOutput($search); ?>"
                            placeholder="Search Product"
                        >
                    </div>
                    <input type="hidden" name="category" value="<?php echo escapeOutput($category); ?>">
                    <input type="hidden" name="status" value="<?php echo escapeOutput($status); ?>">
                </div>
                <div class="col-lg-2">
                    <button type="button" class="btn alt product-filter-toggle w-100" id="product-filter-toggle"
                            aria-expanded="<?php echo $filtersOpen ? 'true' : 'false'; ?>"
                            aria-controls="product-filter-panel">
                        <i class="bi bi-sliders"></i>
                        <span class="ms-1">Filters</span>
                    </button>
                </div>
            </div>
        </form>

        <?php if (empty($products)): ?>
            <div class="empty-state">
                <i class="bi bi-box-seam"></i>
                <h2 class="h5 fw-bold">No products found</h2>
                <p class="mb-0">Try changing the search or filter options.</p>
            </div>
        <?php else: ?>
            <div class="row g-4">
                <?php foreach ($products as $product): ?>
                    <?php
                    $imagePath = trim((string) ($product['image_path'] ?? ''));
                    $isAvailable = $product['status'] === 'Available';
                    $safeProductName = escapeOutput((string) $product['product_name']);
                    ?>
                    <div class="col-sm-6 col-lg-4">
                        <article class="product-card">
                            <div class="product-image">
                                <?php if ($imagePath !== ''): ?>
                                    <img
                                        src="../<?php echo escapeOutput($imagePath); ?>"
                                        alt="<?php echo $safeProductName; ?>"
                                    >
                                <?php else: ?>
                                    <i class="bi bi-image fs-1"></i>
                                <?php endif; ?>
                            </div>

                            <div class="product-content">
                                <h2
                                    class="product-name inline-edit"
                                    data-inline-field="product_name"
                                    data-product-id="<?php echo (int) $product['product_id']; ?>"
                                    title="Double-click to edit"
                                ><?php echo $safeProductName; ?></h2>
                                <div class="product-category">
                                    <?php echo escapeOutput((string) $product['category']); ?>
                                </div>

                                <div class="d-flex align-items-center justify-content-between mt-3">
                                    <div
                                        class="product-price inline-edit"
                                        data-inline-field="price"
                                        data-product-id="<?php echo (int) $product['product_id']; ?>"
                                        title="Double-click to edit"
                                    >
                                        RM <?php echo number_format((float) $product['price'], 2); ?>
                                    </div>

                                    <div class="status-badge <?php echo $isAvailable ? '' : 'unavailable'; ?>">
                                        <span class="status-dot"></span>
                                        <?php echo escapeOutput((string) $product['status']); ?>
                                    </div>
                                </div>
                            </div>

                            <div class="card-actions">
                                <a
                                    href="edit.php?product_id=<?php echo (int) $product['product_id']; ?>"
                                    class="action-button"
                                >
                                    <i class="bi bi-pencil-square"></i>
                                    Edit
                                </a>
                                <a
                                    href="delete.php?product_id=<?php echo (int) $product['product_id']; ?>"
                                    class="action-button delete"
                                >
                                    <i class="bi bi-trash3"></i>
                                    Delete
                                </a>
                            </div>
                        </article>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
        </main>

        <button class="product-filter-backdrop<?php echo $filtersOpen ? ' is-open' : ''; ?>" id="product-filter-backdrop"
                type="button" aria-label="Close product filters" tabindex="-1"></button>
        <aside class="product-filter-panel<?php echo $filtersOpen ? ' is-open' : ''; ?>" id="product-filter-panel"
               aria-label="Product filters" aria-hidden="<?php echo $filtersOpen ? 'false' : 'true'; ?>">
            <div class="product-filter-heading">
                <div>
                    <h2>Product Filters</h2>
                    <p class="note">Narrow products by category and availability.</p>
                </div>
                <button class="btn ghost product-filter-close" id="product-filter-close" type="button" aria-label="Close filters">
                    <i class="bi bi-x-lg"></i>
                </button>
            </div>
            <form action="list.php" method="GET">
                <input type="hidden" name="search" value="<?php echo escapeOutput($search); ?>">
                <label class="f" for="filter-category">Category</label>
                <select class="form-select" id="filter-category" name="category">
                    <option value="">All Categories</option>
                    <?php foreach (['Milk Tea', 'Waffle', 'Popcorn', 'Other'] as $categoryOption): ?>
                        <option value="<?php echo escapeOutput($categoryOption); ?>" <?php echo $category === $categoryOption ? 'selected' : ''; ?>>
                            <?php echo escapeOutput($categoryOption); ?>
                        </option>
                    <?php endforeach; ?>
                </select>
                <label class="f" for="filter-status">Availability</label>
                <select class="form-select" id="filter-status" name="status">
                    <option value="">All Statuses</option>
                    <option value="Available" <?php echo $status === 'Available' ? 'selected' : ''; ?>>Available</option>
                    <option value="Unavailable" <?php echo $status === 'Unavailable' ? 'selected' : ''; ?>>Unavailable</option>
                </select>
                <button class="btn w-100 mt-4" type="submit">Apply Filters</button>
                <a class="btn ghost w-100 mt-2 product-filter-reset" href="<?php echo escapeOutput($clearFiltersUrl); ?>">Clear Filters</a>
            </form>
        </aside>
    </div>

    <script>
        const filterToggle = document.getElementById('product-filter-toggle');
        const filterPanel = document.getElementById('product-filter-panel');
        const filterBackdrop = document.getElementById('product-filter-backdrop');
        const filterClose = document.getElementById('product-filter-close');

        function setProductFilterOpen(isOpen) {
            filterPanel.classList.toggle('is-open', isOpen);
            filterBackdrop.classList.toggle('is-open', isOpen);
            filterPanel.setAttribute('aria-hidden', String(!isOpen));
            filterToggle.setAttribute('aria-expanded', String(isOpen));
            if (isOpen) {
                window.requestAnimationFrame(function () {
                    document.getElementById('filter-category').focus();
                });
            } else {
                filterToggle.focus();
            }
        }

        filterToggle.addEventListener('click', function () {
            setProductFilterOpen(filterToggle.getAttribute('aria-expanded') !== 'true');
        });
        filterClose.addEventListener('click', function () {
            setProductFilterOpen(false);
        });
        filterBackdrop.addEventListener('click', function () {
            setProductFilterOpen(false);
        });
        document.addEventListener('keydown', function (event) {
            if (event.key === 'Escape' && filterToggle.getAttribute('aria-expanded') === 'true') {
                setProductFilterOpen(false);
            }
        });
        if (filterToggle.getAttribute('aria-expanded') === 'true') {
            window.requestAnimationFrame(function () {
                document.getElementById('filter-category').focus();
            });
        }

        const csrfToken = <?php echo json_encode(csrf_token(), JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT); ?>;

        function createQuickEditor(element) {
            if (element.querySelector('input')) {
                return;
            }

            const field = element.dataset.inlineField;
            const productId = element.dataset.productId;
            const originalHtml = element.innerHTML;
            const originalText = element.textContent.replace(/^RM\s*/, '').trim();
            element.removeAttribute('title');

            let input;

            if (field === 'price') {
                input = document.createElement('input');
                input.type = 'number';
                input.min = '0';
                input.step = '0.01';
                input.className = 'inline-price-input';
                input.value = originalText;
            } else {
                input = document.createElement('input');
                input.type = 'text';
                input.maxLength = 100;
                input.className = 'inline-edit-input';
                input.value = originalText;
            }

            const actions = document.createElement('div');
            actions.className = 'inline-actions';

            const saveButton = document.createElement('button');
            saveButton.type = 'button';
            saveButton.className = 'inline-action save';
            saveButton.title = 'Save';
            saveButton.innerHTML = '<i class="bi bi-check-lg"></i>';

            const cancelButton = document.createElement('button');
            cancelButton.type = 'button';
            cancelButton.className = 'inline-action cancel';
            cancelButton.title = 'Cancel';
            cancelButton.innerHTML = '<i class="bi bi-x-lg"></i>';

            const errorMessage = document.createElement('div');
            errorMessage.className = 'quick-edit-error';

            actions.appendChild(saveButton);
            actions.appendChild(cancelButton);

            element.innerHTML = '';
            element.appendChild(input);
            element.appendChild(actions);
            element.appendChild(errorMessage);
            input.focus();
            input.select();

            cancelButton.addEventListener('click', function () {
                element.innerHTML = originalHtml;
                element.setAttribute('title', 'Double-click to edit');
            });

            saveButton.addEventListener('click', async function () {
                const value = input.value.trim();

                if (field === 'product_name' && value === '') {
                    errorMessage.textContent = 'Please enter a product name.';
                    errorMessage.style.display = 'block';
                    return;
                }

                if (field === 'price' && (value === '' || Number(value) < 0)) {
                    errorMessage.textContent = 'Please enter a valid price.';
                    errorMessage.style.display = 'block';
                    return;
                }

                saveButton.disabled = true;
                cancelButton.disabled = true;

                try {
                    const formData = new FormData();
                    formData.append('csrf_token', csrfToken);
                    formData.append('product_id', productId);
                    formData.append('field', field);
                    formData.append('value', value);

                    const response = await fetch('quick_update.php', {
                        method: 'POST',
                        body: formData
                    });
                    const result = await response.json();

                    if (!response.ok || !result.success) {
                        throw new Error(result.message || 'Unable to update the product.');
                    }

                    if (field === 'price') {
                        element.innerHTML = 'RM ' + Number(result.value).toFixed(2);
                    } else {
                        element.textContent = result.value;
                    }

                    element.setAttribute('title', 'Double-click to edit');
                } catch (error) {
                    errorMessage.textContent = error.message;
                    errorMessage.style.display = 'block';
                    saveButton.disabled = false;
                    cancelButton.disabled = false;
                }
            });

            input.addEventListener('keydown', function (event) {
                if (event.key === 'Enter') {
                    event.preventDefault();
                    saveButton.click();
                }

                if (event.key === 'Escape') {
                    cancelButton.click();
                }
            });
        }

        document.querySelectorAll('.inline-edit').forEach(function (element) {
            element.addEventListener('dblclick', function () {
                createQuickEditor(element);
            });

            element.addEventListener('click', function () {
                if (window.matchMedia('(max-width: 991.98px)').matches) {
                    createQuickEditor(element);
                }
            });
        });
    </script>
</body>
</html>
