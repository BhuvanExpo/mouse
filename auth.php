<?php
/**
 * Mouse. - Student Authentication & Session Gateway
 * Handles frictionless sign-in via WhatsApp Number + 4-digit PIN,
 * password hashing (password_hash), rate limiting (H-3), CSRF protection (H-1),
 * and 30-day persistent remember-me tokens.
 */

require_once __DIR__ . '/config.php';

$action   = trim($_GET['action'] ?? ($_POST['action'] ?? ''));
$redirect = trim($_GET['redirect'] ?? ($_POST['redirect'] ?? 'dashboard.php'));

// Prevent open redirect vulnerabilities (M-11)
if (empty($redirect) || strpos($redirect, '://') !== false || strpos($redirect, '//') === 0) {
    $redirect = 'dashboard.php';
}

// 1. Handle Logout
if ($action === 'logout') {
    logoutUser();
    header("Location: auth.php?notice=logged_out");
    exit;
}

// 2. Check if already authenticated
$currentUser = getCurrentUser();
if ($currentUser && $action !== 'switch') {
    header("Location: " . $redirect);
    exit;
}

$errorMessage   = null;
$successMessage = null;

if (isset($_GET['notice'])) {
    if ($_GET['notice'] === 'logged_out') {
        $successMessage = "You have been signed out successfully.";
    } elseif ($_GET['notice'] === 'auth_required') {
        $errorMessage = "Please sign in to access your student dashboard.";
    }
}

