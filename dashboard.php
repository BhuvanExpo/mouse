<?php
/**
 * Mouse. - Centralized Student Dashboard & Deliverables Portal
 * Displays active dispatches with real-time 3-step visual steppers, polling engine,
 * completed downloads archive, and direct peer squad support bridges.
 */

require_once __DIR__ . '/config.php';

// 1. Enforce Authentication
$currentUser = getCurrentUser();
if (!$currentUser) {
    header("Location: auth.php?notice=auth_required&redirect=dashboard.php");
    exit;
}

$pdo = getDB();
$userId = (int) $currentUser['id'];

// 2. Query Active Orders (job_status != 'completed' OR completed within the last 24 hours)
$activeStmt = $pdo->prepare("
    SELECT id, order_reference AS order_ref, service_title, category, amount, currency,
           payment_status, job_status, deadline, created_at, assigned_member,
           output_file_url, file_path, updated_at
    FROM orders
    WHERE user_id = ?
      AND (job_status != 'completed' OR updated_at >= NOW() - INTERVAL 24 HOUR)
    ORDER BY created_at DESC
");
$activeStmt->execute([$userId]);
$activeOrders = $activeStmt->fetchAll();

// 3. Query Completed Orders & Archive (all orders marked 'completed')
$archiveStmt = $pdo->prepare("
    SELECT id, order_reference AS order_ref, service_title, category, amount, currency,
           payment_status, job_status, deadline, created_at, assigned_member,
           output_file_url, file_path, updated_at
    FROM orders
    WHERE user_id = ? AND job_status = 'completed'
    ORDER BY created_at DESC
");
$archiveStmt->execute([$userId]);
$completedOrders = $archiveStmt->fetchAll();

$squadNumber = defined('SQUAD_LEAD_NUMBER') ? SQUAD_LEAD_NUMBER : '9019008088';
?>
<!DOCTYPE html>
<html lang="en" class="h-full">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=1.0, user-scalable=no">
    <title>Student Portal & Deliverables — Mouse.</title>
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
    <!-- Canvas Confetti -->
    <script src="https://cdn.jsdelivr.net/npm/canvas-confetti@1.6.0/dist/confetti.browser.min.js"></script>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800;900&family=JetBrains+Mono:wght@500;700&display=swap" rel="stylesheet">
    <style>
        body { font-family: 'Plus Jakarta Sans', sans-serif; }
        .mono { font-family: 'JetBrains Mono', monospace; }
        .pulse-subtle { animation: pulseSlow 2.5s infinite ease-in-out; }
        @keyframes pulseSlow {
            0%, 100% { transform: scale(1); opacity: 1; }
            50% { transform: scale(1.02); opacity: 0.92; }
        }
    </style>
</head>
<body class="min-h-full bg-slate-50 text-slate-900 flex flex-col justify-between antialiased selection:bg-indigo-500 selection:text-white">

    <!-- Top Navigation Header -->
    <header class="w-full max-w-5xl mx-auto px-4 sm:px-6 py-4 sm:py-5 flex items-center justify-between border-b border-slate-200/80 bg-white/80 backdrop-blur-md sticky top-0 z-30">
        <a href="index.php" class="flex items-center gap-2 group">
            <div class="w-8 h-8 rounded-lg bg-gradient-to-tr from-indigo-600 to-purple-600 flex items-center justify-center text-white font-black text-sm shadow-sm group-hover:scale-105 transition">
                M
            </div>
            <span class="font-black text-lg tracking-tight text-slate-900">Mouse<span class="text-indigo-600">.</span></span>
        </a>

        <!-- User Profile & Action Strip -->
        <div class="flex items-center gap-2.5 sm:gap-4">
            <!-- Student Greeting -->
            <div class="hidden sm:flex flex-col text-right">
                <span class="text-xs font-bold text-slate-800">Hello, <?= htmlspecialchars($currentUser['name']) ?></span>
                <span class="text-[11px] font-mono text-slate-400">+<?= htmlspecialchars($currentUser['whatsapp_number']) ?></span>
            </div>

            <!-- New Task CTA -->
            <a href="index.php" class="inline-flex items-center gap-1.5 px-3 sm:px-4 py-1.5 rounded-full bg-indigo-600 hover:bg-indigo-500 text-white text-xs font-bold shadow-sm shadow-indigo-600/20 transition active:scale-95">
                <span>➕</span>
                <span class="hidden sm:inline">Order Another Task</span>
                <span class="sm:hidden">New Task</span>
            </a>

            <!-- Sign Out Button -->
            <a href="auth.php?action=logout" title="Sign out"
               class="p-1.5 sm:px-3 sm:py-1.5 rounded-full border border-slate-200 text-slate-500 hover:text-red-600 hover:border-red-200 text-xs font-semibold transition flex items-center gap-1">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 16l4-4m0 0l-4-4m4 4H7m6 4v1a3 3 0 01-3 3H6a3 3 0 01-3-3V7a3 3 0 013-3h4a3 3 0 013 3v1"></path></svg>
                <span class="hidden sm:inline">Sign Out</span>
            </a>
        </div>
    </header>

    <!-- Main Portal Content -->
    <main class="flex-grow max-w-5xl w-full mx-auto px-4 sm:px-6 py-6 sm:py-8 space-y-8">

        <!-- Welcome / Notice Banner -->
        <?php if (isset($_GET['notice']) && $_GET['notice'] === 'recovered'): ?>
            <div class="p-4 rounded-2xl bg-emerald-50 border border-emerald-200 text-emerald-900 text-xs sm:text-sm font-bold flex items-center justify-between shadow-sm">
                <div class="flex items-center gap-2.5">
                    <span class="text-xl">🎉</span>
                    <div>
                        <span>Account ownership verified via Order Reference!</span>
                        <span class="font-normal text-emerald-700 block sm:inline sm:ml-1">You are now securely logged into your student dashboard.</span>
                    </div>
                </div>
                <button onclick="this.parentElement.remove()" class="text-emerald-600 hover:text-emerald-900 text-lg font-bold px-2">&times;</button>
            </div>
        <?php endif; ?>

        <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-4 bg-gradient-to-r from-slate-900 to-indigo-950 text-white rounded-3xl p-6 sm:p-8 shadow-xl shadow-slate-900/10">
            <div>
                <div class="inline-flex items-center gap-1.5 text-xs font-bold px-3 py-1 rounded-full bg-indigo-500/20 text-indigo-300 border border-indigo-400/20 mb-2">
                    <span class="w-1.5 h-1.5 rounded-full bg-emerald-400 animate-pulse"></span> Active Portal Session
                </div>
                <h1 class="text-2xl sm:text-3xl font-black tracking-tight">Student Dashboard</h1>
                <p class="text-xs sm:text-sm text-slate-300 mt-1 max-w-lg">
                    Real-time status updates from our campus squad. As soon as a peer specialist completes your work, downloads appear right here.
                </p>
            </div>
            <div class="flex items-center gap-3">
                <a href="https://wa.me/<?= $squadNumber ?>?text=<?= urlencode("Hi Mouse Squad Lead, I have a query about my orders.") ?>" 
                   target="_blank"
                   class="inline-flex items-center gap-2 px-4 py-2.5 rounded-xl bg-emerald-600 hover:bg-emerald-500 text-white text-xs font-bold shadow-md shadow-emerald-950/40 transition">
                    <span>💬</span>
                    <span>Squad Support</span>
                </a>
            </div>
        </div>

        <!-- =================================================================== -->
        <!-- 1. ACTIVE DISPATCHES SECTION                                        -->
        <!-- =================================================================== -->
        <section class="space-y-4">
            <div class="flex items-center justify-between">
                <div class="flex items-center gap-2">
                    <h2 class="text-lg font-black tracking-tight text-slate-900">Active Dispatches</h2>
                    <span class="text-xs font-bold px-2 py-0.5 rounded-full bg-indigo-100 text-indigo-700">
                        <?= count($activeOrders) ?>
                    </span>
                </div>
                <div class="inline-flex items-center gap-1.5 text-xs font-semibold text-emerald-600">
                    <span class="w-2 h-2 rounded-full bg-emerald-500 animate-ping"></span> Live 5s Polling
                </div>
            </div>

            <?php if (empty($activeOrders)): ?>
                <!-- Empty State for Active Orders -->
                <div class="bg-white rounded-3xl border border-slate-200/80 p-8 sm:p-12 text-center space-y-4 shadow-sm">
                    <div class="w-14 h-14 mx-auto rounded-2xl bg-indigo-50 text-indigo-600 flex items-center justify-center text-2xl">
                        📦
                    </div>
                    <div>
                        <h3 class="text-base font-bold text-slate-900">No Active Tasks in Progress</h3>
                        <p class="text-xs text-slate-500 max-w-md mx-auto mt-1">
                            You don't have any ongoing peer tasks right now. Ready for your next assignment, record book, or online portal filing?
                        </p>
                    </div>
                    <div>
                        <a href="index.php" class="inline-flex items-center gap-2 px-5 py-2.5 rounded-xl bg-indigo-600 hover:bg-indigo-500 text-white text-xs font-bold shadow-md shadow-indigo-600/20 transition">
                            <span>Start a New Task</span>
                            <span>&rarr;</span>
                        </a>
                    </div>
                </div>
            <?php else: ?>
                <!-- Active Order Cards Grid -->
                <div class="grid grid-cols-1 gap-6">
                    <?php foreach ($activeOrders as $ord): 
                        $ref         = $ord['order_ref'];
                        $status      = $ord['job_status'] ?? 'received';
                        $deadline    = date('d M Y, h:i A', strtotime($ord['deadline']));
                        $amount      = number_format((float)$ord['amount'], 2);
                        $specialist  = !empty($ord['assigned_member']) ? $ord['assigned_member'] : 'Assigning squad specialist...';
                        
                        // Download URL resolution
                        $downloadUrl = null;
                        if (!empty($ord['output_file_url'])) {
                            $downloadUrl = $ord['output_file_url'];
                        } elseif ($status === 'completed' && !empty($ord['file_path'])) {
                            $downloadUrl = getBaseUrl() . '/' . ltrim($ord['file_path'], '/');
                        }

                        $waBridge = "https://wa.me/{$squadNumber}?text=" . urlencode("Hi Mouse Squad, I am inquiring about my active order #{$ref}.");
                    ?>
                        <div class="order-card bg-white rounded-3xl border border-slate-200/90 shadow-sm overflow-hidden transition-all duration-300"
                             id="card-<?= htmlspecialchars($ref) ?>"
                             data-order-ref="<?= htmlspecialchars($ref) ?>"
                             data-current-status="<?= htmlspecialchars($status) ?>">
                            
                            <!-- Card Header -->
                            <div class="p-5 sm:p-6 border-b border-slate-100 flex flex-col sm:flex-row sm:items-center justify-between gap-3 bg-slate-50/50">
                                <div>
                                    <div class="flex items-center gap-2">
                                        <span class="text-xs font-bold text-slate-400 uppercase tracking-wider">Order Reference</span>
                                        <span class="w-1 h-1 rounded-full bg-slate-300"></span>
                                        <span class="text-xs font-semibold text-slate-400"><?= date('d M Y', strtotime($ord['created_at'])) ?></span>
                                    </div>
                                    <div class="text-lg sm:text-xl font-black text-slate-900 mono mt-0.5">
                                        #<?= htmlspecialchars($ref) ?>
                                    </div>
                                </div>

                                <div class="flex items-center gap-2">
                                    <span class="text-xs font-bold px-3 py-1 rounded-full bg-indigo-50 text-indigo-700 border border-indigo-100">
                                        <?= htmlspecialchars(ucfirst($ord['category'] ?? 'Task')) ?>
                                    </span>
                                    <span class="text-xs font-extrabold px-3 py-1 rounded-full bg-emerald-50 text-emerald-700 border border-emerald-200">
                                        ₹<?= $amount ?> PAID
                                    </span>
                                </div>
                            </div>

                            <!-- Card Body: Service, Deadline, Specialist -->
                            <div class="p-5 sm:p-6 space-y-6">
                                <div class="grid grid-cols-1 sm:grid-cols-3 gap-3 sm:gap-4 text-xs">
                                    <div class="p-3 bg-slate-50 rounded-xl border border-slate-100">
                                        <span class="text-slate-400 font-semibold block mb-0.5">Task Description</span>
                                        <span class="font-bold text-slate-900"><?= htmlspecialchars($ord['service_title']) ?></span>
                                    </div>
                                    <div class="p-3 bg-slate-50 rounded-xl border border-slate-100">
                                        <span class="text-slate-400 font-semibold block mb-0.5">Hard Deadline</span>
                                        <span class="font-bold text-amber-600"><?= $deadline ?></span>
                                    </div>
                                    <div class="p-3 bg-slate-50 rounded-xl border border-slate-100">
                                        <span class="text-slate-400 font-semibold block mb-0.5">Assigned Specialist</span>
                                        <span class="font-bold text-indigo-600 truncate block specialist-label">
                                            <?= htmlspecialchars($specialist) ?>
                                        </span>
                                    </div>
                                </div>

                                <!-- 3-STAGE LIVE PROGRESS STEPPER -->
                                <div class="pt-2">
                                    <div class="stepper-container relative flex items-center justify-between w-full">
                                        <!-- Connecting Background Line -->
                                        <div class="absolute left-0 top-1/2 -translate-y-1/2 w-full h-1 bg-slate-100 rounded-full z-0"></div>
                                        <!-- Active Progress Line -->
                                        <div class="stepper-progress absolute left-0 top-1/2 -translate-y-1/2 h-1 bg-indigo-600 rounded-full z-0 transition-all duration-500"
                                             style="width: <?= $status === 'completed' ? '100%' : ($status === 'in_progress' ? '50%' : '15%') ?>;"></div>

                                        <!-- Step 1: Received -->
                                        <div class="step-node relative z-10 flex flex-col items-center group">
                                            <div class="step-circle-1 w-9 h-9 rounded-full bg-indigo-600 text-white flex items-center justify-center font-bold text-xs shadow-md transition-all duration-300">
                                                ✓
                                            </div>
                                            <span class="text-[11px] font-bold text-slate-700 mt-2">Received</span>
                                        </div>

                                        <!-- Step 2: In Progress -->
                                        <div class="step-node relative z-10 flex flex-col items-center group">
                                            <div class="step-circle-2 w-9 h-9 rounded-full <?= in_array($status, ['in_progress', 'completed']) ? 'bg-indigo-600 text-white' : 'bg-slate-200 text-slate-500' ?> flex items-center justify-center font-bold text-xs shadow-md transition-all duration-300 <?= $status === 'in_progress' ? 'ring-4 ring-indigo-100 animate-pulse' : '' ?>">
                                                <?= in_array($status, ['in_progress', 'completed']) ? '✍️' : '2' ?>
                                            </div>
                                            <span class="text-[11px] font-bold <?= in_array($status, ['in_progress', 'completed']) ? 'text-indigo-600' : 'text-slate-400' ?> mt-2">
                                                In Progress
                                            </span>
                                        </div>

                                        <!-- Step 3: Completed -->
                                        <div class="step-node relative z-10 flex flex-col items-center group">
                                            <div class="step-circle-3 w-9 h-9 rounded-full <?= $status === 'completed' ? 'bg-emerald-500 text-white ring-4 ring-emerald-100' : 'bg-slate-200 text-slate-500' ?> flex items-center justify-center font-bold text-xs shadow-md transition-all duration-300">
                                                <?= $status === 'completed' ? '🎉' : '3' ?>
                                            </div>
                                            <span class="text-[11px] font-bold <?= $status === 'completed' ? 'text-emerald-600' : 'text-slate-400' ?> mt-2">
                                                Completed
                                            </span>
                                        </div>
                                    </div>
                                </div>

                                <!-- Action Buttons Row -->
                                <div class="pt-3 border-t border-slate-100 flex flex-col sm:flex-row items-stretch sm:items-center justify-between gap-3">
                                    <!-- Download Button (Appears or enabled when completed) -->
                                    <div class="download-container flex-1">
                                        <?php if ($downloadUrl): ?>
                                            <a href="<?= htmlspecialchars($downloadUrl) ?>" download target="_blank"
                                               class="download-btn w-full inline-flex items-center justify-center gap-2 py-2.5 px-4 rounded-xl bg-emerald-600 hover:bg-emerald-500 text-white text-xs font-bold shadow-md shadow-emerald-600/20 transition active:scale-95">
                                                <span>📥</span>
                                                <span>Download Deliverable File</span>
                                            </a>
                                        <?php else: ?>
                                            <button disabled
                                                    class="download-btn-disabled w-full inline-flex items-center justify-center gap-2 py-2.5 px-4 rounded-xl bg-slate-100 text-slate-400 text-xs font-bold cursor-not-allowed">
                                                <span>🔒</span>
                                                <span>Deliverable Ready Upon Completion</span>
                                            </button>
                                        <?php endif; ?>
                                    </div>

                                    <!-- Direct Squad Bridge -->
                                    <a href="<?= $waBridge ?>" target="_blank"
                                       class="inline-flex items-center justify-center gap-2 py-2.5 px-4 rounded-xl border border-slate-200 hover:border-emerald-300 bg-white hover:bg-emerald-50/40 text-slate-700 hover:text-emerald-700 text-xs font-bold transition">
                                        <span>💬</span>
                                        <span>Message Squad on WhatsApp</span>
                                    </a>
                                </div>

                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </section>

        <!-- =================================================================== -->
        <!-- 2. COMPLETED DELIVERABLES ARCHIVE                                   -->
        <!-- =================================================================== -->
        <section class="space-y-4 pt-4">
            <div class="flex items-center justify-between">
                <div class="flex items-center gap-2">
                    <h2 class="text-lg font-black tracking-tight text-slate-900">Completed Orders & Downloads Archive</h2>
                    <span class="text-xs font-bold px-2 py-0.5 rounded-full bg-emerald-100 text-emerald-800">
                        <?= count($completedOrders) ?>
                    </span>
                </div>
            </div>

            <?php if (empty($completedOrders)): ?>
                <div class="p-6 bg-white rounded-2xl border border-slate-200/80 text-center text-xs text-slate-400">
                    No past completed orders in your archive yet.
                </div>
            <?php else: ?>
                <div class="bg-white rounded-3xl border border-slate-200/90 shadow-sm overflow-hidden">
                    <div class="overflow-x-auto">
                        <table class="w-full text-left text-xs">
                            <thead class="bg-slate-50 border-b border-slate-100 text-slate-400 font-bold uppercase tracking-wider">
                                <tr>
                                    <th class="px-5 py-3.5">Order Ref</th>
                                    <th class="px-5 py-3.5">Date</th>
                                    <th class="px-5 py-3.5">Service Title</th>
                                    <th class="px-5 py-3.5">Paid</th>
                                    <th class="px-5 py-3.5 text-right">Action</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-slate-100">
                                <?php foreach ($completedOrders as $co): 
                                    $dUrl = !empty($co['output_file_url']) ? $co['output_file_url'] : (!empty($co['file_path']) ? getBaseUrl() . '/' . ltrim($co['file_path'], '/') : null);
                                ?>
                                    <tr class="hover:bg-slate-50/80 transition">
                                        <td class="px-5 py-4 font-bold mono text-slate-900">#<?= htmlspecialchars($co['order_ref']) ?></td>
                                        <td class="px-5 py-4 text-slate-500"><?= date('d M Y', strtotime($co['created_at'])) ?></td>
                                        <td class="px-5 py-4 font-semibold text-slate-800"><?= htmlspecialchars($co['service_title']) ?></td>
                                        <td class="px-5 py-4 font-bold text-emerald-600">₹<?= number_format((float)$co['amount'], 2) ?></td>
                                        <td class="px-5 py-4 text-right">
                                            <?php if ($dUrl): ?>
                                                <a href="<?= htmlspecialchars($dUrl) ?>" download target="_blank"
                                                   class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg bg-emerald-50 text-emerald-700 hover:bg-emerald-100 font-bold text-xs transition">
                                                    <span>📥</span>
                                                    <span>Download File</span>
                                                </a>
                                            <?php else: ?>
                                                <span class="text-slate-400 italic">Delivered via WhatsApp</span>
                                            <?php endif; ?>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            <?php endif; ?>
        </section>

    </main>

    <!-- Footer -->
    <footer class="w-full max-w-5xl mx-auto px-4 sm:px-6 py-6 border-t border-slate-200/80 text-center text-xs text-slate-400">
        &copy; <?= date('Y') ?> Mouse. Student Peer Network &bull; Logged in as +<?= htmlspecialchars($currentUser['whatsapp_number']) ?>
    </footer>

    <!-- =================================================================== -->
    <!-- REAL-TIME 5-SECOND POLLING ENGINE                                   -->
    <!-- =================================================================== -->
    <script>
        const allCards = Array.from(document.querySelectorAll('.order-card'));
        const pendingCardSet = new Set(
            allCards.filter(card => card.dataset.currentStatus !== 'completed')
        );

        let pollTimer = null;

        async function pollOrderStatus(card) {
            const orderRef = card.dataset.orderRef;
            if (!orderRef) return;

            try {
                const response = await fetch(`check_status.php?order_id=${encodeURIComponent(orderRef)}`, {
                    cache: 'no-store'
                });

                if (!response.ok) return;
                const data = await response.json();

                if (data.status !== 'success') return;

                const previousStatus = card.dataset.currentStatus;
                const newStatus = data.job_status;

                // Update specialist name if assigned
                if (data.assigned_member) {
                    const specEl = card.querySelector('.specialist-label');
                    if (specEl && specEl.textContent.trim() !== data.assigned_member) {
                        specEl.textContent = data.assigned_member;
                    }
                }

                // If state changed, update DOM smoothly!
                if (previousStatus !== newStatus) {
                    card.dataset.currentStatus = newStatus;
                    updateCardUI(card, newStatus, data.download_url);

                    // Celebrate with confetti if completed!
                    if (newStatus === 'completed' && previousStatus !== 'completed') {
                        if (typeof confetti === 'function') {
                            confetti({
                                particleCount: 80,
                                spread: 70,
                                origin: { y: 0.6 }
                            });
                        }

                        // Remove from active polling set and clearInterval if all done (M-7 / Bug 3)
                        pendingCardSet.delete(card);
                        if (pendingCardSet.size === 0 && pollTimer !== null) {
                            clearInterval(pollTimer);
                            pollTimer = null;
                        }
                    }
                }
            } catch (err) {
                // Silently retry on next poll interval
            }
        }

        function updateCardUI(card, status, downloadUrl) {
            const progressBar = card.querySelector('.stepper-progress');
            const circle2 = card.querySelector('.step-circle-2');
            const circle3 = card.querySelector('.step-circle-3');
            const label2 = card.querySelectorAll('.step-node span')[1];
            const label3 = card.querySelectorAll('.step-node span')[2];
            const downloadContainer = card.querySelector('.download-container');

            if (status === 'received') {
                if (progressBar) progressBar.style.width = '15%';
                if (circle2) circle2.className = 'step-circle-2 w-9 h-9 rounded-full bg-slate-200 text-slate-500 flex items-center justify-center font-bold text-xs shadow-md transition-all duration-300';
                if (circle3) circle3.className = 'step-circle-3 w-9 h-9 rounded-full bg-slate-200 text-slate-500 flex items-center justify-center font-bold text-xs shadow-md transition-all duration-300';
            } else if (status === 'in_progress') {
                if (progressBar) progressBar.style.width = '50%';
                if (circle2) {
                    circle2.className = 'step-circle-2 w-9 h-9 rounded-full bg-indigo-600 text-white flex items-center justify-center font-bold text-xs shadow-md ring-4 ring-indigo-100 animate-pulse transition-all duration-300';
                    circle2.textContent = '✍️';
                }
                if (label2) label2.className = 'text-[11px] font-bold text-indigo-600 mt-2';
            } else if (status === 'completed') {
                if (progressBar) progressBar.style.width = '100%';
                if (circle2) {
                    circle2.className = 'step-circle-2 w-9 h-9 rounded-full bg-indigo-600 text-white flex items-center justify-center font-bold text-xs shadow-md transition-all duration-300';
                    circle2.textContent = '✓';
                }
                if (circle3) {
                    circle3.className = 'step-circle-3 w-9 h-9 rounded-full bg-emerald-500 text-white ring-4 ring-emerald-100 flex items-center justify-center font-bold text-xs shadow-md transition-all duration-300';
                    circle3.textContent = '🎉';
                }
                if (label3) label3.className = 'text-[11px] font-bold text-emerald-600 mt-2';

                // Unlock download button safely
                if (downloadContainer && downloadUrl) {
                    const safeUrl = encodeURI(downloadUrl);
                    downloadContainer.innerHTML = `
                        <a href="${safeUrl}" download target="_blank"
                           class="download-btn w-full inline-flex items-center justify-center gap-2 py-2.5 px-4 rounded-xl bg-emerald-600 hover:bg-emerald-500 text-white text-xs font-bold shadow-md shadow-emerald-600/20 transition active:scale-95 animate-bounce">
                            <span>📥</span>
                            <span>Download Deliverable File</span>
                        </a>
                    `;
                }
            }
        }

        // Run polling every 5 seconds only while tasks are still pending
        if (pendingCardSet.size > 0) {
            pollTimer = setInterval(() => {
                pendingCardSet.forEach(card => pollOrderStatus(card));
            }, 5000);
        }
    </script>
</body>
</html>
