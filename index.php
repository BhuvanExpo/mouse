<?php
require_once __DIR__ . '/config.php';
$currentUser = getCurrentUser();
?>
<!DOCTYPE html>
<html lang="en" class="h-full">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=1.0, user-scalable=no">
    <title>Mouse. — Student Peer Network</title>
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
                            200: '#e0e7ff',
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
    <!-- Google Font -->
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800;900&display=swap" rel="stylesheet">
    <!-- Razorpay Checkout SDK -->
    <script src="https://checkout.razorpay.com/v1/checkout.js"></script>
    <style>
        body {
            font-family: 'Plus Jakarta Sans', sans-serif;
            -webkit-tap-highlight-color: transparent;
        }
        .step-panel {
            transition: all 0.35s cubic-bezier(0.16, 1, 0.3, 1);
        }
        .step-enter {
            opacity: 0;
            transform: translateY(16px) scale(0.98);
        }
        .step-active {
            opacity: 1;
            transform: translateY(0) scale(1);
        }
        .step-exit-left {
            opacity: 0;
            transform: translateY(-16px) scale(0.98);
        }
        .card-glow:hover {
            box-shadow: 0 14px 30px -8px rgba(79, 70, 229, 0.18);
        }
        .selected-card {
            border-color: #4f46e5 !important;
            background-color: #f5f7ff !important;
            box-shadow: 0 12px 24px -6px rgba(79, 70, 229, 0.16) !important;
        }
    </style>