// 3. Handle Sign-in / Registration Submission
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // CSRF Protection (H-1)
    if (!verifyCsrfToken($_POST['csrf_token'] ?? '')) {
        $errorMessage = "Security validation failed. Please refresh the page and try again.";
    } else {
        $whatsapp = trim($_POST['whatsapp'] ?? '');
        $pin      = trim($_POST['pin'] ?? '');
        $name     = trim($_POST['name'] ?? '');
        $remember = !empty($_POST['remember']);

        $cleanWhatsApp = formatWhatsAppNumber($whatsapp);
        $clientIp      = $_SERVER['REMOTE_ADDR'] ?? '127.0.0.1';

        if (empty($cleanWhatsApp) || strlen($cleanWhatsApp) < 10) {
            $errorMessage = "Please enter a valid 10-digit WhatsApp number.";
        } elseif (empty($pin) || strlen($pin) < 4) {
            $errorMessage = "Please enter your 4-digit PIN.";
        } else {
            try {
                $pdo = getDB();

                // Brute-Force Rate Limiting (H-3)
                if (isRateLimited($pdo, $cleanWhatsApp, 'login', 5, 15) || isRateLimited($pdo, $clientIp, 'login_ip', 15, 15)) {
                    $errorMessage = "Too many failed attempts. For security, please wait 15 minutes or use account recovery below.";
                } else {
                    // Check if user exists
                    $stmt = $pdo->prepare("SELECT id, name, whatsapp_number, pin_hash FROM users WHERE whatsapp_number = ? LIMIT 1");
                    $stmt->execute([$cleanWhatsApp]);
                    $user = $stmt->fetch();

                    if (!$user) {
                        // First-time user creating account directly
                        $studentName = !empty($name) ? $name : 'Student';
                        $pinHash     = password_hash($pin, PASSWORD_DEFAULT);

                        $insertStmt = $pdo->prepare("INSERT INTO users (name, whatsapp_number, pin_hash) VALUES (?, ?, ?)");
                        $insertStmt->execute([$studentName, $cleanWhatsApp, $pinHash]);
                        $newUserId = (int) $pdo->lastInsertId();

                        clearAttempts($pdo, $cleanWhatsApp, 'login');
                        loginUser($newUserId, $studentName, $cleanWhatsApp, $remember);
                        header("Location: " . $redirect);
                        exit;
                    } else {
                        // Existing user: Check if PIN was never set
                        if (empty($user['pin_hash'])) {
                            $pinHash   = password_hash($pin, PASSWORD_DEFAULT);
                            $updatePin = $pdo->prepare("UPDATE users SET pin_hash = ? WHERE id = ?");
                            $updatePin->execute([$pinHash, $user['id']]);

                            clearAttempts($pdo, $cleanWhatsApp, 'login');
                            loginUser((int)$user['id'], $user['name'], $user['whatsapp_number'], $remember);
                            header("Location: " . $redirect);
                            exit;
                        }

                        // Verify PIN securely
                        if (password_verify($pin, $user['pin_hash'])) {
                            clearAttempts($pdo, $cleanWhatsApp, 'login');

                            // Update default student name if user provided one
                            if (!empty($name) && ($user['name'] === 'Student' || empty($user['name']))) {
                                $updName = $pdo->prepare("UPDATE users SET name = ? WHERE id = ?");
                                $updName->execute([$name, $user['id']]);
                                $user['name'] = $name;
                            }

                            loginUser((int)$user['id'], $user['name'], $user['whatsapp_number'], $remember);
                            header("Location: " . $redirect);
                            exit;
                        } else {
                            // Log failed attempt for rate-limiting
                            logAttempt($pdo, $cleanWhatsApp, 'login');
                            logAttempt($pdo, $clientIp, 'login_ip');
                            $errorMessage = "Incorrect 4-digit PIN for WhatsApp +{$cleanWhatsApp}. Please try again.";
                        }
                    }
                }
            } catch (Exception $e) {
                error_log("[Auth Login Exception] " . $e->getMessage());
                $errorMessage = "A database error occurred. Please try again shortly.";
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
    <title>Student Sign In — Mouse. Peer Network</title>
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
                        sans: ['Plus Jakarta Sans', 'Inter', 'system-ui', 'sans-serif']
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
        .glass-card {
            background: rgba(30, 41, 59, 0.7);
            backdrop-filter: blur(16px);
            -webkit-backdrop-filter: blur(16px);
            border: 1px solid rgba(255, 255, 255, 0.08);
        }
    </style>
</head>
<body class="min-h-full bg-slate-950 text-slate-100 flex flex-col justify-between p-4 sm:p-6 antialiased selection:bg-indigo-500 selection:text-white">

    <!-- Brand Header -->
    <header class="w-full max-w-md mx-auto pt-4 pb-2 flex items-center justify-between">
        <a href="index.php" class="flex items-center gap-2 group">
            <div class="w-8 h-8 rounded-lg bg-gradient-to-tr from-indigo-500 to-purple-500 flex items-center justify-center text-white font-black text-sm shadow-sm group-hover:scale-105 transition">
                M
            </div>
            <span class="font-black text-lg tracking-tight text-white">Mouse<span class="text-indigo-400">.</span></span>
        </a>
        <a href="index.php" class="text-xs font-semibold text-slate-400 hover:text-indigo-400 transition flex items-center gap-1">
            <span>&larr; Order Task</span>
        </a>
    </header>

    <!-- Sign In Card -->
    <main class="w-full max-w-md mx-auto my-auto py-6">
        <div class="glass-card rounded-3xl p-6 sm:p-8 shadow-2xl shadow-indigo-950/40 relative overflow-hidden">
            
            <!-- Ambient Glow Effect -->
            <div class="absolute -top-20 -right-20 w-48 h-48 bg-indigo-500/15 rounded-full blur-3xl pointer-events-none"></div>

            <div class="mb-6">
                <div class="inline-flex items-center gap-2 px-3 py-1 rounded-full bg-indigo-500/10 border border-indigo-500/20 text-indigo-400 text-xs font-semibold mb-3">
                    <span class="w-1.5 h-1.5 rounded-full bg-indigo-400 animate-pulse"></span> Student Portal
                </div>
                <h1 class="text-2xl font-black text-white tracking-tight">Access Your Dashboard</h1>
                <p class="text-xs text-slate-400 mt-1">Sign in with your WhatsApp number & 4-digit PIN to track live orders and download completed files.</p>
            </div>

            <!-- Notice Messages -->
            <?php if (!empty($errorMessage)): ?>
                <div class="mb-5 p-3.5 rounded-xl bg-red-950/60 border border-red-800/40 text-red-300 text-xs font-medium flex items-center gap-2.5">
                    <span class="text-base shrink-0">⚠️</span>
                    <div><?= htmlspecialchars($errorMessage) ?></div>
                </div>
            <?php endif; ?>

            <?php if (!empty($successMessage)): ?>
                <div class="mb-5 p-3.5 rounded-xl bg-emerald-950/60 border border-emerald-800/40 text-emerald-300 text-xs font-medium flex items-center gap-2.5">
                    <span class="text-base shrink-0">✅</span>
                    <div><?= htmlspecialchars($successMessage) ?></div>
                </div>
            <?php endif; ?>

            <form method="POST" action="auth.php" class="space-y-4" id="authForm">
                <!-- CSRF Token (H-1) -->
                <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(generateCsrfToken()) ?>">
                <input type="hidden" name="redirect" value="<?= htmlspecialchars($redirect) ?>">

                <!-- WhatsApp Input -->
                <div>
                    <label class="block text-xs font-bold text-slate-300 uppercase tracking-wider mb-1.5">
                        WhatsApp Number <span class="text-indigo-400">*</span>
                    </label>
                    <div class="relative rounded-xl shadow-sm">
                        <div class="absolute inset-y-0 left-0 pl-3.5 flex items-center pointer-events-none text-slate-500 text-xs font-bold font-mono">
                            +91
                        </div>
                        <input type="tel" name="whatsapp" id="whatsapp" required maxlength="10" placeholder="9876543210"
                               value="<?= htmlspecialchars($_POST['whatsapp'] ?? ($_SESSION['user_whatsapp'] ?? '')) ?>"
                               class="w-full bg-slate-900/90 border border-slate-700/80 rounded-xl pl-12 pr-4 py-3 text-sm text-white placeholder-slate-600 focus:outline-none focus:border-indigo-500 focus:ring-2 focus:ring-indigo-500/20 font-mono transition">
                    </div>
                </div>

                <!-- 4-Digit PIN Input -->
                <div>
                    <div class="flex items-center justify-between mb-1.5">
                        <label class="block text-xs font-bold text-slate-300 uppercase tracking-wider">
                            4-Digit PIN <span class="text-indigo-400">*</span>
                        </label>
                        <a href="recover_account.php" class="text-[11px] text-indigo-400 hover:text-indigo-300 font-semibold underline">
                            Forgot PIN?
                        </a>
                    </div>
                    <div class="relative">
                        <input type="password" name="pin" id="pin" required maxlength="4" pattern="[0-9]{4}" inputmode="numeric" placeholder="••••"
                               class="w-full bg-slate-900/90 border border-slate-700/80 rounded-xl px-4 py-3 text-sm text-white placeholder-slate-600 focus:outline-none focus:border-indigo-500 focus:ring-2 focus:ring-indigo-500/20 font-mono tracking-widest text-center transition">
                    </div>
                </div>

                <!-- Optional Name field for new accounts -->
                <div id="nameField" class="hidden">
                    <label class="block text-xs font-bold text-slate-300 uppercase tracking-wider mb-1.5">
                        Your Full Name
                    </label>
                    <input type="text" name="name" id="name" placeholder="Bhuvan G M"
                           value="<?= htmlspecialchars($_POST['name'] ?? '') ?>"
                           class="w-full bg-slate-900/90 border border-slate-700/80 rounded-xl px-4 py-2.5 text-sm text-white placeholder-slate-600 focus:outline-none focus:border-indigo-500 focus:ring-2 focus:ring-indigo-500/20 transition">
                </div>

                <!-- Remember Me Toggle -->
                <div class="flex items-center justify-between pt-1">
                    <label class="flex items-center gap-2 cursor-pointer text-xs text-slate-400 hover:text-slate-300 select-none">
                        <input type="checkbox" name="remember" value="1" checked class="w-4 h-4 rounded border-slate-700 bg-slate-900 text-indigo-600 focus:ring-indigo-500/30">
                        <span>Remember me for 30 days</span>
                    </label>
                    <button type="button" onclick="toggleNameField()" class="text-[11px] text-indigo-400 hover:text-indigo-300 font-semibold underline">
                        New here?
                    </button>
                </div>

                <!-- Submit Button -->
                <button type="submit"
                        class="w-full mt-2 py-3.5 px-4 rounded-xl bg-gradient-to-r from-indigo-600 to-indigo-500 hover:from-indigo-500 hover:to-indigo-600 text-white font-bold text-sm shadow-lg shadow-indigo-600/30 transition active:scale-[0.98]">
                    Sign In to Portal &rarr;
                </button>
            </form>

            <div class="mt-4 pt-4 border-t border-slate-800/80 text-center">
                <a href="recover_account.php" class="text-xs text-slate-400 hover:text-indigo-300 transition inline-flex items-center gap-1">
                    <span>Forgot your 4-digit PIN?</span>
                    <span class="text-indigo-400 font-bold underline">Recover with Order ID &rarr;</span>
                </a>
            </div>

            <div class="mt-4 pt-3 text-center">
                <p class="text-xs text-slate-500">
                    Need peer assistance right now? <a href="index.php" class="text-indigo-400 font-bold hover:underline">Start an order</a>
                </p>
            </div>

        </div>
    </main>

    <!-- Footer -->
    <footer class="w-full max-w-md mx-auto text-center py-4 text-xs text-slate-600">
        &copy; <?= date('Y') ?> Mouse. Student Peer Network &bull; Secure Encrypted Sessions
    </footer>

    <script>
        function toggleNameField() {
            const field = document.getElementById('nameField');
            field.classList.toggle('hidden');
            if (!field.classList.contains('hidden')) {
                document.getElementById('name').focus();
            }
        }
    </script>
</body>
</html>
