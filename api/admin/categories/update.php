<?php
include "../../../config/database.php";
include "../../../helpers/functions.php";

$admin = validateAdminToken($conn);

if (empty($_POST['id']) || empty($_POST['name'])) {
    sendResponse(400, t('all_fields_required'));
}

$stmt = $conn->prepare("SELECT image_url FROM categories WHERE id=?");
$stmt->execute([$_POST['id']]);
$current_image_path = $stmt->fetchColumn();

// fetchColumn() returns false when the row is missing (NULL when the image is just empty)
if ($current_image_path === false) {
    sendResponse(404, t('category_not_found'));
}

$image_path = null;

if (isset($_FILES['image']) && $_FILES['image']['error'] === 0) {
    $upload_dir = "../../../uploads/";
    if (!is_dir($upload_dir)) mkdir($upload_dir, 0777, true);
    $ext = strtolower(pathinfo($_FILES['image']['name'], PATHINFO_EXTENSION));
    $allowed = ['jpg', 'jpeg', 'png', 'webp'];
    if (!in_array($ext, $allowed)) {
        sendResponse(400, t('invalid_image_type'));
    }
    $hash = hash_file('sha256', $_FILES['image']['tmp_name']);
    $existing = glob($upload_dir . $hash . '.webp');
    if ($existing && count($existing) > 0) {
        $image_path = 'uploads/' . basename($existing[0]);
    } else {
        $image_path = saveImageAsWebp($_FILES['image']['tmp_name'], $upload_dir, $hash);
        if (!$image_path) {
            sendResponse(500, t('image_upload_failed'));
        }
    }
} else {
    $image_path = $current_image_path;
}

$category_id = intval($_POST['id']);
$name        = trim($_POST['name']);
$name_ar     = isset($_POST['name_ar']) ? trim($_POST['name_ar']) : $name; // fallback to EN

$check = $conn->prepare("SELECT id FROM categories WHERE id = ? LIMIT 1");
$check->execute([$category_id]);

if (!$check->fetch(PDO::FETCH_ASSOC)) {
    sendResponse(404, t('category_not_found'));
}

try {
    $stmt = $conn->prepare("UPDATE categories SET `name` = ?, image_url = ? WHERE id = ?");
    $stmt->execute([$name, $image_path, $category_id]);

    if ($current_image_path && $current_image_path !== $image_path && !isImageUsed($conn, $current_image_path)) {
        $fullPath = "../../../" . $current_image_path;
        if (file_exists($fullPath)) {
            unlink($fullPath);
        }
    }

    // Sync Arabic translation
    upsertCategoryTranslation($conn, $category_id, $name_ar);

    sendResponse(200, t('category_updated'), [
        "id"        => $category_id,
        "name"      => $name,
        "name_ar"   => $name_ar,
        "image_url" => $image_path
    ]);
} catch (Exception $e) {
    sendResponse(500, t('category_update_failed'));
}
