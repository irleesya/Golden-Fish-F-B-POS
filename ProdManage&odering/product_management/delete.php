<?php
require_once __DIR__ . '/../config/database.php';

$errors = [];
$successMessage = '';
$productId = filter_input(INPUT_GET, 'product_id', FILTER_VALIDATE_INT);
$product = null;

if (!$productId) {
    http_response_code(404);
    $errors[] = 'Product not found.';
} else {
    $statement = $pdo->prepare(
        "SELECT product_id, product_name, category, price, image_path, status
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

if ($product && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $confirmed = $_POST['confirm_delete'] ?? '';

    if ($confirmed !== 'yes') {
        $errors[] = 'Please confirm that you want to delete this product.';
    } else {
        try {
            $pdo->beginTransaction();

            $deleteStatement = $pdo->prepare(
                "DELETE FROM products WHERE product_id = ?"
            );
            $deleteStatement->execute([$productId]);

            if ($deleteStatement->rowCount() !== 1) {
                throw new RuntimeException('Product not found.');
            }

            $pdo->commit();

            if (!empty($product['image_path'])) {
                $imageFile = __DIR__ . '/../' . $product['image_path'];

                if (is_file($imageFile)) {
                    unlink($imageFile);
                }
            }

            header('Location: list.php?deleted=1');
            exit;
        } catch (PDOException $error) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }

            $errors[] = 'Unable to delete the product. It may be used in an existing order.';
        } catch (RuntimeException $error) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            $errors[] = 'Product not found.';
        }
    }
}

function escapeOutput(string $value): string
{
    return htmlspecialchars($value, ENT_QUOTES, 'UTF-8');
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Delete Product | Golden Fish F&amp;B POS</title>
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
            max-width: 760px;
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

        .page-subtitle {
            color: var(--gold-fish-muted);
            font-size: 14px;
        }

        .delete-card {
            border: 1px solid var(--gold-fish-border);
            border-radius: 18px;
            background: #fff;
            overflow: hidden;
            box-shadow: 0 10px 30px rgba(38, 42, 53, .05);
        }

        .warning-icon {
            width: 54px;
            height: 54px;
            border-radius: 14px;
            background: #fff1ef;
            color: #a33a31;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            font-size: 24px;
        }

        .product-summary {
            border: 1px solid var(--gold-fish-border);
            border-radius: 14px;
            background: var(--gold-fish-cream);
            padding: 16px;
        }

        .summary-image {
            width: 82px;
            height: 82px;
            border-radius: 12px;
            background: #ebe6dc;
            overflow: hidden;
            display: flex;
            align-items: center;
            justify-content: center;
            color: #aaa69b;
            flex-shrink: 0;
        }

        .summary-image img {
            width: 100%;
            height: 100%;
            object-fit: cover;
        }

        .summary-name {
            font-size: 17px;
            font-weight: 800;
        }

        .summary-meta {
            color: var(--gold-fish-muted);
            font-size: 13px;
        }

        .summary-price {
            color: var(--gold-fish-red);
            font-size: 18px;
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

        @media (max-width: 575.98px) {
            .topbar {
                height: 64px;
            }

            .page-title {
                font-size: 23px;
            }

            .summary-image {
                width: 68px;
                height: 68px;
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

        <div class="mb-4">
            <h1 class="page-title mb-1">Delete Product</h1>
            <p class="page-subtitle mb-0">Confirm whether this product should be removed from the menu.</p>
        </div>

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
            <?php
            $imagePath = trim((string) ($product['image_path'] ?? ''));
            $isAvailable = $product['status'] === 'Available';
            ?>
            <section class="delete-card">
                <div class="p-4">
                    <div class="d-flex gap-3 align-items-start mb-4">
                        <div class="warning-icon">
                            <i class="bi bi-exclamation-triangle-fill"></i>
                        </div>
                        <div>
                            <h2 class="h5 fw-bold mb-1">Delete this product?</h2>
                            <p class="text-secondary mb-0">
                                This action cannot be undone. The product and its image may be permanently removed.
                            </p>
                        </div>
                    </div>

                    <div class="product-summary d-flex align-items-center gap-3">
                        <div class="summary-image">
                            <?php if ($imagePath !== ''): ?>
                                <img src="../<?php echo escapeOutput($imagePath); ?>" alt="Product image">
                            <?php else: ?>
                                <i class="bi bi-image fs-4"></i>
                            <?php endif; ?>
                        </div>

                        <div class="flex-grow-1">
                            <div class="summary-name">
                                <?php echo escapeOutput((string) $product['product_name']); ?>
                            </div>
                            <div class="summary-meta">
                                <?php echo escapeOutput((string) $product['category']); ?>
                            </div>
                            <div class="mt-2">
                                <span class="status-badge <?php echo $isAvailable ? '' : 'unavailable'; ?>">
                                    <span class="status-dot"></span>
                                    <?php echo escapeOutput((string) $product['status']); ?>
                                </span>
                            </div>
                        </div>

                        <div class="summary-price">
                            RM <?php echo number_format((float) $product['price'], 2); ?>
                        </div>
                    </div>
                </div>

                <form
                    action="delete.php?product_id=<?php echo (int) $productId; ?>"
                    method="POST"
                    class="d-flex justify-content-end gap-2 p-3 px-lg-4 border-top"
                    onsubmit="return confirm('Delete this product permanently?');"
                >
                    <input type="hidden" name="confirm_delete" value="yes">
                    <a href="list.php" class="btn btn-fish-secondary">Cancel</a>
                    <button type="submit" class="btn btn-fish-danger">
                        <i class="bi bi-trash3 me-1"></i>
                        Delete
                    </button>
                </form>
            </section>
        <?php endif; ?>
    </main>
</body>
</html>
