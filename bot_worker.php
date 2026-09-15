<?php
/**
 * Mouse. - Local Telegram Polling Worker
 * Run this in your terminal when developing on localhost:
 *    php bot_worker.php
 * 
 * Listens directly to Telegram without needing ngrok or public IPs.
 * Production-hardened with cURL timeouts (M-1) and atomic updates (C-4).
 */

require_once __DIR__ . '/config.php';

// M-4: Environment Guard - prevent accidental execution in production which deletes live webhooks
if (!empty($isProductionEnv)) {
    echo "❌ ERROR: bot_worker.php is for local polling only. It cannot be run on production servers because it would disable the active Telegram webhook.\n";
    exit(1);
}

echo "\n=======================================================\n";
echo "   🐭 MOUSE. - LOCAL TELEGRAM BOT WORKER ACTIVE\n";
echo "=======================================================\n";
echo "Listening for squad button clicks in real-time...\n";
echo "Press Ctrl+C to stop.\n\n";

// Helper: Answer callback query
function workerAnswerCallback(string $callbackId, string $alertText): void {
    if (empty(TELEGRAM_BOT_TOKEN) || TELEGRAM_BOT_TOKEN === 'YOUR_TELEGRAM_BOT_TOKEN_HERE') {
        return;
    }
    $url = "https://api.telegram.org/bot" . TELEGRAM_BOT_TOKEN . "/answerCallbackQuery";
    $ch  = curl_init($url);
    curl_setopt($ch, CURLOPT_POST, true);
    curl_setopt($ch, CURLOPT_POSTFIELDS, http_build_query([
        'callback_query_id' => $callbackId,
        'text'              => $alertText,
        'show_alert'        => false
    ]));
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_TIMEOUT, 5);
    curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, 3);
    curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, true);
    curl_exec($ch);
    curl_close($ch);
}

// Helper: Edit Telegram message text
function workerEditMessage(string $chatId, int $messageId, string $newText, ?array $inlineKeyboard = null): void {
    if (empty(TELEGRAM_BOT_TOKEN) || TELEGRAM_BOT_TOKEN === 'YOUR_TELEGRAM_BOT_TOKEN_HERE') {
        return;
    }
    $url = "https://api.telegram.org/bot" . TELEGRAM_BOT_TOKEN . "/editMessageText";
    $payload = [
        'chat_id'                  => $chatId,
        'message_id'               => $messageId,
        'text'                     => $newText,
        'parse_mode'               => 'Markdown',
        'disable_web_page_preview' => false
    ];
    if ($inlineKeyboard !== null) {
        $payload['reply_markup'] = json_encode(['inline_keyboard' => $inlineKeyboard]);
    }
    $ch = curl_init($url);
    curl_setopt($ch, CURLOPT_POST, true);
    curl_setopt($ch, CURLOPT_POSTFIELDS, http_build_query($payload));
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_TIMEOUT, 5);
    curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, 3);
    curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, true);
    curl_exec($ch);
    curl_close($ch);
}

$pdo = getDB();
$offset = 0;

// Remove any existing webhook so getUpdates works freely
sendTelegramRequest('deleteWebhook', []);

