<?php
/**
 * Mouse. - Zero-Cost Automated Account Recovery
 * Students who forget their 4-digit PIN can regain instant access by proving ownership
 * using their registered WhatsApp number and any previous Order Reference ID.
 * Production-ready with CSRF protection (H-1), brute-force lockout (H-2),
 * and sanitized database queries (M-2, M-5).
 */

require_once __DIR__ . '/config.php';

// If already authenticated, redirect straight to dashboard
$currentUser = getCurrentUser();
if ($currentUser) {
    header("Location: dashboard.php");
    exit;
}

$errorMessage   = null;
$successMessage = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // CSRF Protection (H-1)
    if (!verifyCsrfToken($_POST['csrf_token'] ?? '')) {
        $errorMessage = "Security validation failed. Please refresh the page and try again.";
    } else {
        $rawPhone    = trim($_POST['whatsapp'] ?? '');
        $rawOrderId  = trim($_POST['order_id'] ?? '');
        $newPin      = trim($_POST['new_pin'] ?? '');

        // Strip optional leading # or spaces from order ID
        $cleanOrderId = ltrim($rawOrderId, '# ');
        $cleanPhone   = formatWhatsAppNumber($rawPhone);
        $plain10Phone = preg_replace('/[^0-9]/', '', $rawPhone);
        if (strlen($plain10Phone) > 10 && substr($plain10Phone, 0, 2) === '91') {
            $plain10Phone = substr($plain10Phone, 2);
        }

        $clientIp = $_SERVER['REMOTE_ADDR'] ?? '127.0.0.1';

        if (empty($plain10Phone) || strlen($plain10Phone) < 10) {
            $errorMessage = "Please enter your valid 10-digit registered WhatsApp number.";
        } elseif (empty($cleanOrderId)) {
            $errorMessage = "Please enter any past Order Reference or Razorpay Order ID.";
        } elseif (!empty($newPin) && (!preg_match('/^[0-9]{4}$/', $newPin))) {
            $errorMessage = "The new PIN must be exactly 4 numeric digits.";
        } else {
            try {
                $pdo = getDB();

                // Rate Limiting (H-2: Max 5 recovery attempts per phone / 10 per IP per 30 minutes)
                if (isRateLimited($pdo, $cleanPhone, 'recovery', 5, 30) || isRateLimited($pdo, $clientIp, 'recovery_ip', 10, 30)) {
                    $errorMessage = "Too many recovery attempts. For your account security, recovery is temporarily locked for 30 minutes.";
                } else {
                    $sql = "
                        SELECT u.id, u.name, u.whatsapp_number, u.pin_hash
                        FROM users u
                        JOIN orders o ON o.user_id = u.id
                        WHERE (u.whatsapp_number = :phone OR u.whatsapp_number = :plain_phone)
                          AND (o.order_reference = :order_id OR o.razorpay_order_id = :order_id OR o.razorpay_payment_id = :order_id)
                        LIMIT 1
                    ";

                    $stmt = $pdo->prepare($sql);
                    $stmt->execute([
                        ':phone'       => $cleanPhone,
                        ':plain_phone' => $plain10Phone,
                        ':order_id'    => $cleanOrderId
                    ]);
                    $user = $stmt->fetch();

                    if ($user) {
                        // Ownership verified successfully!
                        clearAttempts($pdo, $cleanPhone, 'recovery');
                        $userId      = (int) $user['id'];
                        $studentName = !empty($user['name']) ? $user['name'] : 'Student';

                        // If student opted to set/reset their 4-digit PIN
                        if (!empty($newPin)) {
                            $newPinHash = password_hash($newPin, PASSWORD_DEFAULT);
                            $updStmt    = $pdo->prepare("UPDATE users SET pin_hash = ? WHERE id = ?");
                            $updStmt->execute([$newPinHash, $userId]);
                        }

                        // Log student into persistent 30-day session
                        loginUser($userId, $studentName, $user['whatsapp_number'], true);

                        // Redirect cleanly to dashboard
                        header("Location: dashboard.php?notice=recovered");
                        exit;
                    } else {
                        // Log failed attempt for rate limiting
                        logAttempt($pdo, $cleanPhone, 'recovery');
                        logAttempt($pdo, $clientIp, 'recovery_ip');
                        $errorMessage = "No matching order found for this WhatsApp number and Order Reference. Please verify your receipt and try again.";
                    }
                }
            } catch (Exception $e) {
                error_log("[Account Recovery Error] " . $e->getMessage());
                $errorMessage = "A database error occurred during verification. Please try again shortly.";
            }
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en" class="h-full">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=1.0, user-scalable=no">
    <title>Recover Account — Mouse.</title>
    <!-- Tailwind CSS CDN -->
    <script src="https://cdn.tailwindcss.com"></script>
    <script>
        tailwind.config = {
            theme: {
                extend: {
                    colors: {
                        brand: {
                            50: '#f5f7ff',
                            100: '#eef2ff',
                            500: '#6366f1',
                            600: '#4f46e5',
                            700: '#4338ca',
                            900: '#1e1b4b'
                        }
                    },
                    fontFamily: {
                        sans: ['Plus Jakarta Sans', 'Inter', 'system-ui', 'sans-serif'],
                        mono: ['JetBrains Mono', 'monospace']
                    }
                }
            }
        }
    </script>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800;900&family=JetBrains+Mono:wght@500;700&display=swap" rel="stylesheet">
    <style>
        body { font-family: 'Plus Jakarta Sans', sans-serif; }
        .mono { font-family: 'JetBrains Mono', monospace; }
    </style>
</head>
<body class="min-h-full bg-slate-950 text-slate-100 flex flex-col justify-between antialiased selection:bg-indigo-500 selection:text-white">

    <!-- Top Minimal Navigation -->
    <header class="w-full max-w-md mx-auto px-6 py-6 flex items-center justify-between z-20 shrink-0">
        <a href="index.php" class="flex items-center gap-2 group">
            <div class="w-8 h-8 rounded-lg bg-gradient-to-tr from-indigo-600 to-purple-600 flex items-center justify-center text-white font-black text-sm shadow-md shadow-indigo-500/20 group-hover:scale-105 transition">
                M
            </div>
            <span class="font-black text-lg tracking-tight text-white">Mouse<span class="text-indigo-400">.</span></span>
        </a>
        <a href="auth.php" class="text-xs font-bold text-slate-400 hover:text-indigo-400 transition flex items-center gap-1">
            <span>&larr; Back to Login</span>
        </a>
    </header>

    <!-- Main Recovery Container -->
    <main class="flex-grow flex items-center justify-center px-4 sm:px-6 py-6 w-full max-w-md mx-auto">
        <div class="w-full bg-slate-900/90 border border-slate-800 backdrop-blur-xl rounded-3xl p-6 sm:p-8 shadow-2xl shadow-indigo-950/40 relative overflow-hidden">
            
            <!-- Decorative background accent -->
            <div class="absolute -top-12 -right-12 w-36 h-36 bg-indigo-500/10 rounded-full blur-2xl pointer-events-none"></div>

            <div class="mb-6 text-center">
                <div class="w-12 h-12 rounded-2xl bg-indigo-500/10 border border-indigo-500/20 text-indigo-400 flex items-center justify-center mx-auto mb-3.5 text-xl shadow-inner">
                    🔐
                </div>
                <h1 class="text-xl sm:text-2xl font-black text-white tracking-tight">Recover Your Account</h1>
                <p class="text-xs text-slate-400 mt-1.5 leading-relaxed">
                    Enter your registered WhatsApp number and any past Order Reference (e.g., <code class="text-indigo-300 font-mono">MOUSE-2026...</code> or <code class="text-indigo-300 font-mono">order_...</code>).
                </p>
            </div>

            <!-- Error Banner -->
            <?php if (!empty($errorMessage)): ?>
                <div class="mb-5 p-3.5 rounded-2xl bg-rose-950/50 border border-rose-800/80 text-rose-300 text-xs font-semibold flex items-start gap-2.5">
                    <span class="text-base shrink-0 leading-none">⚠️</span>
                    <div><?= htmlspecialchars($errorMessage) ?></div>
                </div>
            <?php endif; ?>

            <!-- Recovery Form -->
            <form method="POST" action="recover_account.php" class="space-y-4" id="recoveryForm">
                <!-- CSRF Token (H-1) -->
                <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(generateCsrfToken()) ?>">
                
                <!-- Registered WhatsApp Number -->
                <div>
                    <label for="whatsapp" class="block text-xs font-bold text-slate-300 uppercase tracking-wider mb-1.5">
                        Registered WhatsApp Number <span class="text-indigo-400">*</span>
                    </label>
                    <div class="relative rounded-xl shadow-sm">
                        <div class="absolute inset-y-0 left-0 pl-3.5 flex items-center pointer-events-none text-slate-500 text-xs font-bold font-mono">
                            +91
                        </div>
                        <input type="tel" name="whatsapp" id="whatsapp" required maxlength="10" placeholder="9876543210" pattern="[0-9]{10}"
                               value="<?= htmlspecialchars($_POST['whatsapp'] ?? '') ?>"
                               class="w-full bg-slate-950/80 border border-slate-700/80 rounded-xl pl-12 pr-4 py-3 text-sm text-white placeholder-slate-600 focus:outline-none focus:border-indigo-500 focus:ring-2 focus:ring-indigo-500/20 font-mono transition">
                    </div>
                </div>

                <!-- Past Order Reference ID -->
                <div>
                    <div class="flex items-center justify-between mb-1.5">
                        <label for="order_id" class="block text-xs font-bold text-slate-300 uppercase tracking-wider">
                            Order Reference ID <span class="text-indigo-400">*</span>
                        </label>
                        <span class="text-[10px] text-indigo-400 font-semibold">From SMS, email or chat</span>
                    </div>
                    <div class="relative">
                        <input type="text" name="order_id" id="order_id" required placeholder="e.g. MOUSE-20260910-A1B2 or order_XXXXX"
                               value="<?= htmlspecialchars($_POST['order_id'] ?? '') ?>"
                               class="w-full bg-slate-950/80 border border-slate-700/80 rounded-xl px-4 py-3 text-sm text-white placeholder-slate-600 focus:outline-none focus:border-indigo-500 focus:ring-2 focus:ring-indigo-500/20 font-mono transition">
                    </div>
                </div>

                <!-- Optional: Reset New 4-Digit PIN -->
                <div class="pt-1">
                    <div class="flex items-center justify-between mb-1.5">
                        <label for="new_pin" class="block text-xs font-bold text-slate-300 uppercase tracking-wider">
                            Set New 4-Digit PIN <span class="text-slate-500 font-normal">(Optional)</span>
                        </label>
                        <span class="text-[10px] text-slate-400">Save for next login</span>
                    </div>
                    <input type="password" name="new_pin" id="new_pin" maxlength="4" pattern="[0-9]{4}" inputmode="numeric" placeholder="••••"
                           class="w-full bg-slate-950/80 border border-slate-700/80 rounded-xl px-4 py-3 text-sm text-white placeholder-slate-600 focus:outline-none focus:border-indigo-500 focus:ring-2 focus:ring-indigo-500/20 font-mono tracking-widest text-center transition">
                    <span class="text-[11px] text-slate-500 mt-1 block">
                        Leave blank to keep your previous PIN and access your portal immediately.
                    </span>
                </div>

                <!-- Submit Button -->
                <button type="submit"
                        class="w-full mt-3 py-3.5 px-4 rounded-xl bg-gradient-to-r from-indigo-600 to-indigo-500 hover:from-indigo-500 hover:to-indigo-600 text-white font-bold text-sm shadow-lg shadow-indigo-600/30 transition active:scale-[0.98] flex items-center justify-center gap-2">
                    <span>Verify & Access Account</span>
                    <span>&rarr;</span>
                </button>
            </form>

            <!-- Where to find Order Reference Helper Card -->
            <div class="mt-6 p-3.5 bg-slate-950/60 rounded-2xl border border-slate-800/80 text-xs space-y-1.5">
                <div class="font-bold text-slate-300 flex items-center gap-1.5">
                    <span>💡</span>
                    <span>Where can I find my Order Reference?</span>
                </div>
                <p class="text-slate-400 text-[11px] leading-relaxed">
                    Check your <b>Razorpay email or SMS receipt</b>, or the order confirmation dispatch received in your <b>WhatsApp chat</b> when your peer task was booked.
                </p>
            </div>

            <!-- Back Link -->
            <div class="mt-6 pt-5 border-t border-slate-800 text-center">
                <a href="auth.php" class="text-xs font-semibold text-slate-400 hover:text-indigo-400 transition inline-flex items-center gap-1">
                    <span>&larr; Remember your PIN?</span>
                    <span class="text-indigo-400 underline font-bold">Log In</span>
                </a>
            </div>

        </div>
    </main>

    <!-- Footer -->
    <footer class="w-full max-w-md mx-auto px-6 py-6 text-center text-xs text-slate-500 shrink-0">
        &copy; <?= date('Y') ?> Mouse. Student Peer Network. Built for campus speed.
    </footer>

</body>
</html>
