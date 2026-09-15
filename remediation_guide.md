# 🛠 Mouse. Platform — Remediation Guide (High / Medium / Low Findings)

> **Companion to:** `security_audit_report.md` (Critical findings covered separately)  
> **Scope:** 9 High + 11 Medium + 6 Low = **26 findings**

---

## 🟠 HIGH Severity Remediations

---

### H-1. No CSRF Protection on Any Form

**Files:** `auth.php`, `recover_account.php`, `claim.php`, `index.php`  
**Effort:** 🟢 30 min

**Solution: Token-based CSRF guard**

1. Add a helper function in `config.php`:

```php
function generateCsrfToken(): string {
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

function verifyCsrfToken(string $token): bool {
    return !empty($_SESSION['csrf_token']) && hash_equals($_SESSION['csrf_token'], $token);
}
```

2. In every `<form>`, add a hidden field:

```html
<input type="hidden" name="csrf_token" value="<?= htmlspecialchars(generateCsrfToken()) ?>">
```

3. At the top of every POST handler, verify:

```php
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verifyCsrfToken($_POST['csrf_token'] ?? '')) {
        http_response_code(403);
        die('Invalid security token. Please refresh and try again.');
    }
    // ... rest of handler
}
```

4. For the AJAX `create_order.php` call, embed the token in a `<meta>` tag and send it as a header:

```html
<meta name="csrf-token" content="<?= htmlspecialchars(generateCsrfToken()) ?>">
```
```javascript
const csrfToken = document.querySelector('meta[name="csrf-token"]').content;
fetch('create_order.php', {
    method: 'POST',
    headers: { 'X-CSRF-Token': csrfToken },
    body: formData
});
```

---

### H-2. Account Recovery Allows PIN Reset via Predictable Order IDs

**File:** `recover_account.php`  
**Effort:** 🟡 45 min

**Solution: Rate limiting + attempt lockout + notification**

1. **Create a `login_attempts` table:**

