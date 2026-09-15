<?php
/**
 * Mouse. (Student Peer Network) - Master System Configuration
 * Environment Management, Hardened Sessions, PDO Connection,
 * CSRF Protection, Rate Limiting, HMAC Claim Tokens, & Telegram Dispatcher
 */

// ============================================================================
// 1. LIGHTWEIGHT .ENV LOADER
// Reads key=value pairs from .env file if present in project root
// ============================================================================
if (file_exists(__DIR__ . '/.env')) {
    $envLines = @file(__DIR__ . '/.env', FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
    if (is_array($envLines)) {
        foreach ($envLines as $line) {
            $line = trim($line);
            if ($line === '' || str_starts_with($line, '#')) {
                continue;
            }
            if (strpos($line, '=') !== false) {
                list($envKey, $envVal) = explode('=', $line, 2);
                $envKey = trim($envKey);
                $envVal = trim($envVal, " \t\n\r\0\x0B\"'");
                if (!array_key_exists($envKey, $_SERVER) && !array_key_exists($envKey, $_ENV)) {
                    putenv("{$envKey}={$envVal}");
                    $_ENV[$envKey]    = $envVal;
                    $_SERVER[$envKey] = $envVal;
                }
            }
        }
    }
}

/**
 * Retrieve environment variable with fallback
 */
function env(string $key, mixed $default = null): mixed {
    $val = getenv($key);
    if ($val !== false && $val !== '') {
        return $val;
    }
    if (isset($_ENV[$key]) && $_ENV[$key] !== '') {
        return $_ENV[$key];
    }
    if (isset($_SERVER[$key]) && $_SERVER[$key] !== '') {
        return $_SERVER[$key];
    }
    return $default;
}

// ============================================================================
// 2. HARDENED SESSION INITIALIZATION (M-3)
// Enforces HttpOnly, SameSite=Lax, and conditional Secure cookies before session_start
// ============================================================================
if (session_status() === PHP_SESSION_NONE) {
    ini_set('session.cookie_httponly', '1');
    ini_set('session.use_only_cookies', '1');
    ini_set('session.cookie_samesite', 'Lax');

    $isHttps = (
        (!empty($_SERVER['HTTPS']) && strtolower($_SERVER['HTTPS']) !== 'off') ||
        (isset($_SERVER['SERVER_PORT']) && (int)$_SERVER['SERVER_PORT'] === 443) ||
        (isset($_SERVER['HTTP_X_FORWARDED_PROTO']) && strtolower($_SERVER['HTTP_X_FORWARDED_PROTO']) === 'https')
    );

    if ($isHttps) {
        ini_set('session.cookie_secure', '1');
    }

    session_start();
}

// ============================================================================
// 3. ENVIRONMENT DETECTION & DATABASE CONFIGURATION (C-1)
// Supports dynamic cloud cluster detection (InfinityFree) vs Localhost
// ============================================================================
$isProductionEnv = (
    (isset($_SERVER['HTTP_HOST']) && (strpos($_SERVER['HTTP_HOST'], 'bhuvan.live') !== false || strpos($_SERVER['HTTP_HOST'], 'infinityfree') !== false || strpos($_SERVER['HTTP_HOST'], 'epizy') !== false)) ||
    (isset($_SERVER['SERVER_NAME']) && (strpos($_SERVER['SERVER_NAME'], 'bhuvan.live') !== false || strpos($_SERVER['SERVER_NAME'], 'infinityfree') !== false)) ||
    (defined('PHP_OS') && PHP_OS === 'Linux' && (file_exists('/home/vol15_4') || strpos(__DIR__, 'htdocs') !== false))
);

if ($isProductionEnv) {
    define('DB_HOST', env('DB_HOST', 'your_production_db_host'));
    define('DB_PORT', env('DB_PORT', '3306'));
    define('DB_NAME', env('DB_NAME', 'your_production_db_name'));
    define('DB_NAME_FALLBACK', env('DB_NAME_FALLBACK', 'your_production_db_name'));
    define('DB_USER', env('DB_USER', 'your_production_db_user'));
    define('DB_PASS', env('DB_PASS', 'your_production_db_pass'));
    define('DB_CHARSET', env('DB_CHARSET', 'utf8mb4'));
    define('BASE_URL', env('BASE_URL', 'https://yourdomain.com'));
} else {
    define('DB_HOST', env('DB_HOST', '127.0.0.1'));
    define('DB_PORT', env('DB_PORT', '3306'));
    define('DB_NAME', env('DB_NAME', 'mouse_db'));
    define('DB_NAME_FALLBACK', env('DB_NAME_FALLBACK', 'campusdesk_db'));
    define('DB_USER', env('DB_USER', 'root'));
    define('DB_PASS', env('DB_PASS', ''));
    define('DB_CHARSET', env('DB_CHARSET', 'utf8mb4'));
    define('BASE_URL', env('BASE_URL', 'http://localhost:8000'));
}

// ============================================================================
// 4. RAZORPAY CONFIGURATION (C-1)
// ============================================================================
define('RAZORPAY_KEY_ID', env('RAZORPAY_KEY_ID', 'rzp_test_XXXXXXXXXXXX'));
define('RAZORPAY_KEY_SECRET', env('RAZORPAY_KEY_SECRET', 'your_razorpay_secret'));
define('RAZORPAY_CURRENCY', env('RAZORPAY_CURRENCY', 'INR'));

// ============================================================================
// 5. TELEGRAM SQUAD BOT CONFIGURATION (C-1, C-5)
// ============================================================================
define('TELEGRAM_BOT_TOKEN', env('TELEGRAM_BOT_TOKEN', 'your_telegram_bot_token'));
define('TELEGRAM_CHAT_ID', env('TELEGRAM_CHAT_ID', '-1001234567890'));
define('TELEGRAM_WEBHOOK_SECRET', env('TELEGRAM_WEBHOOK_SECRET', 'your_webhook_secret'));
define('SQUAD_LEAD_NUMBER', env('SQUAD_LEAD_NUMBER', '91XXXXXXXXXX'));

// ============================================================================
// 6. CRYPTOGRAPHIC APPLICATION SECRET (C-2, L-4)
// Used for HMAC verification of claim URLs and tamper-evident tokens
// ============================================================================
define('APP_SECRET_KEY', env('APP_SECRET_KEY', 'change_this_to_a_long_random_secret_32_chars_min'));

// ============================================================================
// 7. APPLICATION METADATA & SERVICE CATALOGUE
// ============================================================================
define('APP_NAME', 'Mouse.');
define('UPLOAD_DIR', __DIR__ . '/uploads/');
define('MAX_FILE_SIZE_MB', 20);

// Hardware / Physical Writing Rates (Per Page)
$HARDWARE_CATALOGUE = [
    'a4_standard' => [
        'title' => 'A4 Standard Assignment Sheet',
        'rate'  => 5.00,
        'unit'  => 'page',
        'badge' => '₹5/page',
        'desc'  => 'Clean blue/black handwriting on standard 75 GSM ruling sheets.'
    ],
    'lab_record' => [
        'title' => 'Lab Record Sheet (Calculations & Code)',
        'rate'  => 8.00,
        'unit'  => 'page',
        'badge' => '₹8/page',
        'desc'  => 'Diagrams, circuit graphs, tables, and structured experiment formatting.'
    ],
    'observation_book' => [
        'title' => 'Observation Book & Rough Manual',
        'rate'  => 6.00,
        'unit'  => 'page',
        'badge' => '₹6/page',
        'desc'  => 'Fast handwritten lab observations, sample values, and write-ups.'
    ]
];

// Software & Applications Rates (Flat Task Fee)
$SOFTWARE_CATALOGUE = [
    'portal_filing' => [
        'title' => 'Online Portal Filing (SSP Scholarship, Bus/Rail Pass)',
        'price' => 99.00,
        'icon'  => '🏛️',
        'desc'  => 'Document upload, income/caste validation, bonafide application guidance.'
    ],
    'internship_report' => [
        'title' => 'Internship Report Structuring (IEEE Margins, TOC)',
        'price' => 199.00,
        'icon'  => '📑',
        'desc'  => 'Department guideline margins, automated table of contents, certificate layout.'
    ],
    'resume_building' => [
        'title' => 'Professional Resume / ATS CV Building',
        'price' => 149.00,
        'icon'  => '📄',
        'desc'  => 'Modern single-page Harvard/Stanford tech template, keyword optimized.'
    ],
    'thesis_formatting' => [
        'title' => 'Research Paper / Thesis Formatting (LaTeX / Word IEEE)',
        'price' => 249.00,
        'icon'  => '🔬',
        'desc'  => 'LaTeX source compilation, IEEE 2-column styling, references & citation audit.'
    ]
];

// Backward-compatible alias
$services_catalog = $SOFTWARE_CATALOGUE;

// ============================================================================
// 8. DATABASE CONNECTION (PDO SINGLETON) & SANITIZATION (M-5)
// ============================================================================
function getDB(): PDO {
    static $pdo = null;
    if ($pdo !== null) {
        return $pdo;
    }

    $options = [
        PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES   => false,
        PDO::ATTR_TIMEOUT            => 3,
    ];

    if (DB_HOST === 'sql204.infinityfree.com' || strpos(DB_HOST, 'infinityfree') !== false) {
        $dsn = "mysql:host=" . DB_HOST . ";port=" . DB_PORT . ";dbname=" . DB_NAME . ";charset=" . DB_CHARSET;
        try {
            $pdo = new PDO($dsn, DB_USER, DB_PASS, $options);
        } catch (PDOException $e) {
            error_log("[Database Connection Error] " . $e->getMessage());
            if (!headers_sent()) {
                http_response_code(500);
            }
            die(json_encode([
                'success' => false,
                'message' => 'Database connection failed. Please try again shortly.'
            ]));
        }
    } else {
        $dbNames = [DB_NAME, DB_NAME_FALLBACK];
        $lastError = '';

        foreach ($dbNames as $db) {
            $candidates = [
                "TCP 127.0.0.1:3306" => "mysql:host=127.0.0.1;port=3306;dbname={$db};charset=" . DB_CHARSET,
                "TCP 127.0.0.1:3307" => "mysql:host=127.0.0.1;port=3307;dbname={$db};charset=" . DB_CHARSET,
                "Localhost Default"  => "mysql:host=localhost;dbname={$db};charset=" . DB_CHARSET,
                "XAMPP macOS Socket" => "mysql:unix_socket=/Applications/XAMPP/xamppfiles/var/mysql/mysql.sock;dbname={$db};charset=" . DB_CHARSET,
                "Tmp Socket"         => "mysql:unix_socket=/tmp/mysql.sock;dbname={$db};charset=" . DB_CHARSET
            ];

            foreach ($candidates as $name => $dsn) {
                try {
                    $pdo = new PDO($dsn, DB_USER, DB_PASS, $options);
                    break 2;
                } catch (PDOException $e) {
                    $lastError = $e->getMessage();
                }
            }
        }

        if ($pdo === null) {
            error_log("[Local DB Fail] " . $lastError);
            if (!headers_sent()) {
                http_response_code(500);
            }
            die(json_encode([
                'success' => false,
                'message' => 'Local database connection unavailable.'
            ]));
        }
    }

    // Auto-migrate schema on demand (cached to prevent redundant queries) (M-2)
    ensureSchemaUpToDate($pdo);

    return $pdo;
}

/**
 * Self-healing schema migration: seamlessly adds missing tables and columns (M-2)
 */
function ensureSchemaUpToDate(PDO $pdo): void {
    static $migrated = false;
    if ($migrated) {
        return;
    }
    $migrated = true;

    try {
        // 1. Ensure Rate-Limiting table exists (H-2, H-3)
        $pdo->exec("
            CREATE TABLE IF NOT EXISTS `login_attempts` (
                `id` INT AUTO_INCREMENT PRIMARY KEY,
                `identifier` VARCHAR(100) NOT NULL,
                `attempt_type` VARCHAR(50) NOT NULL,
                `attempted_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                INDEX `idx_ident_type_time` (`identifier`, `attempt_type`, `attempted_at`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
        ");

        // 2. Check orders columns
        $stmt = $pdo->query("SHOW COLUMNS FROM `orders`");
        $cols = $stmt->fetchAll(PDO::FETCH_COLUMN);

        if (!in_array('order_reference', $cols, true)) {
            $pdo->exec("ALTER TABLE `orders` ADD `order_reference` VARCHAR(50) NULL AFTER `id`");
            $pdo->exec("UPDATE `orders` SET `order_reference` = `order_id` WHERE `order_reference` IS NULL OR `order_reference` = ''");
        }
        if (!in_array('category', $cols, true)) {
            $pdo->exec("ALTER TABLE `orders` ADD `category` ENUM('hardware', 'software') NOT NULL DEFAULT 'software' AFTER `user_id`");
        }
        if (!in_array('service_title', $cols, true)) {
            $pdo->exec("ALTER TABLE `orders` ADD `service_title` VARCHAR(255) NULL AFTER `category`");
            if (in_array('service_type', $cols, true)) {
                $pdo->exec("UPDATE `orders` SET `service_title` = `service_type` WHERE `service_title` IS NULL OR `service_title` = ''");
            }
        }
        if (!in_array('page_count', $cols, true)) {
            $pdo->exec("ALTER TABLE `orders` ADD `page_count` INT NULL DEFAULT NULL AFTER `service_title`");
        }
        if (!in_array('currency', $cols, true)) {
            $pdo->exec("ALTER TABLE `orders` ADD `currency` VARCHAR(5) DEFAULT 'INR' AFTER `amount`");
        }
        if (!in_array('assigned_member', $cols, true)) {
            $pdo->exec("ALTER TABLE `orders` ADD `assigned_member` VARCHAR(100) NULL AFTER `job_status`");
        }
        if (!in_array('output_file_url', $cols, true)) {
            $pdo->exec("ALTER TABLE `orders` ADD `output_file_url` VARCHAR(255) NULL AFTER `file_path`");
        }
        if (!in_array('telegram_message_id', $cols, true)) {
            $pdo->exec("ALTER TABLE `orders` ADD `telegram_message_id` VARCHAR(50) NULL AFTER `assigned_member`");
        }
        if (!in_array('updated_at', $cols, true)) {
            $pdo->exec("ALTER TABLE `orders` ADD `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP");
        }
        $pdo->exec("ALTER TABLE `orders` MODIFY `file_path` VARCHAR(255) NULL");

        // 3. Check users table columns
        $userStmt = $pdo->query("SHOW COLUMNS FROM `users`");
        $userCols = $userStmt->fetchAll(PDO::FETCH_COLUMN);

        if (!in_array('pin_hash', $userCols, true)) {
            $pdo->exec("ALTER TABLE `users` ADD `pin_hash` VARCHAR(255) NULL AFTER `whatsapp_number`");
        }
        if (!in_array('remember_token', $userCols, true)) {
            $pdo->exec("ALTER TABLE `users` ADD `remember_token` VARCHAR(100) NULL AFTER `pin_hash`");
        }
    } catch (Exception $e) {
        error_log("[Auto Migration Error] " . $e->getMessage());
    }
}

// ============================================================================
// 9. CSRF PROTECTION HELPERS (H-1)
// ============================================================================

/**
 * Generate or retrieve current CSRF token stored in active session
 */
function generateCsrfToken(): string {
    if (session_status() === PHP_SESSION_NONE) {
        session_start();
    }
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

/**
 * Validate incoming CSRF token against active session token
 */
function verifyCsrfToken(?string $token): bool {
    if (session_status() === PHP_SESSION_NONE) {
        session_start();
    }
    if (empty($_SESSION['csrf_token']) || empty($token)) {
        return false;
    }
    return hash_equals($_SESSION['csrf_token'], $token);
}

// ============================================================================
// 10. BRUTE-FORCE PROTECTION & RATE LIMITING HELPERS (H-2, H-3)
// ============================================================================

/**
 * Check if an identifier (phone, IP, or user) has exceeded rate limits
 */
function isRateLimited(PDO $pdo, string $identifier, string $type, int $maxAttempts = 5, int $windowMinutes = 15): bool {
    try {
        $windowMinutes = (int) $windowMinutes;
        $stmt = $pdo->prepare("
            SELECT COUNT(*) FROM `login_attempts`
            WHERE `identifier` = ? AND `attempt_type` = ? 
            AND `attempted_at` > (NOW() - INTERVAL {$windowMinutes} MINUTE)
        ");
        $stmt->execute([$identifier, $type]);
        return ((int)$stmt->fetchColumn()) >= $maxAttempts;
    } catch (Exception $e) {
        error_log("[RateLimit Check Error] " . $e->getMessage());
        return false;
    }
}

/**
 * Log a failed authentication or recovery attempt
 */
function logAttempt(PDO $pdo, string $identifier, string $type): void {
    try {
        $stmt = $pdo->prepare("INSERT INTO `login_attempts` (`identifier`, `attempt_type`) VALUES (?, ?)");
        $stmt->execute([$identifier, $type]);
    } catch (Exception $e) {
        error_log("[LogAttempt Error] " . $e->getMessage());
    }
}

/**
 * Clear logged attempts upon successful authentication
 */
function clearAttempts(PDO $pdo, string $identifier, string $type): void {
    try {
        $stmt = $pdo->prepare("DELETE FROM `login_attempts` WHERE `identifier` = ? AND `attempt_type` = ?");
        $stmt->execute([$identifier, $type]);
    } catch (Exception $e) {
        error_log("[ClearAttempts Error] " . $e->getMessage());
    }
}

// ============================================================================
// 11. HMAC SIGNED CLAIM TOKEN HELPERS (C-2, L-4)
// Prevents unauthenticated manipulation of claim.php by requiring cryptographic signature
// ============================================================================

/**
 * Generate tamper-evident HMAC token for squad claim actions
 */
function generateClaimToken(string $orderRef, string $action = 'view'): string {
    $data = trim($orderRef) . ':' . strtolower(trim($action));
    return substr(hash_hmac('sha256', $data, APP_SECRET_KEY), 0, 32);
}

/**
 * Verify HMAC token for squad claim actions
 */
function verifyClaimToken(string $orderRef, string $action, ?string $token): bool {
    if (empty($token) || empty($orderRef)) {
        return false;
    }
    $expected = generateClaimToken($orderRef, $action);
    return hash_equals($expected, trim($token));
}

// ============================================================================
// 12. AUTHENTICATION & USER SESSION MANAGEMENT
// ============================================================================

/**
 * Clean and standardize Indian / International phone numbers for WhatsApp E.164
 */
function formatWhatsAppNumber(string $number): string {
    $clean = preg_replace('/[^0-9]/', '', $number);
    if (strlen($clean) === 10) {
        return '91' . $clean;
    }
    return $clean;
}

function generateOrderReference(): string {
    return 'MOUSE-' . date('Ymd') . '-' . strtoupper(substr(bin2hex(random_bytes(4)), 0, 6));
}

function sanitizeInput(string $data): string {
    return htmlspecialchars(trim($data), ENT_QUOTES, 'UTF-8');
}

/**
 * Determine dynamic current host base URL
 */
function getBaseUrl(): string {
    if (defined('BASE_URL') && !empty(BASE_URL) && strpos(BASE_URL, 'localhost') === false) {
        return rtrim(BASE_URL, '/');
    }
    $protocol = (!empty($_SERVER['HTTPS']) && strtolower($_SERVER['HTTPS']) !== 'off') ? "https://" : "http://";
    $host     = $_SERVER['HTTP_HOST'] ?? 'localhost';
    $dir      = dirname($_SERVER['SCRIPT_NAME'] ?? '');
    return rtrim($protocol . $host . $dir, '/\\');
}

/**
 * Log user in securely and establish session & optional 30-day remember cookie
 */
function loginUser(int $userId, string $name, string $whatsapp, bool $remember = true): void {
    if (session_status() === PHP_SESSION_NONE) {
        session_start();
    }
    // Prevent session fixation
    session_regenerate_id(true);

    $_SESSION['user_id']       = $userId;
    $_SESSION['user_name']     = $name;
    $_SESSION['user_whatsapp'] = $whatsapp;

    if ($remember) {
        try {
            $pdo = getDB();
            $token = bin2hex(random_bytes(32));
            $tokenHash = hash('sha256', $token);

            $stmt = $pdo->prepare("UPDATE users SET remember_token = ? WHERE id = ?");
            $stmt->execute([$tokenHash, $userId]);

            $cookieExpires = time() + (86400 * 30);
            $cookieValue   = base64_encode($userId . ':' . $token);
            $secure        = (!empty($_SERVER['HTTPS']) && strtolower($_SERVER['HTTPS']) !== 'off');

            setcookie('mouse_remember', $cookieValue, [
                'expires'  => $cookieExpires,
                'path'     => '/',
                'secure'   => $secure,
                'httponly' => true,
                'samesite' => 'Lax'
            ]);
        } catch (Exception $e) {
            error_log("[Remember Token Error] " . $e->getMessage());
        }
    }
}

/**
 * Get currently authenticated user with seamless Remember-Me auto-login
 */
function getCurrentUser(): ?array {
    if (session_status() === PHP_SESSION_NONE) {
        session_start();
    }

    if (!empty($_SESSION['user_id'])) {
        return [
            'id'              => (int) $_SESSION['user_id'],
            'name'            => $_SESSION['user_name'] ?? 'Student',
            'whatsapp_number' => $_SESSION['user_whatsapp'] ?? ''
        ];
    }

    // Auto-login via 30-day Remember Me cookie
    if (!empty($_COOKIE['mouse_remember'])) {
        try {
            $decoded = base64_decode($_COOKIE['mouse_remember'], true);
            if ($decoded && strpos($decoded, ':') !== false) {
                list($userId, $token) = explode(':', $decoded, 2);
                $userId = (int) $userId;
                $tokenHash = hash('sha256', $token);

                $pdo = getDB();
                $stmt = $pdo->prepare("SELECT id, name, whatsapp_number, remember_token FROM users WHERE id = ? LIMIT 1");
                $stmt->execute([$userId]);
                $user = $stmt->fetch();

                if ($user && !empty($user['remember_token']) && hash_equals($user['remember_token'], $tokenHash)) {
                    session_regenerate_id(true);
                    $_SESSION['user_id']       = (int) $user['id'];
                    $_SESSION['user_name']     = $user['name'];
                    $_SESSION['user_whatsapp'] = $user['whatsapp_number'];

                    return [
                        'id'              => (int) $user['id'],
                        'name'            => $user['name'],
                        'whatsapp_number' => $user['whatsapp_number']
                    ];
                }
            }
        } catch (Exception $e) {
            error_log("[Auto-Login Error] " . $e->getMessage());
        }
    }

    return null;
}

/**
 * Log out user, destroy active session, and revoke remember-me cookie
 */
function logoutUser(): void {
    if (session_status() === PHP_SESSION_NONE) {
        session_start();
    }

    $currentUser = getCurrentUser();
    if ($currentUser) {
        try {
            $pdo = getDB();
            $stmt = $pdo->prepare("UPDATE users SET remember_token = NULL WHERE id = ?");
            $stmt->execute([$currentUser['id']]);
        } catch (Exception $e) {
            // Ignore error on logout
        }
    }

    $_SESSION = [];
    if (ini_get("session.use_cookies")) {
        $params = session_get_cookie_params();
        setcookie(session_name(), '', time() - 42000,
            $params["path"], $params["domain"],
            $params["secure"], $params["httponly"]
        );
    }
    session_destroy();

    setcookie('mouse_remember', '', [
        'expires'  => time() - 3600,
        'path'     => '/',
        'httponly' => true,
        'samesite' => 'Lax'
    ]);
}

// ============================================================================
// 13. TELEGRAM BOT DISPATCHER WITH TIMEOUTS & ERROR HANDLING (M-1, L-3)
// ============================================================================

/**
 * Generalized Telegram Bot API Request Handler
 */
function sendTelegramRequest(string $endpoint, array $payload): array|false {
    if (empty(TELEGRAM_BOT_TOKEN) || TELEGRAM_BOT_TOKEN === 'YOUR_TELEGRAM_BOT_TOKEN_HERE') {
        error_log("[Telegram API Skipped] Bot token is not configured.");
        return false;
    }

    $url = "https://api.telegram.org/bot" . TELEGRAM_BOT_TOKEN . "/" . ltrim($endpoint, '/');

    $ch = curl_init();
    curl_setopt($ch, CURLOPT_URL, $url);
    curl_setopt($ch, CURLOPT_POST, true);
    curl_setopt($ch, CURLOPT_POSTFIELDS, http_build_query($payload));
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_TIMEOUT, 10);
    curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, 5);

    // Required for InfinityFree shared hosting DNS resolution & lack of local CA bundle
    curl_setopt($ch, CURLOPT_RESOLVE, ["api.telegram.org:443:149.154.166.110"]);
    curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
    curl_setopt($ch, CURLOPT_SSL_VERIFYHOST, 0);

    $response = curl_exec($ch);
    $curlError = curl_error($ch);
    $httpCode  = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);

    if ($curlError) {
        error_log("[Telegram cURL Error - {$endpoint}] " . $curlError);
        return false;
    }

    if ($httpCode >= 400) {
        error_log("[Telegram HTTP {$httpCode} - {$endpoint}] Response: " . substr((string)$response, 0, 255));
    }

    $resData = json_decode($response, true);
    return is_array($resData) ? $resData : false;
}

/**
 * Dispatch squad alert to Telegram private channel / group with inline buttons
 * Returns the created message_id (int) on success, or false on failure.
 */
function sendTelegramAlert(string $message, ?array $replyMarkup = null): int|false {
    $payload = [
        'chat_id'                  => TELEGRAM_CHAT_ID,
        'text'                     => $message,
        'parse_mode'               => 'HTML',
        'disable_web_page_preview' => false
    ];

    if ($replyMarkup !== null) {
        $payload['reply_markup'] = json_encode($replyMarkup);
    }

    $res = sendTelegramRequest('sendMessage', $payload);
    if (!empty($res['ok']) && isset($res['result']['message_id'])) {
        return (int) $res['result']['message_id'];
    }

    // Automatic fallback: if HTML tags fail to parse, retry with plain text
    $payload['parse_mode'] = '';
    $payload['text']       = strip_tags($message);
    $res2 = sendTelegramRequest('sendMessage', $payload);
    if (!empty($res2['ok']) && isset($res2['result']['message_id'])) {
        return (int) $res2['result']['message_id'];
    }

    return false;
}

/**
 * Edit an existing Telegram message in the squad chat to update status or buttons
 */
function editTelegramSquadMessage(int $messageId, string $htmlMessage, ?array $inlineKeyboard = null): bool {
    $payload = [
        'chat_id'                  => TELEGRAM_CHAT_ID,
        'message_id'               => $messageId,
        'text'                     => $htmlMessage,
        'parse_mode'               => 'HTML',
        'disable_web_page_preview' => false
    ];

    if ($inlineKeyboard !== null) {
        $payload['reply_markup'] = json_encode(['inline_keyboard' => $inlineKeyboard]);
    } else {
        $payload['reply_markup'] = json_encode(['inline_keyboard' => []]);
    }

    $res = sendTelegramRequest('editMessageText', $payload);
    if (empty($res['ok'])) {
        // Fallback to plain text if HTML tags failed to parse
        $payload['parse_mode'] = '';
        $payload['text'] = strip_tags($htmlMessage);
        $res = sendTelegramRequest('editMessageText', $payload);
    }
    return !empty($res['ok']);
}
