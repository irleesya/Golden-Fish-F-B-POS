<?php
require_once __DIR__ . '/../includes/bootstrap.php';
require_role($pdo, 'admin');

header('Content-Type: application/json');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode([
        'success' => false,
        'message' => 'Invalid request method.'
    ]);
    exit;
}

if (!csrf_token_is_valid()) {
    http_response_code(400);
    echo json_encode([
        'success' => false,
        'message' => 'Your form session expired. Refresh the page and try again.'
    ]);
    exit;
}

$productId = filter_input(INPUT_POST, 'product_id', FILTER_VALIDATE_INT);
$field = trim($_POST['field'] ?? '');
$value = trim($_POST['value'] ?? '');

if (!$productId) {
    http_response_code(422);
    echo json_encode([
        'success' => false,
        'message' => 'Invalid product.'
    ]);
    exit;
}

if (!in_array($field, ['product_name', 'price'], true)) {
    http_response_code(422);
    echo json_encode([
        'success' => false,
        'message' => 'This field cannot be updated here.'
    ]);
    exit;
}

if ($field === 'product_name') {
    if ($value === '') {
        http_response_code(422);
        echo json_encode([
            'success' => false,
            'message' => 'Please enter a product name.'
        ]);
        exit;
    }

    if (strlen($value) > 100) {
        http_response_code(422);
        echo json_encode([
            'success' => false,
            'message' => 'Product name must be 100 characters or fewer.'
        ]);
        exit;
    }

    $statement = $pdo->prepare(
        "UPDATE products SET product_name = ? WHERE product_id = ?"
    );
    $statement->execute([$value, $productId]);

    echo json_encode([
        'success' => true,
        'message' => 'Product name updated successfully.',
        'value' => $value
    ]);
    exit;
}

if ($value === '' || !is_numeric($value) || (float) $value < 0) {
    http_response_code(422);
    echo json_encode([
        'success' => false,
        'message' => 'Please enter a valid price that is not negative.'
    ]);
    exit;
}

$price = round((float) $value, 2);

if ($price > 99999999.99) {
    http_response_code(422);
    echo json_encode([
        'success' => false,
        'message' => 'Please enter a smaller price.'
    ]);
    exit;
}

$statement = $pdo->prepare(
    "UPDATE products SET price = ? WHERE product_id = ?"
);
$statement->execute([$price, $productId]);

echo json_encode([
    'success' => true,
    'message' => 'Product price updated successfully.',
    'value' => number_format($price, 2, '.', '')
]);
