<?php
include "../../../config/database.php";
include "../../../helpers/functions.php";

$admin = validateAdminToken($conn);
$lang = getRequestedLang();

if (!isset($_GET['id']) || !is_numeric($_GET['id'])) {
    sendResponse(400, t('invalid_input'));
}

$order_id = (int)$_GET['id'];
$data = json_decode(file_get_contents("php://input"), true);

if (empty($data['status']) || !is_string($data['status'])) {
    sendResponse(400, t('all_fields_required'));
}

$status = $data['status'];
$valid_statuses = ['pending', 'confirmed', 'shipped', 'delivered', 'cancelled'];

if (!in_array($status, $valid_statuses, true)) {
    sendResponse(400, t('invalid_order_status'));
}

try {
    $conn->beginTransaction();

    $orderStmt = $conn->prepare("
        SELECT user_id, status
        FROM orders
        WHERE id = ?
        FOR UPDATE
    ");
    $orderStmt->execute([$order_id]);
    $orderData = $orderStmt->fetch(PDO::FETCH_ASSOC);

    if (!$orderData) {
        $conn->rollBack();
        sendResponse(404, t('order_not_found'));
    }

    $currentStatus = $orderData['status'];
    $changed       = $currentStatus !== $status;

    if ($changed) {
        // A cancelled order has already had its stock returned, so it cannot be revived,
        // and an order that was already delivered cannot be cancelled.
        if ($currentStatus === 'cancelled' || ($status === 'cancelled' && $currentStatus === 'delivered')) {
            $conn->rollBack();
            sendResponse(400, t('invalid_order_status'));
        }

        // Cancelling (like the customer-side cancel) puts the reserved stock back
        if ($status === 'cancelled') {
            $itemsStmt = $conn->prepare("SELECT product_id, quantity FROM order_items WHERE order_id = ?");
            $itemsStmt->execute([$order_id]);

            $restoreStock = $conn->prepare("UPDATE products SET stock = stock + ? WHERE id = ?");
            foreach ($itemsStmt->fetchAll(PDO::FETCH_ASSOC) as $item) {
                $restoreStock->execute([$item['quantity'], $item['product_id']]);
            }
        }

        $updateStmt = $conn->prepare("UPDATE orders SET status = ? WHERE id = ?");
        $updateStmt->execute([$status, $order_id]);
    }

    $conn->commit();

    // Only notify the customer when something actually changed
    if ($changed) {
        try {
            require_once "../../../helpers/FCMService.php";
            $fcm = new FCMService($conn);

            $fcm->sendNotification(
                [
                    'i18n' => [
                        'lang'      => 'auto',
                        'title_key' => 'notif_order_status_updated_title',
                        'body_key'  => 'notif_order_status_updated_body',
                        'args'      => ['order_id' => (int)$order_id, 'status_key' => $status],
                    ],
                    'data' => [
                        'type'   => 'ORDER',
                        'route'  => '/order/' . $order_id,
                        'entity' => ['type' => 'ORDER', 'id' => $order_id],
                        'extra'  => ['status' => $status],
                    ],
                ],
                ['type' => 'single', 'user_ids' => [$orderData['user_id']]]
            );
        } catch (\Throwable $e) {
            error_log("[FCM ERROR] " . $e->getMessage());
        }
    }

    sendResponse(200, t('order_status_updated'), [
        "order_id" => $order_id,
        "status"   => $status,
        "status_label" => t($status, $lang)
    ]);

} catch (Exception $e) {
    if ($conn->inTransaction()) {
        $conn->rollBack();
    }
    sendResponse(500, t('database_error'));
}