```sql
CREATE TABLE IF NOT EXISTS `login_attempts` (
    `id` INT AUTO_INCREMENT PRIMARY KEY,
    `identifier` VARCHAR(100) NOT NULL,  -- phone or IP
    `attempt_type` ENUM('login', 'recovery') NOT NULL,
    `attempted_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX `idx_identifier_time` (`identifier`, `attempted_at`)
);
```

2. **Add rate-check helper in `config.php`:**

```php
function isRateLimited(PDO $pdo, string $identifier, string $type, int $maxAttempts = 5, int $windowMinutes = 15): bool {
    $stmt = $pdo->prepare("
        SELECT COUNT(*) FROM login_attempts 
        WHERE identifier = ? AND attempt_type = ? AND attempted_at > NOW() - INTERVAL ? MINUTE
    ");
    $stmt->execute([$identifier, $type, $windowMinutes]);
    return (int)$stmt->fetchColumn() >= $maxAttempts;
}

function logAttempt(PDO $pdo, string $identifier, string $type): void {
    $stmt = $pdo->prepare("INSERT INTO login_attempts (identifier, attempt_type) VALUES (?, ?)");
    $stmt->execute([$identifier, $type]);
}
```

3. **In `recover_account.php`, before the verification query:**

```php
$pdo = getDB();
$clientIP = $_SERVER['REMOTE_ADDR'] ?? 'unknown';

if (isRateLimited($pdo, $clientIP, 'recovery', 5, 15) || 
    isRateLimited($pdo, $cleanPhone, 'recovery', 5, 60)) {
    $errorMessage = "Too many recovery attempts. Please wait 15 minutes.";
} else {
    logAttempt($pdo, $clientIP, 'recovery');
    logAttempt($pdo, $cleanPhone, 'recovery');
    // ... existing verification logic
}
```

4. **Same pattern in `auth.php` for login attempts** (max 10 attempts per 15 min per IP).

---

### H-3. PIN Brute-Force on Login — No Rate Limiting

**File:** `auth.php`  
**Effort:** 🟢 15 min (if H-2 rate limiting is already done)

**Solution:** Use the same `isRateLimited()` / `logAttempt()` from H-2.

```php
// At the top of the POST handler in auth.php:
$pdo = getDB();
$clientIP = $_SERVER['REMOTE_ADDR'] ?? 'unknown';

if (isRateLimited($pdo, $clientIP, 'login', 10, 15)) {
    $errorMessage = "Too many login attempts. Please wait 15 minutes before trying again.";
} else {
    logAttempt($pdo, $clientIP, 'login');
    // ... existing login logic
}
```

Additionally, consider upgrading from 4-digit PIN to **6-digit PIN** (increases from 10K → 1M combinations), or add a simple math CAPTCHA after 3 failed attempts.

---

### H-4. `check_status.php` IDOR — Unauthenticated Order Data Exposure

**File:** `check_status.php`  
**Effort:** 🟢 20 min

**Solution: Require session authentication + ownership check**

```php
require_once __DIR__ . '/config.php';

// Require authentication
$currentUser = getCurrentUser();
if (!$currentUser) {
    http_response_code(401);
    echo json_encode(['status' => 'error', 'message' => 'Authentication required.']);
    exit;
}

// ... existing query logic, then add ownership check:

$stmt->execute([$orderIdInput]);
$order = $stmt->fetch();

if (!$order) { /* 404 */ }

// Verify ownership: the order must belong to the logged-in user
if ((int)$order['user_id'] !== (int)$currentUser['id']) {
    http_response_code(403);
    echo json_encode(['status' => 'error', 'message' => 'Access denied.']);
    exit;
}
```

> **Note:** You need to add `user_id` to the SELECT query in `check_status.php` for this check. Don't expose `user_id` in the JSON response.

---

### H-5. Uploaded Files Served Without Access Control

**File:** `create_order.php`  
**Effort:** 🟡 30 min

**Solution: 3 changes**

1. **Fix directory permissions** (L88-90 of `create_order.php`):

```php
// BEFORE (insecure):
@mkdir($uploadDir, 0777, true);
@chmod($uploadDir, 0777);

// AFTER (secure):
@mkdir($uploadDir, 0755, true);
// Remove the chmod line entirely
```

2. **Block direct access with `.htaccess`** — create `uploads/.htaccess`:

```apache
# Deny direct access to all uploaded files
Options -Indexes
<FilesMatch "\.php$">
    Deny from all
</FilesMatch>
```

3. **Serve files through a PHP proxy** (optional but recommended):

Create `download.php` that checks session ownership before serving the file:

```php
<?php
require_once __DIR__ . '/config.php';
$currentUser = getCurrentUser();
if (!$currentUser) { http_response_code(401); exit; }

$orderRef = $_GET['ref'] ?? '';
$pdo = getDB();
$stmt = $pdo->prepare("SELECT file_path, user_id FROM orders WHERE order_reference = ? LIMIT 1");
$stmt->execute([$orderRef]);
$order = $stmt->fetch();

if (!$order || (int)$order['user_id'] !== (int)$currentUser['id']) {
    http_response_code(403); exit;
}

$filePath = __DIR__ . '/' . $order['file_path'];
if (!file_exists($filePath)) { http_response_code(404); exit; }

header('Content-Type: ' . mime_content_type($filePath));
header('Content-Disposition: attachment; filename="' . basename($filePath) . '"');
readfile($filePath);
```

---

### H-6. SSL Certificate Verification Disabled for Telegram API

**Files:** `config.php:431`, `verify_payment.php:184`, `claim.php:161`  
**Effort:** 🟢 10 min

**Solution:** Enable SSL verification and provide a CA bundle.

```php
// BEFORE (in all 3+ files):
curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);

// AFTER:
curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, true);
curl_setopt($ch, CURLOPT_SSL_VERIFYHOST, 2);
// If InfinityFree's CA bundle is outdated, point to a bundled one:
// curl_setopt($ch, CURLOPT_CAINFO, __DIR__ . '/cacert.pem');
```

> Download Mozilla's CA bundle from https://curl.se/ca/cacert.pem and place it in your project root if InfinityFree's system bundle causes issues.

---

### H-7. Unsanitized `$name` Overwrites Other Users' Names

**File:** `create_order.php:120-128`  
**Effort:** 🟢 10 min

**Solution: Only update name if the user is the session owner**

```php
// BEFORE (L120-128):
if ($user) {
    $userId = $user['id'];
    // Unconditionally updates name for ANY matching phone number
    $updateUser = $pdo->prepare("UPDATE users SET name = ? WHERE id = ?");
    $updateUser->execute([$name, $userId]);
}

