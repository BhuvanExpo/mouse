<?php
/**
 * Mouse. - Lightweight Real-Time Order Status Polling Endpoint
 * Returns current job status and delivery download link for live student tracking.
 * Production-hardened with session ownership check (H-4), query optimization (M-2),
 * and sanitized responses (M-5).
 */

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-cache, no-store, must-revalidate');
header('Pragma: no-cache');
header('Expires: 0');

require_once __DIR__ . '/config.php';

// Only allow GET requests
if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    http_response_code(405);
    echo json_encode([
        'status'  => 'error',
        'message' => 'Method not allowed. Use GET.'
    ]);
    exit;
}

$orderIdInput = trim($_GET['order_id'] ?? ($_GET['order_ref'] ?? ''));

if (empty($orderIdInput)) {
    http_response_code(400);
    echo json_encode([
        'status'  => 'error',
        'message' => 'Missing required parameter: order_id.'
    ]);
    exit;
}

// ============================================================================
// 1. SESSION OWNERSHIP VERIFICATION (H-4: Prevents IDOR Status Snooping)
// ============================================================================
$currentUser    = getCurrentUser();
$latestOrderRef = $_SESSION['latest_order_ref'] ?? '';

try {
    $pdo = getDB();

    $stmt = $pdo->prepare("
        SELECT id, user_id, order_reference, job_status, payment_status, 
               assigned_member, output_file_url, file_path, updated_at
        FROM orders
        WHERE order_reference = ?
        LIMIT 1
    ");
    $stmt->execute([$orderIdInput]);
    $order = $stmt->fetch();

    if (!$order) {
        http_response_code(404);
        echo json_encode([
            'status'  => 'error',
            'message' => 'Order not found.'
        ]);
        exit;
    }

    // Enforce ownership: must be the authenticated owner OR the active checkout session
    $isOwner = false;
    if ($currentUser && (int)$order['user_id'] === (int)$currentUser['id']) {
        $isOwner = true;
    } elseif (!empty($latestOrderRef) && ($latestOrderRef === $order['order_reference'])) {
        $isOwner = true;
    }

    if (!$isOwner) {
        http_response_code(403);
        echo json_encode([
            'status'  => 'error',
            'message' => 'Access denied: You are not authorized to track this order.'
        ]);
        exit;
    }

    // Resolve download URL securely
    $downloadUrl = null;
    if (!empty($order['output_file_url'])) {
        $downloadUrl = $order['output_file_url'];
    } elseif ($order['job_status'] === 'completed' && !empty($order['file_path'])) {
        $downloadUrl = getBaseUrl() . '/' . ltrim($order['file_path'], '/');
    }

    echo json_encode([
        'status'          => 'success',
        'order_id'        => $order['order_reference'],
        'job_status'      => $order['job_status'] ?? 'received',
        'payment_status'  => $order['payment_status'] ?? 'pending',
        'assigned_member' => $order['assigned_member'] ?? null,
        'download_url'    => $downloadUrl,
        'updated_at'      => $order['updated_at'] ?? date('Y-m-d H:i:s')
    ]);

} catch (Exception $e) {
    error_log("[Check Status Error] " . $e->getMessage());
    http_response_code(500);
    echo json_encode([
        'status'  => 'error',
        'message' => 'Unable to check order status at this moment.'
    ]);
}
