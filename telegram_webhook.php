<?php
/**
 * Mouse. - Telegram Bot Webhook Receiver
 * Handles interactive inline keyboard button clicks from the squad chat:
 * - "start_{order_ref}" -> Updates job_status = 'in_progress', logs assigned_member
 * - "done_{order_ref}"  -> Updates job_status = 'completed'
 * 
 * Production-ready with Telegram Secret Token verification (C-5),
 * atomic status transitions (C-4), and cURL timeouts (M-1).
 */

header('Content-Type: application/json; charset=utf-8');
require_once __DIR__ . '/config.php';

// ============================================================================
// 1. TELEGRAM WEBHOOK ORIGIN VERIFICATION (C-5)
// ============================================================================
if (defined('TELEGRAM_WEBHOOK_SECRET') && !empty(TELEGRAM_WEBHOOK_SECRET)) {
    $secretHeader = $_SERVER['HTTP_X_TELEGRAM_BOT_API_SECRET_TOKEN'] ?? '';
    if (!hash_equals(TELEGRAM_WEBHOOK_SECRET, $secretHeader)) {
        http_response_code(401);
        error_log("[Telegram Webhook Blocked] Unauthorized request without valid secret token header.");
        echo json_encode(['status' => 'error', 'message' => 'Unauthorized webhook origin.']);
        exit;
    }
}

// Telegram Bot API Helper: Answer Callback Query (stops loading spinner on button)
function answerTelegramCallback(string $callbackQueryId, string $alertText = ''): void {
    if (empty(TELEGRAM_BOT_TOKEN) || TELEGRAM_BOT_TOKEN === 'YOUR_TELEGRAM_BOT_TOKEN_HERE') {
        return;
    }
    $payload = [
        'callback_query_id' => $callbackQueryId,
        'text'              => $alertText,
        'show_alert'        => !empty($alertText)
    ];

    sendTelegramRequest('answerCallbackQuery', $payload);
}

// Telegram Bot API Helper: Edit message text to show claiming squad member & status
function editTelegramMessage(string $chatId, int $messageId, string $newText, ?array $inlineKeyboard = null): void {
    if (empty(TELEGRAM_BOT_TOKEN) || TELEGRAM_BOT_TOKEN === 'YOUR_TELEGRAM_BOT_TOKEN_HERE') {
        return;
    }
    $payload = [
        'chat_id'                  => $chatId,
        'message_id'               => $messageId,
        'text'                     => $newText,
        'parse_mode'               => 'HTML',
        'disable_web_page_preview' => false
    ];

    if ($inlineKeyboard !== null) {
        $payload['reply_markup'] = json_encode(['inline_keyboard' => $inlineKeyboard]);
    }

    sendTelegramRequest('editMessageText', $payload);
}

// Read incoming webhook JSON payload
$rawInput = file_get_contents('php://input');
$update   = json_decode($rawInput, true);

if (!$update || !isset($update['callback_query'])) {
    // Normal healthcheck or ping
    echo json_encode(['status' => 'ok', 'message' => 'Mouse webhook listener active.']);
    exit;
}

$callbackQuery = $update['callback_query'];
$callbackId    = $callbackQuery['id'] ?? '';
$callbackData  = trim($callbackQuery['data'] ?? '');
$fromUser      = $callbackQuery['from'] ?? [];
$message       = $callbackQuery['message'] ?? [];

$chatId        = (string) ($message['chat']['id'] ?? '');
$messageId     = (int) ($message['message_id'] ?? 0);
$originalText  = $message['text'] ?? '';

// Determine claimer username / name
$claimedByName = !empty($fromUser['username']) 
    ? '@' . $fromUser['username'] 
    : trim(($fromUser['first_name'] ?? '') . ' ' . ($fromUser['last_name'] ?? 'Squad Specialist'));

if (empty($claimedByName)) {
    $claimedByName = '@SquadSpecialist';
}