</head>
<body class="h-full w-full bg-slate-50 text-slate-900 flex flex-col justify-between overflow-x-hidden antialiased selection:bg-indigo-500 selection:text-white">

    <!-- Subtle Top Chrome (Logo, Step Progress, Track Order / Portal) -->
    <header class="w-full max-w-4xl mx-auto px-6 py-5 flex items-center justify-between z-20 shrink-0">
        <a href="index.php" class="flex items-center gap-2 group">
            <div class="w-8 h-8 rounded-lg bg-gradient-to-tr from-indigo-600 to-purple-600 flex items-center justify-center text-white font-black text-sm shadow-sm group-hover:scale-105 transition">
                M
            </div>
            <span class="font-black text-lg tracking-tight text-slate-900">Mouse<span class="text-indigo-600">.</span></span>
        </a>

        <!-- Minimal Step Progress Indicator -->
        <div class="flex items-center gap-3">
            <div class="flex gap-1.5" id="progress-bars">
                <div id="bar-1" class="w-7 sm:w-10 h-1.5 rounded-full bg-indigo-600 transition-all duration-300"></div>
                <div id="bar-2" class="w-7 sm:w-10 h-1.5 rounded-full bg-slate-200 transition-all duration-300"></div>
                <div id="bar-3" class="w-7 sm:w-10 h-1.5 rounded-full bg-slate-200 transition-all duration-300"></div>
            </div>
            <span id="step-label" class="text-xs font-bold text-slate-400 font-mono tracking-wider ml-1">1/3</span>
        </div>

        <?php if ($currentUser): ?>
            <a href="dashboard.php" class="text-xs font-bold text-indigo-600 hover:text-indigo-700 bg-indigo-50 border border-indigo-100 px-3.5 py-1.5 rounded-full transition flex items-center gap-1.5 shadow-sm">
                <span>Portal (<?= htmlspecialchars($currentUser['name']) ?>)</span>
                <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M9 5l7 7-7 7"></path></svg>
            </a>
        <?php else: ?>
            <a href="auth.php" class="text-xs font-bold text-slate-500 hover:text-indigo-600 transition flex items-center gap-1">
                <span>Sign In / Track</span>
                <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M9 5l7 7-7 7"></path></svg>
            </a>
        <?php endif; ?>
    </header>

    <!-- Main Full-Screen Center Canvas -->
    <main class="flex-grow flex items-center justify-center px-4 sm:px-6 py-2 w-full max-w-2xl mx-auto relative">
        <form id="typeformOrder" class="w-full relative" enctype="multipart/form-data">
            
            <!-- Hidden Operational State Fields -->
            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(generateCsrfToken()) ?>">
            <input type="hidden" id="category" name="category" value="hardware">
            <input type="hidden" id="service_title" name="service_title" value="Standard A4 Sheet (20 pages)">
            <input type="hidden" id="total_amount" name="total_amount" value="100.00">

            <!-- ============================================================= -->
            <!-- SCREEN 1: PRIMARY SELECTION (Only 2 large cards)              -->
            <!-- ============================================================= -->
            <div id="screen-1" class="step-panel step-active flex flex-col justify-center">
                <div class="text-center mb-8 sm:mb-10">
                    <span class="text-xs font-bold tracking-widest uppercase text-indigo-600 mb-2 block">Quick Assistance Intake</span>
                    <h1 class="text-2xl sm:text-4xl font-black text-slate-900 tracking-tight leading-tight">
                        What do you need help with today?
                    </h1>
                    <p class="text-slate-500 text-sm mt-2">Select a category to customize your peer order in seconds.</p>
                </div>

                <div class="grid grid-cols-1 sm:grid-cols-2 gap-4 sm:gap-6">
                    <!-- Option A: Physical Writing -->
                    <button type="button" onclick="chooseCategory('hardware')"
                            class="card-glow group text-left bg-white p-6 sm:p-8 rounded-3xl border-2 border-slate-200 hover:border-indigo-600 transition-all duration-200 flex flex-col justify-between active:scale-[0.98]">
                        <div>
                            <div class="w-14 h-14 rounded-2xl bg-indigo-50 text-indigo-600 flex items-center justify-center text-2xl mb-5 group-hover:bg-indigo-600 group-hover:text-white transition duration-200 shadow-sm">
                                ✍️
                            </div>
                            <h2 class="text-lg sm:text-xl font-extrabold text-slate-900 group-hover:text-indigo-600 transition">
                                Physical Writing
                            </h2>
                            <span class="text-xs font-bold text-indigo-600 block mt-0.5 mb-2">Hardware Support</span>
                            <p class="text-xs sm:text-sm text-slate-500 leading-relaxed">
                                Lab records, observation books, handwritten assignments & calculation manuals.
                            </p>
                        </div>
                        <div class="mt-6 flex items-center justify-between pt-4 border-t border-slate-100 text-xs font-bold text-slate-400 group-hover:text-indigo-600 transition">
                            <span>From ₹5 / page</span>
                            <span>Select &rarr;</span>
                        </div>
                    </button>

                    <!-- Option B: Digital & Software -->
                    <button type="button" onclick="chooseCategory('software')"
                            class="card-glow group text-left bg-white p-6 sm:p-8 rounded-3xl border-2 border-slate-200 hover:border-indigo-600 transition-all duration-200 flex flex-col justify-between active:scale-[0.98]">
                        <div>
                            <div class="w-14 h-14 rounded-2xl bg-purple-50 text-purple-600 flex items-center justify-center text-2xl mb-5 group-hover:bg-purple-600 group-hover:text-white transition duration-200 shadow-sm">
                                💻
                            </div>
                            <h2 class="text-lg sm:text-xl font-extrabold text-slate-900 group-hover:text-purple-600 transition">
                                Digital & Software
                            </h2>
                            <span class="text-xs font-bold text-purple-600 block mt-0.5 mb-2">Online Applications</span>
                            <p class="text-xs sm:text-sm text-slate-500 leading-relaxed">
                                SSP scholarships, bus/train passes, IEEE report structuring & ATS tech resumes.
                            </p>
                        </div>
                        <div class="mt-6 flex items-center justify-between pt-4 border-t border-slate-100 text-xs font-bold text-slate-400 group-hover:text-purple-600 transition">
                            <span>Flat student rates</span>
                            <span>Select &rarr;</span>
                        </div>
                    </button>
                </div>
            </div>

            <!-- ============================================================= -->
            <!-- SCREEN 2A: PHYSICAL WRITING (HARDWARE)                        -->
            <!-- ============================================================= -->
            <div id="screen-2a" class="step-panel hidden">
                <div class="mb-6">
                    <button type="button" onclick="goToStep(1)" class="text-xs font-bold text-slate-400 hover:text-indigo-600 transition flex items-center gap-1.5 mb-3">
                        <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M15 19l-7-7 7-7"></path></svg>
                        <span>Back</span>
                    </button>
                    <h2 class="text-2xl sm:text-3xl font-black text-slate-900 tracking-tight">
                        Select paper type & length
                    </h2>
                    <p class="text-slate-500 text-xs sm:text-sm mt-1">Choose the required format and enter estimated pages.</p>
                </div>

                <!-- Chips / Cards Selection -->
                <div class="grid grid-cols-1 sm:grid-cols-3 gap-3 mb-6">
                    <div onclick="selectHardware('a4_standard', 5, 'Standard A4 Sheet')" id="hw-a4_standard"
                         class="hw-card selected-card cursor-pointer bg-white p-4 rounded-2xl border-2 border-slate-200 transition text-left">
                        <span class="text-xs font-black px-2 py-0.5 rounded-full bg-indigo-100 text-indigo-700">₹5/page</span>
                        <div class="font-extrabold text-sm text-slate-900 mt-2">Standard A4 Sheet</div>
                        <div class="text-[11px] text-slate-400 mt-0.5">Ruled / Plain assignment</div>
                    </div>

                    <div onclick="selectHardware('lab_record', 8, 'Lab Record Sheet')" id="hw-lab_record"
                         class="hw-card cursor-pointer bg-white p-4 rounded-2xl border-2 border-slate-200 transition text-left">
                        <span class="text-xs font-black px-2 py-0.5 rounded-full bg-indigo-100 text-indigo-700">₹8/page</span>
                        <div class="font-extrabold text-sm text-slate-900 mt-2">Lab Record Sheet</div>
                        <div class="text-[11px] text-slate-400 mt-0.5">Code, tables & diagrams</div>
                    </div>

                    <div onclick="selectHardware('observation_book', 6, 'Observation Book')" id="hw-observation_book"
                         class="hw-card cursor-pointer bg-white p-4 rounded-2xl border-2 border-slate-200 transition text-left">
                        <span class="text-xs font-black px-2 py-0.5 rounded-full bg-indigo-100 text-indigo-700">₹6/page</span>
                        <div class="font-extrabold text-sm text-slate-900 mt-2">Observation Book</div>
                        <div class="text-[11px] text-slate-400 mt-0.5">Rough lab manual</div>
                    </div>
                </div>

                <!-- Large Interactive Number Stepper -->
                <div class="bg-white p-6 rounded-3xl border border-slate-200/90 shadow-sm mb-6 flex flex-col sm:flex-row items-center justify-between gap-4">
                    <div>
                        <div class="text-xs font-bold uppercase tracking-wider text-slate-400">Estimated Length</div>
                        <div class="text-base font-extrabold text-slate-900">Number of Pages</div>
                    </div>
                    <div class="flex items-center gap-3">
                        <button type="button" onclick="changePages(-5)" class="w-12 h-12 rounded-2xl bg-slate-100 text-slate-800 font-extrabold text-lg hover:bg-slate-200 active:scale-95 transition flex items-center justify-center">
                            -5
                        </button>
                        <button type="button" onclick="changePages(-1)" class="w-10 h-10 rounded-xl bg-slate-100 text-slate-800 font-extrabold text-base hover:bg-slate-200 active:scale-95 transition flex items-center justify-center">
                            -
                        </button>
                        <div class="w-20 text-center">
                            <input type="number" id="page_count" name="page_count" value="20" min="5" max="200"
                                   oninput="updatePageCount(this.value)"
                                   class="w-full text-center text-2xl font-black text-indigo-600 outline-none bg-transparent">
                            <span class="text-[10px] font-bold text-slate-400 uppercase tracking-widest block">PAGES</span>
                        </div>
                        <button type="button" onclick="changePages(1)" class="w-10 h-10 rounded-xl bg-slate-100 text-slate-800 font-extrabold text-base hover:bg-slate-200 active:scale-95 transition flex items-center justify-center">
                            +
                        </button>
                        <button type="button" onclick="changePages(5)" class="w-12 h-12 rounded-2xl bg-slate-100 text-slate-800 font-extrabold text-lg hover:bg-slate-200 active:scale-95 transition flex items-center justify-center">
                            +5
                        </button>
                    </div>
                </div>

                <!-- Price Banner & CTA -->
                <div class="flex items-center justify-between bg-indigo-50/70 border border-indigo-100 p-5 rounded-2xl mb-4">
                    <div>
                        <div class="text-[11px] font-bold uppercase tracking-wider text-indigo-600">Estimated Total</div>
                        <div id="price-hardware-display" class="text-3xl font-black text-indigo-600">₹100.00</div>
                    </div>
                    <button type="button" onclick="goToStep(3)"
                            class="py-3.5 px-6 rounded-xl bg-indigo-600 hover:bg-indigo-700 text-white font-extrabold text-sm shadow-md shadow-indigo-500/20 active:scale-95 transition flex items-center gap-1.5">
                        <span>Continue</span>
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M9 5l7 7-7 7"></path></svg>
                    </button>
                </div>
            </div>

            <!-- ============================================================= -->
            <!-- SCREEN 2B: DIGITAL & SOFTWARE                                 -->
            <!-- ============================================================= -->
            <div id="screen-2b" class="step-panel hidden">
                <div class="mb-5">
                    <button type="button" onclick="goToStep(1)" class="text-xs font-bold text-slate-400 hover:text-indigo-600 transition flex items-center gap-1.5 mb-3">
                        <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M15 19l-7-7 7-7"></path></svg>
                        <span>Back</span>
                    </button>
                    <h2 class="text-2xl sm:text-3xl font-black text-slate-900 tracking-tight">
                        Choose your application or document task
                    </h2>
                    <p class="text-slate-500 text-xs sm:text-sm mt-1">Tap any task to select and view the instant transparent rate.</p>
                </div>

                <div class="grid grid-cols-1 sm:grid-cols-2 gap-3.5 mb-6">
                    <div onclick="selectSoftware('Online Portal Filing (SSP Scholarship / Bus Pass)', 99, this)"
                         class="sw-card selected-card cursor-pointer bg-white p-5 rounded-2xl border-2 border-slate-200 transition flex flex-col justify-between">
                        <div>
                            <div class="flex items-center justify-between mb-2">
                                <span class="text-2xl">🏛️</span>
                                <span class="text-xs font-black px-2.5 py-1 rounded-full bg-purple-100 text-purple-700">₹99</span>
                            </div>
                            <div class="font-extrabold text-sm text-slate-900">Online Portal Filing</div>
                            <div class="text-xs text-slate-500 mt-1">SSP Scholarship, BMTC/KSRTC student passes.</div>
                        </div>
                    </div>

                    <div onclick="selectSoftware('Internship Report Structuring (IEEE / Margins / TOC)', 199, this)"
                         class="sw-card cursor-pointer bg-white p-5 rounded-2xl border-2 border-slate-200 transition flex flex-col justify-between">
                        <div>
                            <div class="flex items-center justify-between mb-2">
                                <span class="text-2xl">📑</span>
                                <span class="text-xs font-black px-2.5 py-1 rounded-full bg-purple-100 text-purple-700">₹199</span>
                            </div>
                            <div class="font-extrabold text-sm text-slate-900">Internship Report Structuring</div>
                            <div class="text-xs text-slate-500 mt-1">IEEE margins, table of contents, certificate pages.</div>
                        </div>
                    </div>

                    <div onclick="selectSoftware('Professional ATS Resume / CV Building', 149, this)"
                         class="sw-card cursor-pointer bg-white p-5 rounded-2xl border-2 border-slate-200 transition flex flex-col justify-between">
                        <div>
                            <div class="flex items-center justify-between mb-2">
                                <span class="text-2xl">📄</span>
                                <span class="text-xs font-black px-2.5 py-1 rounded-full bg-purple-100 text-purple-700">₹149</span>
                            </div>
                            <div class="font-extrabold text-sm text-slate-900">Professional ATS Resume / CV</div>
                            <div class="text-xs text-slate-500 mt-1">Clean single-page tech format, keyword optimized.</div>
                        </div>
                    </div>

                    <div onclick="selectSoftware('Research Paper / Thesis Formatting', 249, this)"
                         class="sw-card cursor-pointer bg-white p-5 rounded-2xl border-2 border-slate-200 transition flex flex-col justify-between">
                        <div>
                            <div class="flex items-center justify-between mb-2">
                                <span class="text-2xl">🔬</span>
                                <span class="text-xs font-black px-2.5 py-1 rounded-full bg-purple-100 text-purple-700">₹249</span>
                            </div>
                            <div class="font-extrabold text-sm text-slate-900">Research Paper / Thesis Formatting</div>
                            <div class="text-xs text-slate-500 mt-1">LaTeX or Word IEEE two-column, citations audit.</div>
                        </div>
                    </div>
                </div>

                <!-- Price Banner & CTA -->
                <div class="flex items-center justify-between bg-purple-50/70 border border-purple-100 p-5 rounded-2xl mb-4">
                    <div>
                        <div class="text-[11px] font-bold uppercase tracking-wider text-purple-600">Fixed Task Fee</div>
                        <div id="price-software-display" class="text-3xl font-black text-purple-700">₹99.00</div>
                    </div>
                    <button type="button" onclick="goToStep(3)"
                            class="py-3.5 px-6 rounded-xl bg-purple-600 hover:bg-purple-700 text-white font-extrabold text-sm shadow-md shadow-purple-500/20 active:scale-95 transition flex items-center gap-1.5">
                        <span>Continue</span>
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M9 5l7 7-7 7"></path></svg>
                    </button>
                </div>
            </div>

            <!-- ============================================================= -->
            <!-- SCREEN 3: FAST CONTACT & CHECKOUT                             -->
            <!-- ============================================================= -->
            <div id="screen-3" class="step-panel hidden">
                <div class="mb-5">
                    <button type="button" onclick="returnFromStep3()" class="text-xs font-bold text-slate-400 hover:text-indigo-600 transition flex items-center gap-1.5 mb-2">
                        <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M15 19l-7-7 7-7"></path></svg>
                        <span>Change Service Options</span>
                    </button>
                    <h2 class="text-2xl sm:text-3xl font-black text-slate-900 tracking-tight">
                        Where should our squad send the work?
                    </h2>
                    <p class="text-slate-500 text-xs sm:text-sm mt-1">Provide your details to initiate instant team dispatch.</p>
                </div>

                <div class="bg-white p-6 sm:p-7 rounded-3xl border border-slate-200/90 shadow-sm space-y-4 mb-4">
                    
                    <?php if ($currentUser): ?>
                        <div class="p-3 bg-indigo-50/80 rounded-2xl border border-indigo-100 flex items-center justify-between">
                            <div class="flex items-center gap-2 text-xs font-bold text-indigo-900">
                                <span class="text-sm">✨</span>
                                <span>Logged in as <b><?= htmlspecialchars($currentUser['name']) ?></b> (+<?= htmlspecialchars($currentUser['whatsapp_number']) ?>)</span>
                            </div>
                            <a href="auth.php?action=logout" class="text-[11px] font-semibold text-slate-500 hover:text-red-600 hover:underline">
                                Switch
                            </a>
                        </div>
                    <?php endif; ?>

                    <!-- Full Name -->
                    <div>
                        <label for="name" class="block text-xs font-extrabold uppercase tracking-wider text-slate-600 mb-1.5">
                            Your Full Name <span class="text-rose-500">*</span>
                        </label>
                        <input type="text" id="name" name="name" required placeholder="e.g. Bhuvan GM"
                               value="<?= htmlspecialchars($currentUser['name'] ?? '') ?>"
                               class="w-full px-4 py-3 rounded-xl border border-slate-300 focus:ring-2 focus:ring-indigo-500 focus:border-indigo-500 outline-none transition text-sm font-semibold">
                    </div>

                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                        <!-- WhatsApp Number -->
                        <div>
                            <label for="whatsapp_number" class="block text-xs font-extrabold uppercase tracking-wider text-slate-600 mb-1.5">
                                WhatsApp Number <span class="text-rose-500">*</span>
                            </label>
                            <div class="relative">
                                <span class="absolute inset-y-0 left-0 flex items-center pl-3.5 pointer-events-none text-slate-400 text-xs font-extrabold">
                                    +91
                                </span>
                                <input type="tel" id="whatsapp_number" name="whatsapp_number" required placeholder="9876543210" pattern="[0-9]{10}"
                                       value="<?= htmlspecialchars(substr($currentUser['whatsapp_number'] ?? '', -10)) ?>"
                                       class="w-full pl-11 pr-4 py-3 rounded-xl border border-slate-300 focus:ring-2 focus:ring-indigo-500 focus:border-indigo-500 outline-none transition text-sm font-semibold">
                            </div>
                        </div>

                        <!-- Hard Submission Deadline -->
                        <div>
                            <label for="deadline" class="block text-xs font-extrabold uppercase tracking-wider text-slate-600 mb-1.5">
                                Hard Deadline <span class="text-rose-500">*</span>
                            </label>
                            <input type="datetime-local" id="deadline" name="deadline" required
                                   class="w-full px-4 py-3 rounded-xl border border-slate-300 focus:ring-2 focus:ring-indigo-500 focus:border-indigo-500 outline-none transition text-sm font-semibold">
                        </div>
                    </div>

                    <?php if (!$currentUser): ?>
                        <!-- 4-Digit Portal PIN (For Account Creation / Access) -->
                        <div class="p-3.5 bg-slate-50 rounded-2xl border border-slate-100">
                            <div class="flex items-center justify-between mb-1">
                                <label for="user_pin" class="block text-xs font-extrabold uppercase tracking-wider text-slate-700">
                                    Create 4-Digit Portal PIN <span class="text-indigo-600 font-bold">(Optional)</span>
                                </label>
                                <span class="text-[10px] font-bold text-indigo-600">Track & Download</span>
                            </div>
                            <input type="password" id="user_pin" name="user_pin" maxlength="4" pattern="[0-9]{4}" inputmode="numeric" placeholder="e.g. 1234"
                                   class="w-full px-4 py-2.5 rounded-xl border border-slate-300 focus:ring-2 focus:ring-indigo-500 focus:border-indigo-500 outline-none transition text-sm font-semibold tracking-widest font-mono text-center">
                            <span class="text-[10px] text-slate-400 mt-1 block">
                                Choose 4 digits to sign in to your student dashboard anytime and download deliverables.
                            </span>
                        </div>
                    <?php endif; ?>

                    <!-- Strictly Optional File Upload -->
                    <div>
                        <div class="flex items-center justify-between mb-1.5">
                            <label class="block text-xs font-extrabold uppercase tracking-wider text-slate-600">
                                Reference or Draft (Optional)
                            </label>
                            <span class="text-[10px] font-bold text-slate-400">Skip if not ready</span>
                        </div>
                        <div class="relative border-2 border-dashed border-slate-200 hover:border-indigo-500 rounded-xl p-4 transition text-center bg-slate-50/50">
                            <input type="file" id="document" name="document" accept=".pdf,.docx,.zip,.png,.jpg,.jpeg"
                                   class="absolute inset-0 w-full h-full opacity-0 cursor-pointer z-10" onchange="updateFileLabel(this)">
                            <div class="text-xs text-slate-500 pointer-events-none" id="file-caption">
                                <span class="text-indigo-600 font-extrabold">Click to attach file</span> or drag here (PDF, DOCX, ZIP, Images up to 20MB)
                            </div>
                            <div class="text-[11px] text-slate-400 mt-1 pointer-events-none">
                                No file ready? You can send drafts directly on WhatsApp after checkout.
                            </div>
                        </div>
                    </div>

                    <!-- Summary Order Pill -->
                    <div class="flex items-center justify-between bg-slate-50 p-3.5 rounded-xl border border-slate-100 text-xs font-bold text-slate-700">
                        <span id="final-task-summary" class="truncate max-w-[240px] sm:max-w-xs text-slate-900 font-extrabold">
                            Standard A4 Sheet (20 pages)
                        </span>
                        <span id="final-price-summary" class="text-indigo-600 font-black text-sm">
                            ₹100.00
                        </span>
                    </div>
                </div>

                <!-- Error Display -->
                <div id="checkoutError" class="hidden p-4 rounded-xl bg-rose-50 border border-rose-200 text-rose-700 text-xs font-bold mb-4"></div>

                <!-- Primary CTA Button -->
                <button type="submit" id="submitPaymentBtn"
                        class="w-full py-4 px-6 rounded-2xl bg-indigo-600 hover:bg-indigo-700 text-white font-black text-base shadow-lg shadow-indigo-500/25 active:scale-[0.99] transition flex items-center justify-center gap-2">
                    <span id="submitBtnText">Proceed to Payment (Razorpay)</span>
                    <svg id="submitSpinner" class="hidden animate-spin h-5 w-5 text-white" fill="none" viewBox="0 0 24 24"><circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle><path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8v8H4z"></path></svg>
                </button>
            </div>

        </form>
    </main>

    <!-- Tiny Bottom Bar -->
    <footer class="w-full max-w-4xl mx-auto px-6 py-4 flex items-center justify-between text-[11px] font-semibold text-slate-400 shrink-0">
        <span>© <?= date('Y') ?> Mouse. Student Peer Network</span>
        <span class="flex items-center gap-1.5">
            <span class="w-1.5 h-1.5 rounded-full bg-emerald-500"></span>
            Peer Dispatch Squad Online
        </span>
    </footer>

    <!-- Typeform Stepper Controller & Payment Integration -->
    <script>
        // State Machine variables
        let currentStep = 1;
        let selectedCategory = 'hardware';
        let hwRate = 5;
        let hwTitle = 'Standard A4 Sheet';
        let pageCount = 20;

        let swTitle = 'Online Portal Filing (SSP Scholarship / Bus Pass)';
        let swPrice = 99;

        // Auto-configure min deadline (now + 1 hour)
        const deadlineInput = document.getElementById('deadline');
        const now = new Date();
        now.setHours(now.getHours() + 1);
        deadlineInput.min = new Date(now.getTime() - now.getTimezoneOffset() * 60000).toISOString().slice(0, 16);

        function goToStep(step) {
            currentStep = step;

            // Panels
            const s1 = document.getElementById('screen-1');
            const s2a = document.getElementById('screen-2a');
            const s2b = document.getElementById('screen-2b');
            const s3 = document.getElementById('screen-3');

            // Hide all
            [s1, s2a, s2b, s3].forEach(el => {
                el.classList.add('hidden');
                el.classList.remove('step-active');
            });

            // Update Progress Bar
            const bar1 = document.getElementById('bar-1');
            const bar2 = document.getElementById('bar-2');
            const bar3 = document.getElementById('bar-3');
            const label = document.getElementById('step-label');

            bar1.className = "w-7 sm:w-10 h-1.5 rounded-full bg-indigo-600 transition-all duration-300";
            bar2.className = step >= 2 ? "w-7 sm:w-10 h-1.5 rounded-full bg-indigo-600 transition-all duration-300" : "w-7 sm:w-10 h-1.5 rounded-full bg-slate-200 transition-all duration-300";
            bar3.className = step === 3 ? "w-7 sm:w-10 h-1.5 rounded-full bg-indigo-600 transition-all duration-300" : "w-7 sm:w-10 h-1.5 rounded-full bg-slate-200 transition-all duration-300";
            label.textContent = `${step}/3`;

            // Show active panel
            if (step === 1) {
                s1.classList.remove('hidden');
                setTimeout(() => s1.classList.add('step-active'), 10);
            } else if (step === 2) {
                const target = (selectedCategory === 'hardware') ? s2a : s2b;
                target.classList.remove('hidden');
                setTimeout(() => target.classList.add('step-active'), 10);
            } else if (step === 3) {
                syncFinalSummary();
                s3.classList.remove('hidden');
                setTimeout(() => s3.classList.add('step-active'), 10);
            }
        }

        function chooseCategory(cat) {
            selectedCategory = cat;
            document.getElementById('category').value = cat;
            goToStep(2);
        }

        function returnFromStep3() {
            goToStep(2);
        }

        // --- Hardware Actions ---
        function selectHardware(id, rate, title) {
            hwRate = rate;
            hwTitle = title;
            document.querySelectorAll('.hw-card').forEach(c => c.classList.remove('selected-card'));
            const el = document.getElementById('hw-' + id);
            if (el) el.classList.add('selected-card');
            calcHardware();
        }

        function changePages(delta) {
            const input = document.getElementById('page_count');
            let val = parseInt(input.value || 20) + delta;
            if (val < 5) val = 5;
            if (val > 200) val = 200;
            input.value = val;
            pageCount = val;
            calcHardware();
        }

        function updatePageCount(val) {
            let num = parseInt(val);
            if (isNaN(num) || num < 5) num = 5;
            if (num > 200) num = 200;
            pageCount = num;
            calcHardware();
        }

        function calcHardware() {
            const total = hwRate * pageCount;
            document.getElementById('price-hardware-display').textContent = `₹${total.toFixed(2)}`;
            syncFinalSummary();
        }

        // --- Software Actions ---
        function selectSoftware(title, price, el) {
            swTitle = title;
            swPrice = price;
            document.querySelectorAll('.sw-card').forEach(c => c.classList.remove('selected-card'));
            if (el) el.classList.add('selected-card');
            document.getElementById('price-software-display').textContent = `₹${price.toFixed(2)}`;
            syncFinalSummary();
        }

        function syncFinalSummary() {
            let title = '';
            let amount = 0;

            if (selectedCategory === 'hardware') {
                amount = hwRate * pageCount;
                title = `${hwTitle} (${pageCount} pages)`;
            } else {
                amount = swPrice;
                title = swTitle;
            }

            document.getElementById('service_title').value = title;
            document.getElementById('total_amount').value = amount.toFixed(2);
            document.getElementById('final-task-summary').textContent = title;
            document.getElementById('final-price-summary').textContent = `₹${amount.toFixed(2)}`;
        }

        function updateFileLabel(input) {
            const caption = document.getElementById('file-caption');
            if (input.files && input.files[0]) {
                const file = input.files[0];
                const sizeMB = (file.size / (1024 * 1024)).toFixed(2);
                caption.innerHTML = `Attached: <span class="font-extrabold text-indigo-700">${file.name}</span> (${sizeMB} MB)`;
            } else {
                caption.innerHTML = `<span class="text-indigo-600 font-extrabold">Click to attach file</span> or drag here`;
            }
        }

        // --- Form Submission & Razorpay Checkout ---
        const form = document.getElementById('typeformOrder');
        const submitBtn = document.getElementById('submitPaymentBtn');
        const submitBtnText = document.getElementById('submitBtnText');
        const submitSpinner = document.getElementById('submitSpinner');
        const checkoutError = document.getElementById('checkoutError');

        form.addEventListener('submit', async function(e) {
            e.preventDefault();
            checkoutError.classList.add('hidden');
            checkoutError.textContent = '';

            // Loading state
            setLoading(true, 'Initializing Secure Order...');
            const formData = new FormData(form);

            try {
                const response = await fetch('create_order.php', {
                    method: 'POST',
                    body: formData
                });

                const data = await response.json();
                if (!response.ok || !data.success) {
                    throw new Error(data.message || 'Order initialization failed.');
                }

                // Sandbox fallback simulation
                if (data.is_mock) {
                    setLoading(true, 'Sandbox Testing...');
                    setTimeout(async () => {
                        const confirmed = confirm(`[SANDBOX TEST MODE]\n\nSimulate payment of ₹${data.amount} for Order ${data.order_reference}?`);
                        if (confirmed) {
                            await verifyPaymentOnServer({
                                razorpay_order_id: data.razorpay_order_id,
                                razorpay_payment_id: 'pay_mock_' + Math.random().toString(36).substring(2, 9),
                                razorpay_signature: 'mock_signature_verified',
                                order_reference: data.order_reference
                            });
                        } else {
                            setLoading(false);
                        }
                    }, 250);
                    return;
                }

                // Production Razorpay Modal Checkout
                const options = {
                    key: data.key,
                    amount: data.amount,
                    currency: data.currency || "INR",
                    name: "Mouse.",
                    description: data.service_title,
                    order_id: data.razorpay_order_id,
                    prefill: {
                        name: data.user_name,
                        contact: data.user_whatsapp
                    },
                    theme: {
                        color: "#4f46e5"
                    },
                    handler: async function (resp) {
                        setLoading(true, 'Verifying Payment & Notifying Squad...');
                        await verifyPaymentOnServer({
                            razorpay_order_id: resp.razorpay_order_id,
                            razorpay_payment_id: resp.razorpay_payment_id,
                            razorpay_signature: resp.razorpay_signature,
                            order_reference: data.order_reference
                        });
                    },
                    modal: {
                        ondismiss: function() {
                            setLoading(false);
                        }
                    }
                };

                const rzp = new Razorpay(options);
                rzp.on('payment.failed', function (resp){
                    showCheckoutError(resp.error.description || 'Payment was declined or cancelled.');
                    setLoading(false);
                });
                rzp.open();

            } catch (err) {
                showCheckoutError(err.message);
                setLoading(false);
            }
        });

        async function verifyPaymentOnServer(payload) {
            try {
                const res = await fetch('verify_payment.php', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json' },
                    body: JSON.stringify(payload)
                });
                const result = await res.json();
                if (!res.ok || result.status !== 'success') {
                    throw new Error(result.message || 'Payment verification failed.');
                }
                window.location.href = result.redirect || `dashboard.php?order_ref=${encodeURIComponent(payload.order_reference)}`;
            } catch (err) {
                showCheckoutError(err.message);
                setLoading(false);
            }
        }

        function setLoading(isLoading, text = 'Proceed to Payment (Razorpay)') {
            submitBtn.disabled = isLoading;
            if (isLoading) {
                submitBtnText.textContent = text;
                submitSpinner.classList.remove('hidden');
            } else {
                submitBtnText.textContent = 'Proceed to Payment (Razorpay)';
                submitSpinner.classList.add('hidden');
            }
        }

        function showCheckoutError(msg) {
            checkoutError.textContent = msg;
            checkoutError.classList.remove('hidden');
        }

        // Initialize state
        calcHardware();
    </script>
</body>
</html>