// AFTER:
if ($user) {
    $userId = $user['id'];
    $currentUser = getCurrentUser();
    
    // Only update name if: (a) user is logged in as this account, OR (b) name was still default
    if (($currentUser && (int)$currentUser['id'] === (int)$userId) || 
        $user['name'] === 'Student' || empty($user['name'])) {
        
        if ($hasPinCol && $pinHash && empty($user['pin_hash'])) {
            $updateUser = $pdo->prepare("UPDATE users SET name = ?, pin_hash = ? WHERE id = ?");
            $updateUser->execute([$name, $pinHash, $userId]);
        } else {
            $updateUser = $pdo->prepare("UPDATE users SET name = ? WHERE id = ?");
            $updateUser->execute([$name, $userId]);
        }
    }
}
```

---

### H-8. Payment Replay Attack (Double-Verification)

**File:** `verify_payment.php:86-93`  
**Effort:** 🟢 15 min

**Solution: Add idempotency guard — check payment_status before updating**

```php
// BEFORE (L86-93):
$updateStmt = $pdo->prepare("
    UPDATE orders SET payment_status = 'paid', job_status = 'received', razorpay_payment_id = ?
    WHERE id = ?
");
$updateStmt->execute([$razorpayPaymentId, $order['id']]);

// AFTER:
// Guard: Only process if not already paid
if ($order['payment_status'] === 'paid') {
    // Already processed — return success idempotently but don't re-dispatch
    echo json_encode([
        'status'   => 'success',
        'order_id' => $orderReference,
        'redirect' => 'dashboard.php',
        'message'  => 'Payment already verified.'
    ]);
    exit;
}

$updateStmt = $pdo->prepare("
    UPDATE orders SET payment_status = 'paid', job_status = 'received', razorpay_payment_id = ?
    WHERE id = ? AND payment_status = 'pending'
");
$updateStmt->execute([$razorpayPaymentId, $order['id']]);

if ($updateStmt->rowCount() === 0) {
    // Another concurrent request already processed this
    echo json_encode(['status' => 'success', 'order_id' => $orderReference, 'redirect' => 'dashboard.php']);
    exit;
}

// Only AFTER successful update, dispatch Telegram alert
```

---

### H-9. `loginUser()` Called Inside Transaction (Session Side-Effects on Rollback)

**File:** `create_order.php:108-141`  
**Effort:** 🟢 10 min

**Solution: Move `loginUser()` call AFTER `$pdo->commit()`**

```php
// BEFORE (line 141, inside transaction):
loginUser((int)$userId, $name, $cleanWhatsApp, true);

// AFTER: Remove line 141 entirely, and add it AFTER the commit:

$pdo->commit();  // existing line 245

// NOW establish session — only after all DB operations succeeded
loginUser((int)$userId, $name, $cleanWhatsApp, true);

$_SESSION['latest_order_ref'] = $orderRef;
$_SESSION['user_whatsapp']    = $cleanWhatsApp;
```

---

## 🟡 MEDIUM Severity Remediations

---

### M-1. Excessive Schema Introspection (`SHOW COLUMNS`) on Every Request

**Files:** 6+ files  
**Effort:** 🟡 30 min

**Solution: Cache column info in session or a static variable**

Add to `config.php`:

```php
function getOrderColumns(PDO $pdo): array {
    static $cache = null;
    if ($cache !== null) return $cache;
    
    // Also cache in session for cross-request persistence
    if (!empty($_SESSION['_order_cols_cache']) && 
        ($_SESSION['_order_cols_cache_time'] ?? 0) > time() - 300) {
        $cache = $_SESSION['_order_cols_cache'];
        return $cache;
    }
    
    $stmt = $pdo->query("SHOW COLUMNS FROM `orders`");
    $cache = $stmt->fetchAll(PDO::FETCH_COLUMN);
    $_SESSION['_order_cols_cache'] = $cache;
    $_SESSION['_order_cols_cache_time'] = time();
    return $cache;
}
```

Replace all `$pdo->query("SHOW COLUMNS FROM orders")` calls with `getOrderColumns($pdo)`.

---

### M-2. Destructive ALTER TABLE on Every Cold Request

**File:** `config.php:187-240`  
**Effort:** 🟢 15 min

**Solution: Use a migration version flag to run ALTERs only once**

```php
function ensureSchemaUpToDate(PDO $pdo): void {
    static $migrated = false;
    if ($migrated) return;
    $migrated = true;

    // Check if migration was already completed (stored in DB or file)
    try {
        $stmt = $pdo->query("SELECT 1 FROM orders LIMIT 0");
    } catch (Exception $e) {
        return; // Table doesn't exist yet
    }

    $migrationFile = __DIR__ . '/.migration_v3_done';
    if (file_exists($migrationFile)) {
        return; // Already migrated
    }

    try {
        // ... existing ALTER TABLE logic ...
        
        // Remove the unconditional MODIFY (line 225):
        // $pdo->exec("ALTER TABLE `orders` MODIFY `file_path` VARCHAR(255) NULL");
        // ^^^ DELETE THIS LINE — only run it if actually needed
        
        // Mark migration as done
        file_put_contents($migrationFile, date('Y-m-d H:i:s'));
    } catch (Exception $e) {
        error_log("[Auto Migration Error] " . $e->getMessage());
    }
}
```

---

### M-3. Dashboard Polls Without Backoff or Visibility Check

**File:** `dashboard.php:516-519`  
**Effort:** 🟢 15 min

**Solution: Add visibility API check + exponential backoff**

```javascript
// Replace the existing setInterval block (L516-519) with:

let pollInterval = 5000;       // Start at 5 seconds
const MAX_INTERVAL = 60000;    // Max 60 seconds
let consecutiveErrors = 0;

function startPolling() {
    if (activeCards.length === 0) return;
    
    // Don't poll when tab is hidden
    if (document.hidden) return;
    
    activeCards.forEach(card => pollOrderStatus(card));
    
    // Schedule next poll with adaptive interval
    setTimeout(startPolling, pollInterval);
}

// Pause/resume on tab visibility
document.addEventListener('visibilitychange', () => {
    if (!document.hidden) {
        pollInterval = 5000; // Reset to fast polling when user returns
        startPolling();
    }
});

// Modify pollOrderStatus error handler to back off:
// Inside the catch block:
// consecutiveErrors++;
// pollInterval = Math.min(pollInterval * 1.5, MAX_INTERVAL);

startPolling();
```

---

### M-4. `bot_worker.php` Deletes Production Webhook on Start

**File:** `bot_worker.php:58`  
**Effort:** 🟢 5 min

**Solution: Guard with environment check**

```php
// BEFORE (line 58):
file_get_contents("https://api.telegram.org/bot" . TELEGRAM_BOT_TOKEN . "/deleteWebhook");

// AFTER:
if ($isProductionEnv) {
    echo "⛔ ERROR: bot_worker.php is for LOCAL development only.\n";
    echo "   Running this in production will disable the live webhook!\n";
    exit(1);
}
file_get_contents("https://api.telegram.org/bot" . TELEGRAM_BOT_TOKEN . "/deleteWebhook");
echo "✓ Webhook removed (local dev mode).\n";
```

---

### M-5. Open Redirect Bypass in `auth.php`

**File:** `auth.php:11-15`  
**Effort:** 🟢 10 min

**Solution: Whitelist-based redirect validation**

```php
// BEFORE (lines 11-15):
$redirect = trim($_GET['redirect'] ?? ($_POST['redirect'] ?? 'dashboard.php'));
if (empty($redirect) || strpos($redirect, '://') !== false || strpos($redirect, '//') === 0) {
    $redirect = 'dashboard.php';
}

// AFTER:
$redirect = trim($_GET['redirect'] ?? ($_POST['redirect'] ?? 'dashboard.php'));
$allowedRedirects = ['dashboard.php', 'index.php', 'auth.php'];

// Strip query strings for comparison, allow only known local pages
$redirectBase = strtok($redirect, '?');
if (!in_array($redirectBase, $allowedRedirects, true)) {
    $redirect = 'dashboard.php';
}
```

---

### M-6. Error Messages Leak Internal State

**Files:** `config.php:141`, `auth.php:107`, `recover_account.php:110`, `check_status.php:91`  
**Effort:** 🟢 15 min

**Solution: Show generic messages to users, log details internally**

```php
// BEFORE (e.g., auth.php:107):
$errorMessage = "Authentication error: " . $e->getMessage();

// AFTER:
error_log("[Auth Login Error] " . $e->getMessage());
$errorMessage = "An authentication error occurred. Please try again later.";

// BEFORE (config.php:141):
die(json_encode(['success' => false, 'message' => 'Database connection failed: ' . $e->getMessage()]));

// AFTER:
error_log("[Database Connection Error] " . $e->getMessage());
die(json_encode(['success' => false, 'message' => 'Service temporarily unavailable. Please try again.']));

// Apply this pattern to ALL catch blocks across every file.
```

---

### M-7. No MIME Type Validation on File Uploads

**File:** `create_order.php:80-84`  
**Effort:** 🟢 10 min

**Solution: Add MIME type check alongside extension check**

```php
// After the extension check (line 84), add:

$allowedMimes = [
    'pdf'  => 'application/pdf',
    'docx' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
    'zip'  => 'application/zip',
    'png'  => 'image/png',
    'jpg'  => 'image/jpeg',
    'jpeg' => 'image/jpeg'
];

$detectedMime = mime_content_type($file['tmp_name']);
if (!isset($allowedMimes[$ext]) || $detectedMime !== $allowedMimes[$ext]) {
    // Allow loose match for images (some servers report slightly different MIME)
    $isImageOk = in_array($ext, ['jpg', 'jpeg', 'png']) && strpos($detectedMime, 'image/') === 0;
    if (!$isImageOk) {
        throw new Exception('File type mismatch. The file content does not match the extension.');
    }
}
```

---

### M-8. XSS via `downloadUrl` in Dashboard Polling JS

**File:** `dashboard.php:504-510`  
**Effort:** 🟢 10 min

**Solution: Sanitize the URL before injecting into DOM**

```javascript
// Add a sanitizer function:
function sanitizeUrl(url) {
    if (!url) return null;
    try {
        const parsed = new URL(url, window.location.origin);
        // Only allow http/https protocols
        if (parsed.protocol !== 'http:' && parsed.protocol !== 'https:') return null;
        return parsed.href;
    } catch {
        return null;
    }
}

// In updateCardUI, sanitize before use (line ~503):
const safeUrl = sanitizeUrl(downloadUrl);
if (downloadContainer && safeUrl) {
    const a = document.createElement('a');
    a.href = safeUrl;
    a.download = '';
    a.target = '_blank';
    a.className = 'download-btn w-full inline-flex items-center ...';
    a.innerHTML = '<span>📥</span><span>Download Deliverable File</span>';
    downloadContainer.innerHTML = '';
    downloadContainer.appendChild(a);
}
```

---

### M-9. Debug/Test Code in Production (`claim.php` Mock Orders)

**File:** `claim.php:57-69`  
**Effort:** 🟢 5 min

**Solution: Guard with environment check**

```php
// BEFORE (lines 57-69):
if (!$order && (strpos($orderRef, 'TEST') !== false || $orderRef === 'TEST-VERIFY')) {
    $order = [ /* mock data */ ];
}

// AFTER:
if (!$order && !$isProductionEnv && (strpos($orderRef, 'TEST') !== false || $orderRef === 'TEST-VERIFY')) {
    $order = [ /* mock data */ ];
}
```

> This ensures the test mock is **never** available in production.

---

### M-10. No Session Cookie Security Hardening

**File:** `config.php:7-9`  
**Effort:** 🟢 5 min

**Solution: Configure session parameters before `session_start()`**

```php
// BEFORE (lines 7-9):
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// AFTER:
if (session_status() === PHP_SESSION_NONE) {
    $isSecure = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off');
    session_set_cookie_params([
        'lifetime' => 0,          // Session cookie (expires on browser close)
        'path'     => '/',
        'secure'   => $isSecure,  // Only send over HTTPS in production
        'httponly'  => true,       // Prevent JS access
        'samesite' => 'Lax'       // CSRF protection
    ]);
    session_start();
}
```

---

### M-11. Ambiguous `OR` Query in Payment Verification

**File:** `verify_payment.php:66-74`  
**Effort:** 🟢 10 min

**Solution: Prioritize `razorpay_order_id` lookup, use `order_reference` only as fallback**

```php
// BEFORE (single OR query):
$stmt = $pdo->prepare("SELECT ... WHERE o.razorpay_order_id = ? OR o.order_reference = ? LIMIT 1");
$stmt->execute([$razorpayOrderId, $orderRefInput]);

// AFTER (sequential lookup with priority):
$order = null;

// Primary: Match by Razorpay order ID (authoritative)
if (!empty($razorpayOrderId)) {
    $stmt = $pdo->prepare("SELECT o.*, u.name AS student_name, u.whatsapp_number 
                           FROM orders o JOIN users u ON o.user_id = u.id
                           WHERE o.razorpay_order_id = ? LIMIT 1");
    $stmt->execute([$razorpayOrderId]);
    $order = $stmt->fetch();
}

// Fallback: Match by order reference only if Razorpay lookup failed
if (!$order && !empty($orderRefInput)) {
    $stmt = $pdo->prepare("SELECT o.*, u.name AS student_name, u.whatsapp_number 
                           FROM orders o JOIN users u ON o.user_id = u.id
                           WHERE o.order_reference = ? LIMIT 1");
    $stmt->execute([$orderRefInput]);
    $order = $stmt->fetch();
}
```

---

## 🔵 LOW Severity Remediations

---

### L-1. Duplicate Telegram Alert Functions

**Files:** `config.php`, `verify_payment.php`, `claim.php`  
**Effort:** 🟢 20 min

**Solution:** Consolidate into a single function in `config.php`:

```php
/**
 * Unified Telegram message dispatcher with HTML + plain-text fallback
 */
function sendTelegramMessage(string $text, string $parseMode = 'HTML', ?array $inlineKeyboard = null): bool {
    if (empty(TELEGRAM_BOT_TOKEN) || TELEGRAM_BOT_TOKEN === 'YOUR_TELEGRAM_BOT_TOKEN_HERE') {
        return false;
    }

    $endpoint = "https://api.telegram.org/bot" . TELEGRAM_BOT_TOKEN . "/sendMessage";
    $payload = [
        'chat_id'                  => TELEGRAM_CHAT_ID,
        'text'                     => $text,
        'parse_mode'               => $parseMode,
        'disable_web_page_preview' => true
    ];
    if ($inlineKeyboard) {
        $payload['reply_markup'] = json_encode(['inline_keyboard' => $inlineKeyboard]);
    }

    $ch = curl_init($endpoint);
    curl_setopt_array($ch, [
        CURLOPT_POST           => true,
        CURLOPT_POSTFIELDS     => http_build_query($payload),
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT        => 10,
        CURLOPT_SSL_VERIFYPEER => true,
        CURLOPT_SSL_VERIFYHOST => 2,
        CURLOPT_RESOLVE        => ["api.telegram.org:443:149.154.166.110"]
    ]);

    $response = curl_exec($ch);
    $err = curl_error($ch);
    curl_close($ch);

    if ($err) { error_log("[Telegram Error] " . $err); return false; }

    $result = json_decode($response, true);
    if (empty($result['ok']) && $parseMode === 'HTML') {
        // Auto-fallback to plain text
        return sendTelegramMessage(strip_tags($text), '', $inlineKeyboard);
    }

    return !empty($result['ok']);
}
```

Then delete `sendTelegramAlert()`, `sendTelegramSquadAlert()`, and `notifyTelegramSquadGroup()` from their respective files and replace all calls with `sendTelegramMessage()`.

---

### L-2. `bot_worker.php` Duplicates `telegram_webhook.php` Logic

**Effort:** 🟡 30 min

**Solution:** Extract shared callback processing into a function in `config.php`:

```php
function processSquadCallback(PDO $pdo, string $callbackData, string $claimedByName): array {
    $cols = getOrderColumns($pdo);
    $refCol = in_array('order_reference', $cols, true) ? 'order_reference' : 'order_id';

    if (strpos($callbackData, 'start_') === 0) {
        $orderRef = substr($callbackData, 6);
        $stmt = $pdo->prepare("UPDATE orders SET job_status = 'in_progress', assigned_member = ? 
                               WHERE {$refCol} = ? AND job_status = 'received'");
        $stmt->execute([$claimedByName, $orderRef]);
        return ['action' => 'start', 'ref' => $orderRef, 'updated' => $stmt->rowCount() > 0];
    }

    if (strpos($callbackData, 'done_') === 0) {
        $orderRef = substr($callbackData, 5);
        $stmt = $pdo->prepare("UPDATE orders SET job_status = 'completed' 
                               WHERE {$refCol} = ? AND job_status = 'in_progress'");
        $stmt->execute([$orderRef]);
        return ['action' => 'done', 'ref' => $orderRef, 'updated' => $stmt->rowCount() > 0];
    }

    return ['action' => 'unknown', 'ref' => '', 'updated' => false];
}
```

Both `telegram_webhook.php` and `bot_worker.php` then call this single function.

---

### L-3. `schema.sql` Missing New Columns

**File:** `schema.sql`  
**Effort:** 🟢 10 min

**Solution:** Update the DDL to include all current columns:

```sql
-- Add to users table:
`pin_hash` VARCHAR(255) NULL,
`remember_token` VARCHAR(100) NULL,

-- Add to orders table:
`output_file_url` VARCHAR(255) NULL,
`updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
```

---

### L-4. `formatWhatsAppNumber()` Assumes Indian Country Code

**File:** `config.php:249-255`  
**Effort:** 🟢 5 min

**Solution:** Add a configurable default country code:

```php
define('DEFAULT_COUNTRY_CODE', '91'); // India

function formatWhatsAppNumber(string $number): string {
    $clean = preg_replace('/[^0-9]/', '', $number);
    if (strlen($clean) === 10) {
        return DEFAULT_COUNTRY_CODE . $clean;
    }
    return $clean;
}
```

---

### L-5. `config.production.php` — Dead/Orphan File

**Effort:** 🟢 2 min

**Solution:** Either delete the file or rename it to `config.production.php.bak`. If it contains useful reference code, move it to a `docs/` directory. Ensure it's not web-accessible:

```apache
# In .htaccess at project root:
<FilesMatch "config\.production\.php$">
    Deny from all
</FilesMatch>
```

---

### L-6. Hardcoded Telegram IP in `CURLOPT_RESOLVE`

**Files:** `config.php`, `verify_payment.php`, `claim.php`  
**Effort:** 🟢 10 min

**Solution:** Centralize the IP and add a DNS fallback mechanism:

```php
// In config.php, define a single constant:
define('TELEGRAM_API_RESOLVE', 'api.telegram.org:443:149.154.166.110');

// In the unified sendTelegramMessage() function, add fallback:
curl_setopt($ch, CURLOPT_RESOLVE, [TELEGRAM_API_RESOLVE]);
$response = curl_exec($ch);

if (curl_errno($ch) === CURLE_COULDNT_RESOLVE_HOST) {
    // IP might have changed — try without forced resolution
    curl_setopt($ch, CURLOPT_RESOLVE, []);
    $response = curl_exec($ch);
}
```

> When you consolidate Telegram functions (L-1), this fix only needs to exist in one place.

---

## 📋 Implementation Roadmap (Recommended Order)

| Priority | Findings | Effort | Cumulative |
|---|---|---|---|
| **Week 1 — Quick Wins** | M-10 (Session), M-9 (Debug code), M-4 (Bot guard), L-5 (Dead file), M-6 (Error leak) | ~40 min | 40 min |
| **Week 1 — Auth Hardening** | H-1 (CSRF), H-3 (Rate limit), H-2 (Recovery limit) | ~1.5 hr | 2 hr 10 min |
| **Week 1 — Access Control** | H-4 (Status IDOR), H-5 (Upload ACL), H-7 (Name overwrite) | ~1 hr | 3 hr 10 min |
| **Week 2 — Payment & Data** | H-8 (Replay), H-9 (Transaction), M-11 (OR query) | ~35 min | 3 hr 45 min |
| **Week 2 — Infra & Code Quality** | H-6 (SSL), M-1 (SHOW COLUMNS cache), M-2 (Migration flag) | ~55 min | 4 hr 40 min |
| **Week 2 — Frontend & UX** | M-3 (Polling), M-8 (XSS), M-5 (Redirect), M-7 (MIME) | ~45 min | 5 hr 25 min |
| **Week 3 — Cleanup** | L-1 (Dedup Telegram), L-2 (Dedup bot), L-3 (Schema), L-4 (i18n), L-6 (IP) | ~1 hr 15 min | 6 hr 40 min |

> **Total estimated effort: ~6.5 hours** to remediate all 26 findings.