try {
    $pdo = getDB();

    // ========================================================================
    // 2. ATOMIC STATE TRANSITIONS (C-4)
    // ========================================================================

    if (strpos($callbackData, 'start_') === 0) {
        $orderRef = substr($callbackData, 6);

        // Precondition: job_status must be 'received'
        $stmt = $pdo->prepare("
            UPDATE orders 
            SET job_status = 'in_progress', assigned_member = ? 
            WHERE order_reference = ? AND job_status = 'received'
        ");
        $stmt->execute([$claimedByName, $orderRef]);

        if ($stmt->rowCount() > 0) {
            answerTelegramCallback($callbackId, "🚀 Task claimed! Marked as In Progress.");

            $safeClaimer = htmlspecialchars($claimedByName, ENT_QUOTES, 'UTF-8');
            $safeRef     = htmlspecialchars($orderRef, ENT_QUOTES, 'UTF-8');
            $safeText    = htmlspecialchars($originalText, ENT_QUOTES, 'UTF-8');

            $updatedText = "✅ <b>Task #{$safeRef} was claimed by {$safeClaimer}</b>\n<b>Status:</b> In Progress ✍️\n\n" . $safeText;
            $updatedKeyboard = [
                [
                    ['text' => '✅ Mark Done', 'callback_data' => 'done_' . $orderRef]
                ]
            ];

            if (!empty($chatId) && !empty($messageId)) {
                editTelegramMessage($chatId, $messageId, $updatedText, $updatedKeyboard);
            }

            echo json_encode(['status' => 'success', 'order' => $orderRef, 'job_status' => 'in_progress']);
        } else {
            $chk = $pdo->prepare("SELECT job_status, assigned_member FROM orders WHERE order_reference = ?");
            $chk->execute([$orderRef]);
            $currentData = $chk->fetch();

            if ($currentData && $currentData['job_status'] === 'completed') {
                answerTelegramCallback($callbackId, "🔒 Order #{$orderRef} is already COMPLETED and closed.");
                if (!empty($chatId) && !empty($messageId)) {
                    $completedBy = htmlspecialchars($currentData['assigned_member'] ?? 'Specialist', ENT_QUOTES, 'UTF-8');
                    $closedText  = "🎉 <b>TASK #{$orderRef} DELIVERED & CLOSED</b>\nCompleted by: {$completedBy}\n\n" . htmlspecialchars($originalText, ENT_QUOTES, 'UTF-8');
                    editTelegramMessage($chatId, $messageId, $closedText, null);
                }
            } elseif ($currentData && $currentData['job_status'] === 'in_progress') {
                answerTelegramCallback($callbackId, "⚠️ Task already in progress by " . ($currentData['assigned_member'] ?? 'another specialist') . ".");
            } else {
                answerTelegramCallback($callbackId, "⚠️ Task cannot be claimed at this time.");
            }
            echo json_encode(['status' => 'conflict', 'message' => 'Task already claimed or completed.']);
        }
        exit;
    }

    if (strpos($callbackData, 'done_') === 0) {
        $orderRef = substr($callbackData, 5);

        // Precondition: job_status must be 'in_progress'
        $stmt = $pdo->prepare("
            UPDATE orders 
            SET job_status = 'completed' 
            WHERE order_reference = ? AND job_status = 'in_progress'
        ");
        $stmt->execute([$orderRef]);

        if ($stmt->rowCount() > 0) {
            answerTelegramCallback($callbackId, "🎉 Order marked as Completed & Delivered!");

            $safeRef  = htmlspecialchars($orderRef, ENT_QUOTES, 'UTF-8');
            $safeText = htmlspecialchars($originalText, ENT_QUOTES, 'UTF-8');

            $finalText = "🎉 <b>Task #{$safeRef} DELIVERED & COMPLETED!</b>\n" . $safeText;

            if (!empty($chatId) && !empty($messageId)) {
                editTelegramMessage($chatId, $messageId, $finalText, null);
            }

            echo json_encode(['status' => 'success', 'order' => $orderRef, 'job_status' => 'completed']);
        } else {
            answerTelegramCallback($callbackId, "ℹ️ Order is already completed or not in progress.");
            echo json_encode(['status' => 'noop', 'message' => 'Order not in progress.']);
        }
        exit;
    }

    echo json_encode(['status' => 'ignored', 'message' => 'Unrecognized callback action.']);

} catch (Exception $e) {
    error_log("[Telegram Webhook DB Error] " . $e->getMessage());
    answerTelegramCallback($callbackId, "Database error processing action.");
    http_response_code(500);
    echo json_encode(['status' => 'error', 'message' => 'Internal database error.']);
}
