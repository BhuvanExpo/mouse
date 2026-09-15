<?php
/**
 * Mouse. - Squad Task Claim & Action Dispatcher
 * Allows squad specialists to claim, start, and mark orders as completed directly from Telegram links.
 * Production-ready with HMAC signature verification (C-2), race condition protection (C-4),
 * CSRF protection (H-1), and streamlined Telegram dispatch.
 */

require_once __DIR__ . '/config.php';

$pdo = getDB();

$orderRef = trim($_GET['ref'] ?? ($_POST['ref'] ?? ''));
$action   = strtolower(trim($_GET['action'] ?? ($_POST['action'] ?? 'view')));
$token    = trim($_GET['token'] ?? ($_POST['token'] ?? ''));

if (empty($orderRef)) {
    http_response_code(400);
    die("Invalid request: Missing order reference.");
}

// ============================================================================
// 1. CRYPTOGRAPHIC SIGNATURE CHECK (C-2: Fixes IDOR / Broken Access Control)
// ============================================================================
$isAuthorized = (
    verifyClaimToken($orderRef, $action, $token) ||
    verifyClaimToken($orderRef, 'start', $token)  ||
    verifyClaimToken($orderRef, 'done', $token)   ||
    verifyClaimToken($orderRef, 'view', $token)
);

if (!$isAuthorized) {
    http_response_code(403);
    ?>
    <!DOCTYPE html>
    <html lang="en">
    <head>
        <meta charset="UTF-8">
        <meta name="viewport" content="width=device-width, initial-scale=1.0">
        <title>Unauthorized Access - Mouse. Squad</title>
        <script src="https://cdn.tailwindcss.com"></script>
    </head>
    <body class="min-h-screen bg-slate-900 text-white flex items-center justify-center p-6">
        <div class="max-w-md w-full bg-slate-800 p-8 rounded-2xl border border-red-500/30 text-center space-y-4 shadow-2xl">
            <span class="text-5xl">🔒</span>
            <h1 class="text-xl font-bold text-red-400">Unauthorized Squad Access</h1>
            <p class="text-sm text-slate-400 leading-relaxed">
                This dispatch link is protected by cryptographic verification. Access was denied because the required security signature is missing or invalid.
            </p>
            <p class="text-xs text-slate-500">
                Please open the order directly from the official link posted in your Telegram Squad group.
            </p>
        </div>
    </body>
    </html>
    <?php
    exit;
}

// Squad member name resolution (POST, Cookie, or default)
$savedMember   = $_COOKIE['mouse_squad_member'] ?? '';
$claimedMember = trim($_POST['member'] ?? ($_GET['member'] ?? $savedMember));
if (empty($claimedMember)) {
    $claimedMember = 'Squad Specialist';
}