while (true) {
    $pollUrl = "https://api.telegram.org/bot" . TELEGRAM_BOT_TOKEN . "/getUpdates?offset={$offset}&timeout=10";
    
    $ch = curl_init($pollUrl);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_TIMEOUT, 20);
    curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, 5);
    curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, true);
    $response = curl_exec($ch);
    $curlErr  = curl_error($ch);
    curl_close($ch);

    if ($response === false || $curlErr) {
        sleep(2);
        continue;
    }

    $data = json_decode($response, true);
    if (!isset($data['result']) || !is_array($data['result'])) {
        sleep(2);
        continue;
    }

    foreach ($data['result'] as $update) {
        $offset = $update['update_id'] + 1;

        if (!isset($update['callback_query'])) {
            continue;
        }

        $cb           = $update['callback_query'];
        $callbackId   = $cb['id'];
        $callbackData = trim($cb['data'] ?? '');
        $fromUser     = $cb['from'] ?? [];
        $message      = $cb['message'] ?? [];
        $chatId       = (string) ($message['chat']['id'] ?? '');
        $messageId    = (int) ($message['message_id'] ?? 0);
        $originalText = $message['text'] ?? '';

        $claimedByName = !empty($fromUser['username']) 
            ? '@' . $fromUser['username'] 
            : trim(($fromUser['first_name'] ?? '') . ' ' . ($fromUser['last_name'] ?? 'Squad Specialist'));

        if (empty($claimedByName)) {
            $claimedByName = '@SquadSpecialist';
        }

        echo "[" . date('H:i:s') . "] Button Clicked: '{$callbackData}' by {$claimedByName}\n";

        if (strpos($callbackData, 'start_') === 0) {
            $orderRef = substr($callbackData, 6);

            // Precondition: job_status must be 'received' (C-4)
            $stmt = $pdo->prepare("
                UPDATE orders 
                SET job_status = 'in_progress', assigned_member = ? 
                WHERE order_reference = ? AND job_status = 'received'
            ");
            $stmt->execute([$claimedByName, $orderRef]);

            if ($stmt->rowCount() > 0) {
                workerAnswerCallback($callbackId, "🚀 Task {$orderRef} claimed by you!");

                $updatedText = "✅ *Task {$orderRef} was claimed by {$claimedByName}*\n*Status:* In Progress ✍️\n\n" . $originalText;
                $updatedKeyboard = [
                    [
                        ['text' => '✅ Mark Done', 'callback_data' => 'done_' . $orderRef]
                    ]
                ];
                if ($chatId && $messageId) {
                    workerEditMessage($chatId, $messageId, $updatedText, $updatedKeyboard);
                }

                echo "   ↳ Order #{$orderRef} updated to IN_PROGRESS. Assigned to {$claimedByName}.\n";
            } else {
                $chk = $pdo->prepare("SELECT job_status, assigned_member FROM orders WHERE order_reference = ?");
                $chk->execute([$orderRef]);
                $currentData = $chk->fetch();

                if ($currentData && $currentData['job_status'] === 'completed') {
                    workerAnswerCallback($callbackId, "🔒 Order #{$orderRef} is already COMPLETED and closed.");
                    if ($chatId && $messageId) {
                        $closedText = "🎉 *Task #{$orderRef} is already COMPLETED and closed!*\n\n" . $originalText;
                        workerEditMessage($chatId, $messageId, $closedText, null);
                    }
                    echo "   ↳ Order #{$orderRef} locked: Already completed.\n";
                } elseif ($currentData && $currentData['job_status'] === 'in_progress') {
                    workerAnswerCallback($callbackId, "⚠️ Task already in progress by " . ($currentData['assigned_member'] ?? 'another member') . ".");
                    echo "   ↳ Order #{$orderRef} already in progress.\n";
                } else {
                    workerAnswerCallback($callbackId, "⚠️ Task already claimed or not in received state!");
                    echo "   ↳ Order #{$orderRef} conflict: Invalid state transition.\n";
                }
            }
        } elseif (strpos($callbackData, 'done_') === 0) {
            $orderRef = substr($callbackData, 5);

            // Precondition: job_status must be 'in_progress' (C-4)
            $stmt = $pdo->prepare("
                UPDATE orders 
                SET job_status = 'completed' 
                WHERE order_reference = ? AND job_status = 'in_progress'
            ");
            $stmt->execute([$orderRef]);

            if ($stmt->rowCount() > 0) {
                workerAnswerCallback($callbackId, "🎉 Order marked as Completed!");

                $updatedText = "🎉 *Task {$orderRef} marked as COMPLETED by {$claimedByName}!*\n*Status:* Completed & Ready 🎉\n\n" . $originalText;

                if ($chatId && $messageId) {
                    workerEditMessage($chatId, $messageId, $updatedText, null);
                }

                echo "   ↳ Order #{$orderRef} marked as COMPLETED by {$claimedByName}.\n";
            } else {
                workerAnswerCallback($callbackId, "ℹ️ Order is already completed or not in progress.");
                echo "   ↳ Order #{$orderRef} ignore: Not in progress.\n";
            }
        }
    }
}
