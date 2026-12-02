<?php
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/product_options_helper.php';

$errors = [];
$successMessage = '';

$productId = filter_input(INPUT_GET, 'product_id', FILTER_VALIDATE_INT);

if (!$productId) {
    http_response_code(404);
    $errors[] = 'Product not found.';
    $product = null;
} else {
    $statement = $pdo->prepare(
        "SELECT product_id, product_name, category, price, description, image_path, status
         FROM products
         WHERE product_id = ?"
    );
    $statement->execute([$productId]);
    $product = $statement->fetch();

    if (!$product) {
        http_response_code(404);
        $errors[] = 'Product not found.';
    }
}

$productName = $product['product_name'] ?? '';
$category = $product['category'] ?? '';
$price = isset($product['price']) ? (string) $product['price'] : '';
$description = $product['description'] ?? '';
$status = $product['status'] ?? 'Available';
$existingImagePath = $product['image_path'] ?? null;
$optionGroupsForForm = $product ? loadProductOptionGroups($pdo, (int) $productId) : [];

if ($product && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $productName = trim($_POST['product_name'] ?? '');
    $category = trim($_POST['category'] ?? '');
    $price = trim($_POST['price'] ?? '');
    $description = trim($_POST['description'] ?? '');
    $status = trim($_POST['status'] ?? '');
    $optionGroupsForForm = is_array($_POST['product_options'] ?? null)
        ? $_POST['product_options']
        : [];
    $optionGroups = parseSubmittedProductOptions($optionGroupsForForm, $errors);

    if ($productName === '') {
        $errors[] = 'Please enter a product name.';
    }

    if ($category === '') {
        $errors[] = 'Please select a category.';
    }

    if ($price === '') {
        $errors[] = 'Please enter a product price.';
    } elseif (!is_numeric($price) || (float) $price < 0) {
        $errors[] = 'Please enter a valid price that is not negative.';
    }

    if (!in_array($status, ['Available', 'Unavailable'], true)) {
        $errors[] = 'Please select a valid status.';
    }

    $newImagePath = null;
    $uploadedImagePath = null;
    $allowedTypes = [
        'image/jpeg' => 'jpg',
        'image/png' => 'png',
        'image/webp' => 'webp'
    ];

    if (isset($_FILES['product_image']) && $_FILES['product_image']['error'] !== UPLOAD_ERR_NO_FILE) {
        $upload = $_FILES['product_image'];

        if ($upload['error'] !== UPLOAD_ERR_OK) {
            $errors[] = 'Unable to upload the product image.';
        } elseif ($upload['size'] > 2 * 1024 * 1024) {
            $errors[] = 'The product image must be 2 MB or smaller.';
        } else {
            $fileInfo = finfo_open(FILEINFO_MIME_TYPE);
            $mimeType = finfo_file($fileInfo, $upload['tmp_name']);
            finfo_close($fileInfo);

            if (!isset($allowedTypes[$mimeType])) {
                $errors[] = 'Please upload a JPG, PNG, or WEBP image.';
            }
        }
    }

    if (empty($errors)) {
        try {
            $imagePathForDatabase = $existingImagePath;

            if (isset($upload) && $upload['error'] === UPLOAD_ERR_OK) {
                $extension = $allowedTypes[$mimeType];
                $fileName = 'product_' . bin2hex(random_bytes(8)) . '.' . $extension;
                $uploadDirectory = __DIR__ . '/../assets/uploads/products/';
                $newImagePath = 'assets/uploads/products/' . $fileName;
                $uploadedImagePath = $uploadDirectory . $fileName;

                if (!move_uploaded_file($upload['tmp_name'], $uploadedImagePath)) {
                    throw new RuntimeException('Unable to move the uploaded image.');
                }

                $imagePathForDatabase = $newImagePath;
            }

            $pdo->beginTransaction();
            $updateStatement = $pdo->prepare(
                "UPDATE products
                 SET product_name = ?, category = ?, price = ?, description = ?, image_path = ?, status = ?
                 WHERE product_id = ?"
            );
            $updateStatement->execute([
                $productName,
                $category,
                $price,
                $description,
                $imagePathForDatabase,
                $status,
                $productId
            ]);

            saveProductOptionGroups($pdo, (int) $productId, $optionGroups);
            $pdo->commit();

            if ($newImagePath !== null && $existingImagePath) {
                $oldImageFile = __DIR__ . '/../' . $existingImagePath;
                if (is_file($oldImageFile)) {
                    unlink($oldImageFile);
                }
            }

            $existingImagePath = $imagePathForDatabase;
            $successMessage = 'Product updated successfully.';
            $optionGroupsForForm = loadProductOptionGroups($pdo, (int) $productId);
        } catch (PDOException $error) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            if ($uploadedImagePath !== null && file_exists($uploadedImagePath)) {
                unlink($uploadedImagePath);
            }
            $errors[] = 'Unable to update the product. Please try again.';
        } catch (RuntimeException $error) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            if ($uploadedImagePath !== null && file_exists($uploadedImagePath)) {
                unlink($uploadedImagePath);
            }
            $errors[] = 'Unable to upload the product image. Please try again.';
        }
    }
}