// Handle member name update via POST with CSRF verification (H-1)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['member'])) {
    if (!verifyCsrfToken($_POST['csrf_token'] ?? '')) {
        $noticeMessage = "Security token mismatch. Please reload and try again.";
        $noticeType    = "error";
    } else {
        setcookie('mouse_squad_member', $claimedMember, time() + (86400 * 90), '/', '', (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off'), true);
        $noticeMessage = "Specialist name updated to: " . htmlspecialchars($claimedMember);
        $noticeType    = "success";
    }
}

$noticeMessage = $noticeMessage ?? '';
$noticeType    = $noticeType ?? '';

// Fetch order details directly (M-2: without redundant SHOW COLUMNS query)
try {
    $stmt = $pdo->prepare("
        SELECT o.*, u.name AS student_name, u.whatsapp_number 
        FROM orders o
        LEFT JOIN users u ON o.user_id = u.id
        WHERE o.order_reference = ?
        LIMIT 1
    ");
    $stmt->execute([$orderRef]);
    $order = $stmt->fetch();
} catch (Exception $e) {
    error_log("[Claim Order Fetch Error] " . $e->getMessage());
    $order = false;
}

if (!$order) {
    http_response_code(404);
    ?>
    <!DOCTYPE html>
    <html lang="en">
    <head>
        <meta charset="UTF-8">
        <meta name="viewport" content="width=device-width, initial-scale=1.0">
        <title>Order Not Found - Mouse.</title>
        <script src="https://cdn.tailwindcss.com"></script>
    </head>
    <body class="min-h-screen bg-slate-900 text-white flex items-center justify-center p-6">
        <div class="max-w-md w-full bg-slate-800 p-8 rounded-2xl border border-slate-700 text-center space-y-4">
            <span class="text-4xl">🔍</span>
            <h1 class="text-xl font-bold">Order Not Found</h1>
            <p class="text-sm text-slate-400">Order reference <span class="text-indigo-400 font-mono font-bold"><?= htmlspecialchars($orderRef) ?></span> was not found in the system database.</p>
            <a href="index.php" class="inline-block mt-4 px-5 py-2.5 bg-indigo-600 hover:bg-indigo-500 rounded-xl text-sm font-semibold">Go to Homepage &rarr;</a>
        </div>
    </body>
    </html>
    <?php
    exit;
}

// Canonical order reference
$orderReference = $order['order_reference'] ?? $orderRef;

// ============================================================================
// 2. STATE MACHINE GUARD & ATOMIC TRANSITIONS (C-4: Fixes Lifecycle & Concurrency Race Conditions)
// ============================================================================
$currentStatus = $order['job_status'] ?? 'received';
$assigned      = $order['assigned_member'] ?? $claimedMember;

// HARD GUARD: Terminal State Protection
if ($currentStatus === 'completed') {
    // If order is completed, it is permanently locked.
    // Clicking 'start' or 'done' must NEVER reopen or re-alert.
    if ($action === 'start' || $action === 'done') {
        $noticeMessage = "🔒 This order (#" . htmlspecialchars($orderReference) . ") was already COMPLETED by " . htmlspecialchars($assigned) . " and delivered. The task is closed and cannot be restarted.";
        $noticeType    = 'info';
        $action        = 'view'; // Neutralize action
    }
} elseif ($currentStatus === 'in_progress' && $action === 'start') {
    // Already in progress: do not re-dispatch Telegram alerts or overwrite specialist
    $noticeMessage = "⚠️ This task is already IN PROGRESS and assigned to " . htmlspecialchars($assigned) . ".";
    $noticeType    = 'warning';
    $action        = 'view'; // Neutralize action
} elseif ($currentStatus === 'received' && $action === 'done') {
    // Cannot directly mark done without claiming first
    $noticeMessage = "⚠️ You must first Accept & Start this task before marking it completed.";
    $noticeType    = 'warning';
    $action        = 'view'; // Neutralize action
}

try {
    if ($action === 'start') {
        // Precondition: Order must currently be in 'received' status
        $updateStmt = $pdo->prepare("
            UPDATE orders 
            SET job_status = 'in_progress', assigned_member = ? 
            WHERE order_reference = ? AND job_status = 'received'
        ");
        $updateStmt->execute([$claimedMember, $orderReference]);

        if ($updateStmt->rowCount() > 0) {
            $order['job_status']      = 'in_progress';
            $order['assigned_member'] = $claimedMember;
            $noticeMessage = "🚀 Task claimed! Marked as In Progress.";
            $noticeType    = "success";

            // Dispatch Telegram alert
            $taskTitle = $order['service_title'] ?? 'Academic Peer Task';
            sendTelegramAlert("⚡️ <b>TASK IN PROGRESS: #" . htmlspecialchars($orderReference) . "</b>\n👤 <b>Claimed by:</b> " . htmlspecialchars($claimedMember) . "\n🛠 <b>Task:</b> " . htmlspecialchars($taskTitle) . "\n👉 <b>Status:</b> In Progress ✍️");

            // Auto-edit original Telegram squad alert to remove "Accept & Start" button
            if (!empty($order['telegram_message_id'])) {
                $tokenDone    = generateClaimToken($orderReference, 'done');
                $claimUrlDone = getBaseUrl() . '/claim.php?action=done&ref=' . urlencode($orderReference) . '&token=' . urlencode($tokenDone);
                $cleanWA      = formatWhatsAppNumber($order['whatsapp_number'] ?? '');
                $waMsg        = urlencode("Hi " . ($order['student_name'] ?? 'Student') . ", I am from the Mouse Squad. I am handling your task (#" . $orderReference . ").");
                $waLink       = "https://wa.me/{$cleanWA}?text={$waMsg}";

                $inProgressButtons = [
                    [
                        ['text' => '✅ Mark Done', 'url' => $claimUrlDone]
                    ],
                    [
                        ['text' => '💬 Chat on WhatsApp', 'url' => $waLink]
                    ]
                ];

                $inProgressText = "⚡️ <b>TASK IN PROGRESS: #" . htmlspecialchars($orderReference) . "</b>\n"
                    . "👤 <b>Claimed by:</b> " . htmlspecialchars($claimedMember) . "\n"
                    . "🛠 <b>Task:</b> " . htmlspecialchars($taskTitle) . "\n"
                    . "💰 <b>Amount:</b> ₹" . number_format((float)$order['amount'], 2) . "\n"
                    . "👉 <b>Status:</b> In Progress ✍️";

                editTelegramSquadMessage((int)$order['telegram_message_id'], $inProgressText, $inProgressButtons);
            }
        } else {
            // Fetch updated status to report conflict accurately
            $checkStmt = $pdo->prepare("SELECT job_status, assigned_member FROM orders WHERE order_reference = ?");
            $checkStmt->execute([$orderReference]);
            $currentData = $checkStmt->fetch();

            if ($currentData && $currentData['job_status'] === 'in_progress') {
                $noticeMessage = "⚠️ Task was already claimed by " . htmlspecialchars($currentData['assigned_member'] ?? 'another specialist') . ".";
                $noticeType    = "warning";
                $order['job_status']      = 'in_progress';
                $order['assigned_member'] = $currentData['assigned_member'];
            } elseif ($currentData && $currentData['job_status'] === 'completed') {
                $noticeMessage = "🔒 This order has already been completed and delivered.";
                $noticeType    = "info";
                $order['job_status'] = 'completed';
            }
        }
    } elseif ($action === 'done') {
        // Precondition: Order must currently be 'in_progress' (cannot directly complete from received or re-complete)
        $updateStmt = $pdo->prepare("
            UPDATE orders 
            SET job_status = 'completed' 
            WHERE order_reference = ? AND job_status = 'in_progress'
        ");
        $updateStmt->execute([$orderReference]);

        if ($updateStmt->rowCount() > 0) {
            $order['job_status'] = 'completed';
            $noticeMessage = "🎉 Order marked as Completed & Ready for Delivery!";
            $noticeType    = "success";

            $assigned = $order['assigned_member'] ?? $claimedMember;
            $taskTitle = $order['service_title'] ?? 'Academic Peer Task';
            sendTelegramAlert("🎉 <b>TASK DELIVERED: #" . htmlspecialchars($orderReference) . "</b>\n👤 <b>Completed by:</b> " . htmlspecialchars($assigned) . "\n✅ <b>Status:</b> Completed & Ready 🎉");

            // Auto-edit original Telegram squad alert to remove all action buttons
            if (!empty($order['telegram_message_id'])) {
                $cleanWA = formatWhatsAppNumber($order['whatsapp_number'] ?? '');
                $waMsg   = urlencode("Hi " . ($order['student_name'] ?? 'Student') . ", I am from the Mouse Squad. Your task (#" . $orderReference . ") is completed!");
                $waLink  = "https://wa.me/{$cleanWA}?text={$waMsg}";

                $completedButtons = [
                    [
                        ['text' => '💬 Chat on WhatsApp', 'url' => $waLink]
                    ]
                ];

                $completedText = "🎉 <b>TASK DELIVERED & CLOSED: #" . htmlspecialchars($orderReference) . "</b>\n"
                    . "👤 <b>Completed by:</b> " . htmlspecialchars($assigned) . "\n"
                    . "🛠 <b>Task:</b> " . htmlspecialchars($taskTitle) . "\n"
                    . "✅ <b>Status:</b> Completed & Delivered 🎉";

                editTelegramSquadMessage((int)$order['telegram_message_id'], $completedText, $completedButtons);
            }
        } else {
            $checkStmt = $pdo->prepare("SELECT job_status, assigned_member FROM orders WHERE order_reference = ?");
            $checkStmt->execute([$orderReference]);
            $currentData = $checkStmt->fetch();

            if ($currentData && $currentData['job_status'] === 'completed') {
                $noticeMessage = "🔒 Order was already marked completed and delivered.";
                $noticeType    = "info";
                $order['job_status'] = 'completed';
            } elseif ($currentData && $currentData['job_status'] === 'received') {
                $noticeMessage = "⚠️ Task must first be Claimed & In Progress before marking completed.";
                $noticeType    = "warning";
            }
        }
    }
} catch (Exception $e) {
    error_log("[Claim Status Transition Error] " . $e->getMessage());
    $noticeMessage = "Status update could not be applied.";
    $noticeType    = "error";
}

$cleanWhatsApp = formatWhatsAppNumber($order['whatsapp_number'] ?? '');
$waMessage     = urlencode("Hi " . ($order['student_name'] ?? 'Student') . ", I am from the Mouse Squad. I am handling your task (#" . $orderReference . ").");
$waDirectLink  = "https://wa.me/{$cleanWhatsApp}?text={$waMessage}";

$statusBadges = [
    'received'    => ['label' => 'Order Received ⏳', 'bg' => 'bg-amber-100 text-amber-800 border-amber-300'],
    'in_progress' => ['label' => 'In Progress ✍️', 'bg' => 'bg-indigo-100 text-indigo-800 border-indigo-300'],
    'completed'   => ['label' => 'Completed & Ready 🎉', 'bg' => 'bg-emerald-100 text-emerald-800 border-emerald-300']
];
$currentBadge = $statusBadges[$order['job_status']] ?? $statusBadges['received'];

// Prepare valid signed tokens for in-page action links
$actionStartToken = generateClaimToken($orderReference, 'start');
$actionDoneToken  = generateClaimToken($orderReference, 'done');
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Mouse. - Squad Task Dispatch (<?= htmlspecialchars($orderReference) ?>)</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&family=JetBrains+Mono:wght@500;700&display=swap" rel="stylesheet">
    <style>
        body {
            font-family: 'Plus Jakarta Sans', sans-serif;
            background-color: #0f172a;
            color: #f8fafc;
        }
        .mono { font-family: 'JetBrains Mono', monospace; }
        .glass-card {
            background: rgba(30, 41, 59, 0.7);
            backdrop-filter: blur(16px);
            -webkit-backdrop-filter: blur(16px);
            border: 1px solid rgba(255, 255, 255, 0.1);
        }
    </style>
</head>
<body class="min-h-screen flex items-center justify-center p-4 sm:p-6">
    <div class="w-full max-w-lg">
        
        <!-- Brand Header -->
        <div class="flex items-center justify-between mb-6">
            <div class="flex items-center gap-2">
                <span class="text-2xl">🐭</span>
                <span class="text-xl font-black tracking-tight bg-gradient-to-r from-indigo-400 to-purple-400 bg-clip-text text-transparent">Mouse. Squad</span>
            </div>
            <span class="inline-flex items-center gap-1.5 text-xs font-semibold px-2.5 py-1 rounded-full bg-emerald-950 text-emerald-400 border border-emerald-800">
                <span class="w-1.5 h-1.5 rounded-full bg-emerald-400 animate-pulse"></span> Dispatch Bridge
            </span>
        </div>

        <?php if (!empty($noticeMessage)): ?>
            <?php 
                $alertColor = match($noticeType) {
                    'success' => 'border-emerald-500/30 bg-emerald-950/60 text-emerald-300',
                    'warning' => 'border-amber-500/30 bg-amber-950/60 text-amber-300',
                    'error'   => 'border-red-500/30 bg-red-950/60 text-red-300',
                    default   => 'border-indigo-500/30 bg-indigo-950/60 text-indigo-300'
                };
                $alertIcon = match($noticeType) {
                    'success' => '✅',
                    'warning' => '⚠️',
                    'error'   => '❌',
                    default   => 'ℹ️'
                };
            ?>
            <div class="mb-5 p-4 rounded-xl border <?= $alertColor ?> text-sm font-medium flex items-center gap-3">
                <span class="text-xl"><?= $alertIcon ?></span>
                <div><?= htmlspecialchars($noticeMessage) ?></div>
            </div>
        <?php endif; ?>

        <!-- Order Information Card -->
        <div class="glass-card rounded-2xl p-6 shadow-2xl space-y-6">
            
            <!-- Order Header -->
            <div class="flex items-start justify-between border-b border-slate-700/60 pb-4">
                <div>
                    <div class="text-xs font-semibold text-slate-400 uppercase tracking-wider">Order Reference</div>
                    <div class="text-xl font-bold mono text-white mt-0.5">#<?= htmlspecialchars($orderReference) ?></div>
                </div>
                <span class="text-xs font-bold px-3 py-1.5 rounded-full border <?= $currentBadge['bg'] ?>">
                    <?= $currentBadge['label'] ?>
                </span>
            </div>

            <!-- Task Metadata Grid -->
            <div class="grid grid-cols-2 gap-4 text-sm">
                <div class="bg-slate-800/60 p-3.5 rounded-xl border border-slate-700/50">
                    <div class="text-xs text-slate-400 font-medium">Task Category</div>
                    <div class="font-bold text-white mt-1 capitalize"><?= htmlspecialchars($order['service_title'] ?? $order['service_type'] ?? 'Academic Task') ?></div>
                </div>
                <div class="bg-slate-800/60 p-3.5 rounded-xl border border-slate-700/50">
                    <div class="text-xs text-slate-400 font-medium">Payment Amount</div>
                    <div class="font-bold text-emerald-400 mt-1">₹<?= number_format((float)$order['amount'], 2) ?> <span class="text-[10px] text-emerald-500 font-normal">PAID</span></div>
                </div>
                <div class="bg-slate-800/60 p-3.5 rounded-xl border border-slate-700/50">
                    <div class="text-xs text-slate-400 font-medium">Student</div>
                    <div class="font-bold text-white mt-1 truncate"><?= htmlspecialchars($order['student_name'] ?? 'Student') ?></div>
                </div>
                <div class="bg-slate-800/60 p-3.5 rounded-xl border border-slate-700/50">
                    <div class="text-xs text-slate-400 font-medium">Deadline</div>
                    <div class="font-bold text-amber-300 mt-1"><?= !empty($order['deadline']) ? date('d M, h:i A', strtotime($order['deadline'])) : 'Standard' ?></div>
                </div>
            </div>

            <!-- Assigned Squad Member Form (H-1: With CSRF Token) -->
            <form method="POST" action="claim.php?ref=<?= urlencode($orderReference) ?>&token=<?= urlencode($token) ?>" class="bg-slate-800/40 p-3.5 rounded-xl border border-slate-700/40 flex items-center justify-between gap-3">
                <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(generateCsrfToken()) ?>">
                <input type="hidden" name="ref" value="<?= htmlspecialchars($orderReference) ?>">
                <input type="hidden" name="token" value="<?= htmlspecialchars($token) ?>">
                <div class="flex-1">
                    <label class="block text-[11px] font-semibold text-slate-400 uppercase tracking-wider mb-1">Assigned Specialist</label>
                    <input type="text" name="member" value="<?= htmlspecialchars($order['assigned_member'] ?? $claimedMember) ?>" 
                           placeholder="Your Name / @handle" 
                           class="w-full bg-slate-900/80 border border-slate-700 rounded-lg px-3 py-1.5 text-xs text-white placeholder-slate-500 focus:outline-none focus:border-indigo-500">
                </div>
                <button type="submit" class="mt-4 px-3 py-1.5 text-xs font-semibold bg-slate-700 hover:bg-slate-600 rounded-lg text-slate-200 transition">
                    Save
                </button>
            </form>

            <!-- Attachment Download (if exists) -->
            <?php if (!empty($order['file_path'])): ?>
                <div class="p-3 bg-indigo-950/40 border border-indigo-800/40 rounded-xl flex items-center justify-between">
                    <div class="flex items-center gap-2 text-xs text-indigo-300 font-medium">
                        <span>📎</span> Draft Attached
                    </div>
                    <a href="<?= htmlspecialchars(getBaseUrl() . '/' . ltrim($order['file_path'], '/')) ?>" target="_blank" download
                       class="text-xs font-bold text-indigo-400 hover:text-indigo-300 underline">
                        Download File &rarr;
                    </a>
                </div>
            <?php endif; ?>

            <!-- Action Buttons (Signed HMAC URLs) -->
            <div class="space-y-3 pt-2">
                <?php if ($order['job_status'] === 'received'): ?>
                    <a href="claim.php?action=start&ref=<?= urlencode($orderReference) ?>&token=<?= urlencode($actionStartToken) ?>&member=<?= urlencode($claimedMember) ?>"
                       class="w-full flex items-center justify-center gap-2 py-3.5 px-4 rounded-xl bg-indigo-600 hover:bg-indigo-500 text-white font-bold text-sm shadow-lg shadow-indigo-600/30 transition active:scale-[0.98]">
                        <span>🛠</span> Accept & Start Task
                    </a>
                <?php elseif ($order['job_status'] === 'in_progress'): ?>
                    <a href="claim.php?action=done&ref=<?= urlencode($orderReference) ?>&token=<?= urlencode($actionDoneToken) ?>&member=<?= urlencode($claimedMember) ?>"
                       class="w-full flex items-center justify-center gap-2 py-3.5 px-4 rounded-xl bg-emerald-600 hover:bg-emerald-500 text-white font-bold text-sm shadow-lg shadow-emerald-600/30 transition active:scale-[0.98]">
                        <span>✅</span> Mark as Completed & Ready
                    </a>
                <?php else: ?>
                    <div class="w-full p-4 rounded-xl bg-slate-800/90 border border-emerald-500/30 text-center space-y-1.5">
                        <div class="text-emerald-400 font-bold text-sm flex items-center justify-center gap-2">
                            <span>🎉</span> Task Completed & Closed
                        </div>
                        <p class="text-xs text-slate-400 leading-relaxed">
                            Completed by <span class="text-white font-medium"><?= htmlspecialchars($order['assigned_member'] ?? 'Squad Specialist') ?></span>. This task is closed and delivered.
                        </p>
                    </div>
                <?php endif; ?>

                <!-- WhatsApp Student Shortcut -->
                <a href="<?= $waDirectLink ?>" target="_blank"
                   class="w-full flex items-center justify-center gap-2 py-3 px-4 rounded-xl bg-emerald-500/10 hover:bg-emerald-500/20 text-emerald-400 border border-emerald-500/30 font-semibold text-xs transition">
                    <span>💬</span> Chat with Student on WhatsApp
                </a>
            </div>

        </div>

        <!-- Footer Notice -->
        <p class="text-center text-[11px] text-slate-500 mt-6">
            Mouse. Campus Dispatch Network &bull; Secured with Cryptographic Squad HMAC Tokens
        </p>

    </div>
</body>
</html>
