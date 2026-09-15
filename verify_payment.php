<?php
/**
 * Mouse. - Payment Verification & Automated Telegram Squad Dispatch
 * Cryptographically verifies Razorpay signatures, protects against replay attacks (H-8),
 * enforces HMAC signed claim links (C-2), and updates order status.
 */

header('Content-Type: application/json; charset=utf-8');
require_once __DIR__ . '/config.php';

// Only allow POST requests
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['status' => 'failure', 'message' => 'Method not allowed. Use POST.']);
    exit;
}

try {
    // 1. Receive JSON payload via php://input (with fallback to $_POST)
    $rawInput = file_get_contents('php://input');
    $data = json_decode($rawInput, true);
    if (!is_array($data)) {
        $data = $_POST;
    }

    $razorpayPaymentId = trim($data['razorpay_payment_id'] ?? '');
    $razorpayOrderId   = trim($data['razorpay_order_id'] ?? '');
    $razorpaySignature = trim($data['razorpay_signature'] ?? '');
    $orderRefInput     = trim($data['order_reference'] ?? ($data['order_id'] ?? ''));

    if (empty($razorpayOrderId) || empty($razorpayPaymentId)) {
        http_response_code(400);
        echo json_encode(['status' => 'failure', 'message' => 'Missing Razorpay order or payment parameters.']);
        exit;
    }

    // 2. Cryptographic HMAC SHA256 Signature Verification (C-3: Enforced without bypass)
    if (empty($razorpaySignature)) {
        http_response_code(400);
        echo json_encode(['status' => 'failure', 'message' => 'Missing cryptographic signature parameter.']);
        exit;
    }

    $expectedSignature = hash_hmac('sha256', $razorpayOrderId . '|' . $razorpayPaymentId, RAZORPAY_KEY_SECRET);

    if (!hash_equals($expectedSignature, $razorpaySignature)) {
        http_response_code(400);
        error_log("[Payment Fraud Alert] Signature mismatch for Order ID: {$razorpayOrderId}, Payment ID: {$razorpayPaymentId}");
        echo json_encode(['status' => 'failure', 'message' => 'Cryptographic signature verification failed.']);
        exit;
    }

    $pdo = getDB();

    // 3. Fetch Order Details & Student Information (M-11: Disambiguate queries)
    $stmt = $pdo->prepare("
        SELECT o.*, u.name AS student_name, u.whatsapp_number 
        FROM orders o
        LEFT JOIN users u ON o.user_id = u.id
        WHERE o.razorpay_order_id = ?
        LIMIT 1
    ");
    $stmt->execute([$razorpayOrderId]);
    $order = $stmt->fetch();

    if (!$order && !empty($orderRefInput)) {
        $stmt = $pdo->prepare("
            SELECT o.*, u.name AS student_name, u.whatsapp_number 
            FROM orders o
            LEFT JOIN users u ON o.user_id = u.id
            WHERE o.order_reference = ?
            LIMIT 1
        ");
        $stmt->execute([$orderRefInput]);
        $order = $stmt->fetch();
    }

    if (!$order) {
        http_response_code(404);
        echo json_encode(['status' => 'failure', 'message' => 'Order not found in database.']);
        exit;
    }

    $orderReference = $order['order_reference'] ?? $orderRefInput;
    $serviceTitle   = $order['service_title'] ?? ($order['service_type'] ?? 'Academic Peer Task');

    // 4. Idempotency Guard (H-8: Prevent Replay Attacks and Double Telegram Alerts)
    if ($order['payment_status'] === 'paid') {
        // Order is already verified and paid
        loginUser((int)$order['user_id'], $order['student_name'] ?? 'Student', $order['whatsapp_number'] ?? '', true);
        $_SESSION['latest_order_ref'] = $orderReference;

        echo json_encode([
            'status'   => 'success',
            'order_id' => $orderReference,
            'redirect' => 'dashboard.php'
        ]);
        exit;
    }

    // 5. Update Database State to Paid
    $updateStmt = $pdo->prepare("
        UPDATE orders 
        SET payment_status = 'paid', 
            job_status = 'received', 
            razorpay_payment_id = ?
        WHERE id = ? AND payment_status != 'paid'
    ");
    $updateStmt->execute([$razorpayPaymentId, $order['id']]);

    // Establish persistent authenticated session for the student
    loginUser((int)$order['user_id'], $order['student_name'] ?? 'Student', $order['whatsapp_number'] ?? '', true);
    $_SESSION['latest_order_ref'] = $orderReference;

    // 6. Automated Telegram Squad Dispatch with Cryptographic HMAC Action Links (C-2)
    $cleanWhatsApp = formatWhatsAppNumber($order['whatsapp_number'] ?? '');
    $waChatLink    = "https://wa.me/{$cleanWhatsApp}";
    $formattedTime = !empty($order['deadline']) ? date('d M Y, h:i A', strtotime($order['deadline'])) : 'Standard';
    $formattedPaid = number_format((float)$order['amount'], 2);

    // Determine attachment link
    $attachmentInfo = "Sending via WhatsApp";
    if (!empty($order['file_path'])) {
        $attachmentInfo = getBaseUrl() . '/' . ltrim($order['file_path'], '/');
    }

    $safeStudent  = htmlspecialchars($order['student_name'] ?? 'Student', ENT_QUOTES, 'UTF-8');
    $safeService  = htmlspecialchars($serviceTitle, ENT_QUOTES, 'UTF-8');
    $safeRef      = htmlspecialchars($orderReference, ENT_QUOTES, 'UTF-8');

    $telegramMessage = "🚨 <b>NEW PAID TASK DISPATCH: #{$safeRef}</b>\n";
    $telegramMessage .= "👤 <b>Student:</b> " . $safeStudent . "\n";
    $telegramMessage .= "🛠 <b>Task:</b> " . $safeService . "\n";
    $telegramMessage .= "💰 <b>Paid:</b> ₹" . $formattedPaid . "\n";
    $telegramMessage .= "⏰ <b>Deadline:</b> " . $formattedTime . "\n";
    $telegramMessage .= "📱 <b>WhatsApp:</b> " . $waChatLink . "\n";
    $telegramMessage .= "📎 <b>Attachment:</b> " . $attachmentInfo . "\n";
    $telegramMessage .= "👉 <b>Assignee: Claim task and reach out immediately!</b>";

    // Cryptographically signed action links (C-2: Prevents IDOR unauthorized state mutations)
    $tokenStart = generateClaimToken($orderReference, 'start');
    $tokenDone  = generateClaimToken($orderReference, 'done');

    $claimUrlStart = getBaseUrl() . '/claim.php?action=start&ref=' . urlencode($orderReference) . '&token=' . urlencode($tokenStart);
    $claimUrlDone  = getBaseUrl() . '/claim.php?action=done&ref=' . urlencode($orderReference) . '&token=' . urlencode($tokenDone);

    // Attach signed action URL buttons for team squad
    $inlineKeyboard = [
        [
            ['text' => '🛠 Accept & Start', 'url' => $claimUrlStart],
            ['text' => '✅ Mark Done', 'url' => $claimUrlDone]
        ],
        [
            ['text' => '💬 Chat on WhatsApp', 'url' => $waChatLink]
        ]
    ];

    $telegramMsgId = sendTelegramSquadAlert($telegramMessage, $inlineKeyboard);
    if (!empty($telegramMsgId)) {
        try {
            $updateMsgStmt = $pdo->prepare("UPDATE orders SET telegram_message_id = ? WHERE order_reference = ? OR id = ?");
            $updateMsgStmt->execute([$telegramMsgId, $orderReference, $order['id']]);
        } catch (Exception $e) {
            error_log("[Telegram Message ID Save Notice] " . $e->getMessage());
        }
    }

    // 7. Return Clean Success JSON Response
    echo json_encode([
        'status'   => 'success',
        'order_id' => $orderReference,
        'redirect' => 'dashboard.php'
    ]);

} catch (Exception $e) {
    error_log("[Payment Verification Exception] " . $e->getMessage());
    http_response_code(400);
    echo json_encode([
        'status'  => 'failure',
        'message' => 'Payment verification encountered an unexpected error.'
    ]);
}

/**
 * Dispatch HTML alert message to squad group via Telegram Bot API with interactive buttons
 * Utilizes the centralized sendTelegramAlert handler with InfinityFree DNS resolution and HTML fallback.
 * Returns the Telegram message_id (int) on success, or false on failure.
 */
function sendTelegramSquadAlert(string $htmlMessage, ?array $inlineKeyboard = null): int|false {
    $markup = $inlineKeyboard !== null ? ['inline_keyboard' => $inlineKeyboard] : null;
    return sendTelegramAlert($htmlMessage, $markup);
}