function escapeOutput(string $value): string
{
    return htmlspecialchars($value, ENT_QUOTES, 'UTF-8');
}

$previewImagePath = $existingImagePath ? '../' . $existingImagePath : '';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Edit Product | Golden Fish F&amp;B POS</title>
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

        .back-link {
            color: #68675f;
            text-decoration: none;
            font-weight: 700;
            font-size: 14px;
        }

        .back-link:hover {
            color: var(--gold-fish-red);
        }

        .page-title {
            font-size: 28px;
            font-weight: 800;
            letter-spacing: -.5px;
        }

        .page-subtitle,
        .preview-category,
        .preview-description {
            color: var(--gold-fish-muted);
            font-size: 14px;
        }

        .product-card {
            border: 1px solid var(--gold-fish-border);
            border-radius: 18px;
            background: #fff;
            overflow: hidden;
            box-shadow: 0 10px 30px rgba(38, 42, 53, .05);
        }

        .section-header {
            padding: 22px 24px 18px;
            border-bottom: 1px solid var(--gold-fish-border);
        }

        .section-title {
            font-size: 12px;
            font-weight: 800;
            letter-spacing: 1.2px;
            color: #8a897f;
        }

        .form-label {
            font-size: 13px;
            font-weight: 800;
            margin-bottom: 8px;
        }

        .form-control,
        .form-select {
            min-height: 48px;
            border: 1px solid #ddd8cd;
            border-radius: 10px;
            font-size: 14px;
        }

        textarea.form-control {
            min-height: 112px;
        }

        .form-control:focus,
        .form-select:focus {
            border-color: #c75a50;
            box-shadow: 0 0 0 3px rgba(183, 58, 47, .10);
        }

        .price-prefix {
            position: relative;
        }

        .price-prefix span {
            position: absolute;
            left: 14px;
            top: 50%;
            transform: translateY(-50%);
            color: #77766f;
            font-size: 13px;
            font-weight: 800;
            z-index: 2;
        }

        .price-prefix input {
            padding-left: 43px;
        }

        .upload-zone {
            min-height: 190px;
            border: 1.5px dashed #cbc4b6;
            border-radius: 12px;
            background: #fcfbf8;
            display: flex;
            flex-direction: column;
            align-items: center;
            justify-content: center;
            text-align: center;
            cursor: pointer;
        }

        .upload-zone:hover {
            border-color: var(--gold-fish-red);
            background: #fffaf7;
        }

        .upload-zone i {
            font-size: 30px;
            color: var(--gold-fish-red);
        }

        .upload-zone strong {
            margin-top: 10px;
            font-size: 14px;
        }

        .upload-zone small {
            color: var(--gold-fish-muted);
            margin-top: 5px;
        }

        #product_image {
            position: absolute;
            width: 1px;
            height: 1px;
            overflow: hidden;
            opacity: 0;
        }

        .status-box {
            min-height: 58px;
            border: 1px solid #ddd8cd;
            border-radius: 10px;
            display: flex;
            align-items: center;
            justify-content: space-between;
            padding: 12px 14px;
        }

        .status-label {
            display: flex;
            align-items: center;
            gap: 8px;
            font-size: 14px;
            font-weight: 800;
        }

        .status-dot {
            width: 9px;
            height: 9px;
            border-radius: 50%;
            background: #3ba272;
            box-shadow: 0 0 0 3px rgba(59, 162, 114, .12);
        }

        .status-dot.unavailable {
            background: #9a9a94;
            box-shadow: 0 0 0 3px rgba(154, 154, 148, .12);
        }

        .preview-panel {
            background: var(--gold-fish-cream);
            border-left: 1px solid var(--gold-fish-border);
        }

        .preview-wrap {
            max-width: 270px;
            margin: 0 auto;
        }

        .preview-image {
            width: 100%;
            height: 230px;
            border-radius: 14px;
            background: #ebe6dc;
            overflow: hidden;
            display: flex;
            align-items: center;
            justify-content: center;
            color: #aaa69b;
        }

        .preview-image img {
            width: 100%;
            height: 100%;
            object-fit: cover;
        }

        .preview-name {
            min-height: 24px;
            font-size: 18px;
            font-weight: 800;
            margin-top: 16px;
        }

        .preview-description {
            min-height: 40px;
            margin-top: 8px;
        }

        .preview-price {
            font-size: 20px;
            font-weight: 900;
            color: var(--gold-fish-red);
        }

        .preview-status {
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

        .preview-status.unavailable {
            background: #efefec;
            color: #77766f;
        }

        .btn-fish-primary {
            background: var(--gold-fish-red);
            border: 1px solid var(--gold-fish-red);
            color: #fff;
            min-height: 46px;
            border-radius: 10px;
            font-weight: 800;
            padding-inline: 22px;
        }

        .btn-fish-primary:hover {
            background: #9f3027;
            border-color: #9f3027;
            color: #fff;
        }

        .btn-fish-secondary {
            min-height: 46px;
            border: 1px solid #ddd8cd;
            border-radius: 10px;
            color: #68675f;
            font-weight: 800;
            padding-inline: 22px;
        }

        .btn-fish-secondary:hover {
            background: #f7f5ef;
            color: var(--gold-fish-dark);
        }

        @media (max-width: 991.98px) {
            .preview-panel {
                border-left: 0;
                border-top: 1px solid var(--gold-fish-border);
            }
        }

        @media (max-width: 575.98px) {
            .topbar {
                height: 64px;
            }

            .page-title {
                font-size: 23px;
            }
        }
    </style>
    <link href="../assets/css/golden-fish-brand.css" rel="stylesheet">
</head>
<body>
    <header class="topbar d-flex align-items-center">
        <div class="container-fluid px-4 px-lg-5 d-flex align-items-center justify-content-between">
            <div class="d-flex align-items-center gap-3">
                <img src="../assets/brand/golden-fish-logo.png" alt="Golden Fish" class="brand-logo">
                <div class="brand-name">F&amp;B POS</div>
            </div>
        </div>
    </header>

    <main class="container page-shell py-4 py-lg-5">
        <a href="list.php" class="back-link d-inline-flex align-items-center gap-2 mb-3">
            <i class="bi bi-arrow-left"></i>
            Back to Product Management
        </a>

        <div class="d-flex align-items-end justify-content-between mb-4">
            <div>
                <h1 class="page-title mb-1">Edit Product</h1>
                <p class="page-subtitle mb-0">Update this product in the Golden Fish menu.</p>
            </div>
        </div>

        <?php if (!empty($successMessage)): ?>
            <div class="alert alert-success d-flex align-items-center gap-2" role="alert">
                <i class="bi bi-check-circle-fill"></i>
                <span><?php echo escapeOutput($successMessage); ?></span>
            </div>
        <?php endif; ?>

        <?php if (!empty($errors)): ?>
            <div class="alert alert-danger" role="alert">
                <ul class="mb-0">
                    <?php foreach ($errors as $error): ?>
                        <li><?php echo escapeOutput($error); ?></li>
                    <?php endforeach; ?>
                </ul>
            </div>
        <?php endif; ?>

        <?php if ($product): ?>
            <form action="edit.php?product_id=<?php echo (int) $productId; ?>" method="POST" enctype="multipart/form-data">
                <div class="product-card">
                    <div class="row g-0">
                        <div class="col-lg-7">
                            <div class="section-header">
                                <span class="section-title">PRODUCT INFORMATION</span>
                            </div>

                            <div class="p-4">
                                <div class="mb-4">
                                    <label for="product_name" class="form-label">Product Name</label>
                                    <input
                                        type="text"
                                        class="form-control"
                                        id="product_name"
                                        name="product_name"
                                        value="<?php echo escapeOutput((string) $productName); ?>"
                                    >
                                </div>

                                <div class="row">
                                    <div class="col-md-6 mb-4">
                                        <label for="category" class="form-label">Category</label>
                                        <select class="form-select" id="category" name="category">
                                            <option value="">Select a category</option>
                                            <?php foreach (['Milk Tea', 'Waffle', 'Popcorn', 'Other'] as $categoryOption): ?>
                                                <option value="<?php echo escapeOutput($categoryOption); ?>" <?php echo $category === $categoryOption ? 'selected' : ''; ?>>
                                                    <?php echo escapeOutput($categoryOption); ?>
                                                </option>
                                            <?php endforeach; ?>
                                        </select>
                                    </div>

                                    <div class="col-md-6 mb-4">
                                        <label for="price" class="form-label">Price</label>
                                        <div class="price-prefix">
                                            <span>RM</span>
                                            <input
                                                type="number"
                                                class="form-control"
                                                id="price"
                                                name="price"
                                                min="0"
                                                step="0.01"
                                                value="<?php echo escapeOutput((string) $price); ?>"
                                            >
                                        </div>
                                    </div>
                                </div>

                                <div class="mb-4">
                                    <label for="description" class="form-label">Description</label>
                                    <textarea
                                        class="form-control"
                                        id="description"
                                        name="description"
                                        rows="4"
                                    ><?php echo escapeOutput((string) $description); ?></textarea>
                                </div>

                                <?php echo renderProductOptionsEditor($optionGroupsForForm); ?>

                                <div class="mb-4">
                                    <label class="form-label" for="product_image">Product Image</label>
                                    <label class="upload-zone w-100" for="product_image" id="upload_zone">
                                        <i class="bi bi-camera" id="upload_icon"></i>
                                        <strong id="upload_title">Change Product Image</strong>
                                        <small id="upload_details">JPG / PNG / WEBP · Maximum 2 MB</small>
                                    </label>
                                    <input
                                        type="file"
                                        id="product_image"
                                        name="product_image"
                                        accept=".jpg,.jpeg,.png,.webp,image/jpeg,image/png,image/webp"
                                    >
                                </div>

                                <div class="mb-2">
                                    <label class="form-label" for="status_toggle">Status</label>
                                    <div class="status-box">
                                        <div class="status-label">
                                            <span class="status-dot" id="status_dot"></span>
                                            <span id="status_text"><?php echo escapeOutput((string) $status); ?></span>
                                        </div>
                                        <div class="form-check form-switch m-0">
                                            <input
                                                class="form-check-input"
                                                type="checkbox"
                                                role="switch"
                                                id="status_toggle"
                                                <?php echo $status === 'Available' ? 'checked' : ''; ?>
                                            >
                                        </div>
                                    </div>
                                    <input type="hidden" id="status" name="status" value="<?php echo escapeOutput((string) $status); ?>">
                                </div>
                            </div>
                        </div>

                        <aside class="col-lg-5 preview-panel">
                            <div class="section-header">
                                <span class="section-title">PRODUCT PREVIEW</span>
                            </div>

                            <div class="p-4">
                                <div class="preview-wrap">
                                    <div class="preview-image" id="preview_image">
                                        <?php if ($previewImagePath): ?>
                                            <img src="<?php echo escapeOutput($previewImagePath); ?>" alt="Product preview">
                                        <?php else: ?>
                                            <i class="bi bi-image fs-1"></i>
                                        <?php endif; ?>
                                    </div>

                                    <div class="preview-name" id="preview_name"><?php echo escapeOutput((string) $productName); ?></div>
                                    <div class="preview-category" id="preview_category"><?php echo escapeOutput((string) $category); ?></div>
                                    <div class="preview-description" id="preview_description">
                                        <?php echo escapeOutput((string) ($description ?: 'Product description will appear here.')); ?>
                                    </div>

                                    <div class="d-flex align-items-center justify-content-between mt-3">
                                        <div class="preview-price" id="preview_price">
                                            RM <?php echo number_format((float) $price, 2); ?>
                                        </div>
                                        <div class="preview-status <?php echo $status === 'Unavailable' ? 'unavailable' : ''; ?>" id="preview_status">
                                            <span class="status-dot"></span>
                                            <span id="preview_status_text"><?php echo escapeOutput((string) $status); ?></span>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </aside>
                    </div>

                    <div class="d-flex justify-content-end gap-2 p-3 px-lg-4 border-top">
                        <a href="list.php" class="btn btn-fish-secondary">Cancel</a>
                        <button type="submit" class="btn btn-fish-primary">
                            <i class="bi bi-check-lg me-1"></i>
                            Save Changes
                        </button>
                    </div>
                </div>
            </form>
        <?php endif; ?>
    </main>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        const productNameInput = document.getElementById('product_name');
        const categoryInput = document.getElementById('category');
        const priceInput = document.getElementById('price');
        const descriptionInput = document.getElementById('description');
        const imageInput = document.getElementById('product_image');
        const statusToggle = document.getElementById('status_toggle');
        const statusInput = document.getElementById('status');

        if (productNameInput) {
            const previewName = document.getElementById('preview_name');
            const previewCategory = document.getElementById('preview_category');
            const previewPrice = document.getElementById('preview_price');
            const previewDescription = document.getElementById('preview_description');
            const previewImage = document.getElementById('preview_image');
            const previewStatus = document.getElementById('preview_status');
            const previewStatusText = document.getElementById('preview_status_text');
            const statusDot = document.getElementById('status_dot');
            const statusText = document.getElementById('status_text');
            const uploadTitle = document.getElementById('upload_title');
            const uploadDetails = document.getElementById('upload_details');
            const uploadIcon = document.getElementById('upload_icon');

            function formatPrice(value) {
                const number = Number.parseFloat(value);
                return Number.isFinite(number) ? number.toFixed(2) : '0.00';
            }

            function updateTextPreview() {
                previewName.textContent = productNameInput.value.trim() || 'Product Name';
                previewCategory.textContent = categoryInput.value || 'Category';
                previewPrice.textContent = 'RM ' + formatPrice(priceInput.value);
                previewDescription.textContent =
                    descriptionInput.value.trim() || 'Product description will appear here.';
            }

            function updateStatusPreview() {
                const isAvailable = statusToggle.checked;
                statusInput.value = isAvailable ? 'Available' : 'Unavailable';
                statusText.textContent = statusInput.value;
                previewStatusText.textContent = statusInput.value;

                statusDot.classList.toggle('unavailable', !isAvailable);
                previewStatus.classList.toggle('unavailable', !isAvailable);
            }

            productNameInput.addEventListener('input', updateTextPreview);
            categoryInput.addEventListener('change', updateTextPreview);
            priceInput.addEventListener('input', updateTextPreview);
            descriptionInput.addEventListener('input', updateTextPreview);
            statusToggle.addEventListener('change', updateStatusPreview);

            imageInput.addEventListener('change', function () {
                const file = this.files && this.files[0];

                if (!file) {
                    uploadTitle.textContent = 'Change Product Image';
                    uploadDetails.textContent = 'JPG / PNG / WEBP · Maximum 2 MB';
                    return;
                }

                previewImage.innerHTML =
                    '<img src="' + URL.createObjectURL(file) + '" alt="Selected product image">';
                uploadIcon.className = 'bi bi-check-circle';
                uploadTitle.textContent = 'Image Selected';
                uploadDetails.textContent = file.name + ' · Click to change';
            });

            updateTextPreview();
            updateStatusPreview();
        }
    </script>
</body>
</html>
