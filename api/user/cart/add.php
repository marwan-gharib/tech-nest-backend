<?php
include "../../../config/database.php";
include "../../../helpers/functions.php";

$user = validateToken($conn);
$lang = getRequestedLang();

$data = json_decode(file_get_contents("php://input"), true);

$productId = filter_var($data['product_id'] ?? null, FILTER_VALIDATE_INT);
$quantity  = filter_var($data['quantity'] ?? null, FILTER_VALIDATE_INT);

if ($productId === false || $productId < 1) {
    sendResponse(400, t('invalid_id'));
}

// Whole numbers only: 0.5 used to pass the numeric check and then be cast to 0
if ($quantity === false || $quantity < 1) {
    sendResponse(400, t('quantity_invalid'));
}

$name_col      = ($lang === 'ar') ? "COALESCE(pt.name, p.name)" : "p.name";
$desc_col      = ($lang === 'ar') ? "COALESCE(pt.description, p.description)" : "p.description";
$cat_name_col  = ($lang === 'ar') ? "COALESCE(ct.name, c.name)" : "c.name";

$productStmt = $conn->prepare(
    "SELECT
        p.*,
        $name_col               AS name,
        $desc_col               AS description,
        c.name                  AS category_name_en,
        $cat_name_col           AS category_name,
        c.image_url             AS category_image
     FROM products p
     LEFT JOIN products_translations   pt ON pt.product_id  = p.id
     LEFT JOIN categories              c  ON c.id            = p.category_id
     LEFT JOIN categories_translations ct ON ct.category_id = c.id
     WHERE p.id = ?
     LIMIT 1"
);
$productStmt->execute([$productId]);
$product = $productStmt->fetch(PDO::FETCH_ASSOC);

if (!$product) {
    sendResponse(404, t('product_not_found'));
}

// Format: nest category
$product['category'] = [
    "id"        => $product['category_id'],
    "name"      => $product['category_name'],
    "image_url" => $product['category_image']
];
unset($product['category_name'], $product['category_name_en'], $product['category_image']);

$cartStmt = $conn->prepare(
    "SELECT id, quantity FROM cart WHERE user_id = ? AND product_id = ? LIMIT 1"
);
$cartStmt->execute([$user['id'], $productId]);
$existing = $cartStmt->fetch(PDO::FETCH_ASSOC);

$requestedQty = $quantity;
$totalQty     = $requestedQty;

if ($totalQty > (int)$product['stock']) {
    sendResponse(400, t('only_items_available', null, ['count' => (int)$product['stock']]));
}

if ($existing) {
    $update = $conn->prepare("UPDATE cart SET quantity = ? WHERE id = ?");
    $update->execute([$totalQty, $existing['id']]);

    sendResponse(200, t('cart_updated'), [
        "id"         => $existing['id'],
        "product_id" => $productId,
        "quantity"   => $totalQty,
        "product"    => $product
    ]);
} else {
    $insert = $conn->prepare("INSERT INTO cart (user_id, product_id, quantity) VALUES (?, ?, ?)");
    $insert->execute([$user['id'], $productId, $requestedQty]);
    $cart_id = $conn->lastInsertId();

    sendResponse(201, t('cart_item_added'), [
        "id"         => $cart_id,
        "product_id" => $productId,
        "quantity"   => $requestedQty,
        "product"    => $product
    ]);
}
