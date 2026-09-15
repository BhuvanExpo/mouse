# 🔒 Mouse. Platform — Exhaustive Security & Logic Audit Report

> **Auditor Role:** Principal Application Security Engineer & Senior Full-Stack PHP Auditor  
> **Scope:** All PHP source files, database schema, client-side JavaScript, and integration points (Razorpay, Telegram Bot API)  
> **Date:** 2026-09-10

---

## Executive Threat Summary

The Mouse. codebase is a functional MVP with a well-structured separation of concerns, but it contains **5 Critical**, **9 High**, **11 Medium**, and **6 Low** severity findings spanning credential exposure, race conditions, broken access control, and dead code paths that would lead to data loss, financial fraud, or platform compromise under real campus traffic.

---

## CRITICAL Severity Findings

### C-1. Hardcoded Production Secrets in Source Code
| | |
|---|---|
| **File** | [`config.php`](file:///Users/bhuvangm/dev/projects/mouse/config.php#L22-L54) |
| **Lines** | 22–27 (DB credentials), 45–46 (Razorpay keys), 53–54 (Telegram bot token & chat ID) |
| **Category** | Credential Exposure / Secret Leak |
| **Explanation** | Every production credential — database password (`2Hxo6dQcVYk`), Razorpay key/secret pair (`rzp_test_...` / `W8mbNfl...`), Telegram bot token — is hardcoded in plain text. Any git push, directory listing misconfiguration, or PHP parse error that dumps source will expose **all secrets simultaneously**. An attacker can drain the Razorpay account, impersonate the Telegram bot, and read/write the entire database. |
| **Severity** | **🔴 CRITICAL** |

---

### C-2. Unauthenticated Claim Endpoint — Complete Broken Access Control (IDOR)
| | |
|---|---|
| **File** | [`claim.php`](file:///Users/bhuvangm/dev/projects/mouse/claim.php#L93-L129) |
| **Lines** | 10–14 (param parsing), 93–129 (state transitions) |
| **Category** | Broken Access Control / IDOR / Unauthorized State Mutation |
| **Explanation** | `claim.php` performs **zero authentication**. Any internet user who knows or guesses an order reference (the format `MOUSE-YYYYMMDD-XXXXXX` has only ~16 million combinations per day) can: (1) Claim any task by hitting `claim.php?action=start&ref=MOUSE-20260910-A1B2C3`, (2) Mark any order as "completed" via `claim.php?action=done&ref=...`, effectively closing the order before work is done, (3) See the student's full name, WhatsApp number, payment amount, deadline, and attachment URL. This is exploitable via simple URL enumeration from any browser. |
| **Severity** | **🔴 CRITICAL** |

---

### C-3. Payment Verification Bypass — "Dummy Key" Branch Allows Forged Payments
| | |
|---|---|
| **File** | [`verify_payment.php`](file:///Users/bhuvangm/dev/projects/mouse/verify_payment.php#L37-L57) |
| **Lines** | 37–57 |
| **Category** | Payment Fraud / Signature Bypass |
| **Explanation** | The `$isDummyKey` check (`strpos(RAZORPAY_KEY_ID, 'YourKey')`) is meant for dev, but the current production key `rzp_test_TZY4t52V1uAFwB` does **not** contain `'YourKey'`, so it takes the real verification path. **However**, if someone accidentally sets the key to contain `YourKey` or empties it, the entire signature verification is skipped, and anyone can POST fabricated payment data to mark orders as "paid" and trigger Telegram dispatches — producing phantom orders at zero cost. There is no server-side Razorpay API callback verification (fetching the payment object from Razorpay's servers to confirm `captured: true`). The current HMAC-only check trusts the client payload entirely. |
| **Severity** | **🔴 CRITICAL** |

---

### C-4. Race Condition on Order Claiming — Double-Claim / Lost Update
| | |
|---|---|
| **File** | [`claim.php`](file:///Users/bhuvangm/dev/projects/mouse/claim.php#L95-L103), [`telegram_webhook.php`](file:///Users/bhuvangm/dev/projects/mouse/telegram_webhook.php#L110-L122), [`bot_worker.php`](file:///Users/bhuvangm/dev/projects/mouse/bot_worker.php#L106-L116) |
| **Lines** | claim.php:95-103, telegram_webhook.php:110-122, bot_worker.php:106-116 |
| **Category** | Race Condition / TOCTOU / Concurrency |
| **Explanation** | When two squad members simultaneously click "Accept & Start" (via Telegram callback or claim.php URL), both threads execute `UPDATE orders SET job_status = 'in_progress', assigned_member = ? WHERE order_reference = ?` without any row-level locking (`SELECT ... FOR UPDATE`) or status precondition check (`WHERE job_status = 'received'`). **Result:** (1) The second click silently overwrites the first member's assignment — the first member thinks they claimed it, the second member also thinks they claimed it. (2) Both see "Task claimed!" success messages. (3) Only the last writer's name persists. Under campus traffic with 5+ squad members, this is a guaranteed conflict scenario. The same issue exists for the `done_` action — there is no guard preventing a `completed` order from being re-completed or a `received` order from being directly marked `completed`. |
| **Severity** | **🔴 CRITICAL** |

---

### C-5. Telegram Webhook Has No Origin Verification
| | |
|---|---|
| **File** | [`telegram_webhook.php`](file:///Users/bhuvangm/dev/projects/mouse/telegram_webhook.php#L74-L81) |
| **Lines** | 74–81 |
| **Category** | Spoofed Webhook / Unauthorized Access |
| **Explanation** | The webhook endpoint blindly trusts any POST payload that contains a `callback_query` structure. There is **no secret token verification** (Telegram supports setting a `secret_token` header via `setWebhook`). An attacker who discovers the webhook URL can forge callback payloads to claim, complete, or manipulate any order's status. Combined with C-2, the entire squad management system is externally controllable. |
| **Severity** | **🔴 CRITICAL** |

---

## HIGH Severity Findings

### H-1. No CSRF Protection on Any Form
| | |
|---|---|
| **Files** | [`auth.php`](file:///Users/bhuvangm/dev/projects/mouse/auth.php#L200), [`recover_account.php`](file:///Users/bhuvangm/dev/projects/mouse/recover_account.php#L194), [`claim.php`](file:///Users/bhuvangm/dev/projects/mouse/claim.php#L247), [`index.php`](file:///Users/bhuvangm/dev/projects/mouse/index.php#L107) |
| **Category** | Cross-Site Request Forgery (CSRF) |
| **Explanation** | No form in the entire application includes a CSRF token. A malicious page can auto-submit a form to: (1) `auth.php` to create accounts with attacker-controlled PINs, (2) `recover_account.php` to reset a victim's PIN if order IDs are known, (3) `claim.php` to transition order states. The `create_order.php` endpoint also accepts POST without CSRF, enabling order creation on behalf of logged-in users. |
| **Severity** | **🟠 HIGH** |

---

### H-2. Account Recovery Allows PIN Reset via Predictable/Leaked Order IDs
| | |
|---|---|
| **File** | [`recover_account.php`](file:///Users/bhuvangm/dev/projects/mouse/recover_account.php#L40-L103) |
| **Lines** | 40–103 |
| **Category** | Broken Authentication / Account Takeover |
| **Explanation** | The recovery mechanism requires only a WhatsApp number + any past order reference. Order references follow a predictable format (`MOUSE-YYYYMMDD-XXXXXX` where XXXXXX is 6 hex chars = 16M combinations). An attacker who knows a victim's phone number can brute-force order IDs at ~100 req/sec (no rate limiting), and upon success, set a new PIN and take over the account. There is **no rate limiting**, **no lockout**, and **no notification** to the account owner when their PIN is changed. |
| **Severity** | **🟠 HIGH** |

---

### H-3. PIN Brute-Force on Login — No Rate Limiting
| | |
|---|---|
| **File** | [`auth.php`](file:///Users/bhuvangm/dev/projects/mouse/auth.php#L43-L109) |
| **Lines** | 43–109 |
| **Category** | Brute-Force / Credential Stuffing |
| **Explanation** | The 4-digit PIN has only 10,000 possible combinations. With no rate limiting, account lockout, or CAPTCHA, an automated script can exhaust all combinations in under 2 minutes at 100 req/sec. Combined with known WhatsApp numbers (easily collected on campus), this is a trivial account takeover vector. |
| **Severity** | **🟠 HIGH** |

---

### H-4. `check_status.php` IDOR — Unauthenticated Order Data Exposure
| | |
|---|---|
| **File** | [`check_status.php`](file:///Users/bhuvangm/dev/projects/mouse/check_status.php#L24-L85) |
| **Lines** | 24–85 |
| **Category** | IDOR / Information Disclosure |
| **Explanation** | The endpoint returns order status, assigned member name, and download URLs for **any** order reference without authentication. An attacker can enumerate all `MOUSE-YYYYMMDD-*` references to harvest: (1) Active order statuses and assigned specialist names, (2) Direct download URLs to student-uploaded files (potentially containing personal academic documents, ID scans). The `download_url` field can expose file paths on the server. |
| **Severity** | **🟠 HIGH** |

---

### H-5. Uploaded Files Served Without Access Control
| | |
|---|---|
| **File** | [`create_order.php`](file:///Users/bhuvangm/dev/projects/mouse/create_order.php#L86-L100) |
| **Lines** | 86–100 (upload), config.php:63 (UPLOAD_DIR) |
| **Category** | Broken Access Control / File Disclosure |
| **Explanation** | Uploaded files are saved to a publicly accessible `/uploads/` directory with predictable filenames (`mouse_YYYYMMDD_HHMMSS_RANDOMHEX.ext`). Any user can directly browse `https://mouse.bhuvan.live/uploads/` if directory listing is enabled (InfinityFree default). Even without directory listing, the filename pattern is guessable (date + 10 hex chars = ~1 trillion, but the date narrows it to ~1M). Furthermore, the `UPLOAD_DIR` is set to `0777` permissions (L88–90), making all files world-readable and writable. |
| **Severity** | **🟠 HIGH** |

---

### H-6. SSL Certificate Verification Disabled for Telegram API
| | |
|---|---|
| **Files** | [`config.php`](file:///Users/bhuvangm/dev/projects/mouse/config.php#L431), [`verify_payment.php`](file:///Users/bhuvangm/dev/projects/mouse/verify_payment.php#L184), [`claim.php`](file:///Users/bhuvangm/dev/projects/mouse/claim.php#L161) |
| **Lines** | config.php:431, verify_payment.php:184, claim.php:161 |
| **Category** | Man-in-the-Middle (MitM) |
| **Explanation** | `CURLOPT_SSL_VERIFYPEER` is set to `false` on all Telegram API calls. Combined with the hardcoded DNS resolution (`CURLOPT_RESOLVE` to `149.154.166.110`), this means if that IP changes or is hijacked, the bot token and all message payloads (containing student PII) are sent to an attacker's server with no certificate validation. |
| **Severity** | **🟠 HIGH** |

---

### H-7. Unsanitized `$name` in SQL UPDATE Can Overwrite Other Users' Names
| | |
|---|---|
| **File** | [`create_order.php`](file:///Users/bhuvangm/dev/projects/mouse/create_order.php#L120-L128) |
| **Lines** | 120–128 |
| **Category** | Logic Flaw / Data Integrity |
| **Explanation** | When an existing user places a new order, line 126–127 unconditionally updates `name` in the `users` table: `UPDATE users SET name = ? WHERE id = ?`. If Student A knows Student B's WhatsApp number (common on campus), Student A can place an order using B's number and change B's display name to anything. This persists across B's dashboard and all future orders. There is no ownership check. |
| **Severity** | **🟠 HIGH** |

---

### H-8. `verify_payment.php` Double-Payment / Replay Attack
| | |
|---|---|
| **File** | [`verify_payment.php`](file:///Users/bhuvangm/dev/projects/mouse/verify_payment.php#L86-L93) |
| **Lines** | 86–93 |
| **Category** | Replay Attack / Idempotency Violation |
| **Explanation** | The payment verification endpoint does not check if the order has already been marked as `paid`. A valid Razorpay signature can be replayed indefinitely, each time: (1) Resetting `job_status` back to `'received'` (even if it was `'in_progress'` or `'completed'`), (2) Triggering a **new** Telegram squad alert for the same order, causing confusion and duplicate work dispatches. There is no idempotency key or status precondition check. |
| **Severity** | **🟠 HIGH** |

---

### H-9. `create_order.php` Calls `loginUser()` Inside a Transaction — Session Side-Effects on Rollback
| | |
|---|---|
| **File** | [`create_order.php`](file:///Users/bhuvangm/dev/projects/mouse/create_order.php#L108-L141) |
| **Lines** | 108, 141, 245 |
| **Category** | Transaction Integrity / Logic Flaw |
| **Explanation** | `loginUser()` is called at line 141, **before** the transaction is committed at line 245. If the Razorpay API call or ORDER INSERT fails and triggers a rollback (L265–266), the user's session is already established with `session_regenerate_id(true)` and a remember-me cookie is set. The user now has: (1) A session pointing to a user ID that may not exist (if the user INSERT was part of the rolled-back transaction), (2) A `remember_token` written to a user row that was rolled back, causing a dangling cookie. This leads to "ghost sessions" and broken auto-login. |
| **Severity** | **🟠 HIGH** |

---

## MEDIUM Severity Findings

### M-1. Excessive Schema Introspection on Every Request
| | |
|---|---|
| **Files** | [`check_status.php`](file:///Users/bhuvangm/dev/projects/mouse/check_status.php#L39), [`dashboard.php`](file:///Users/bhuvangm/dev/projects/mouse/dashboard.php#L21), [`telegram_webhook.php`](file:///Users/bhuvangm/dev/projects/mouse/telegram_webhook.php#L106), [`claim.php`](file:///Users/bhuvangm/dev/projects/mouse/claim.php#L39), [`verify_payment.php`](file:///Users/bhuvangm/dev/projects/mouse/verify_payment.php#L62), [`bot_worker.php`](file:///Users/bhuvangm/dev/projects/mouse/bot_worker.php#L102) |
| **Category** | Performance Degradation / Schema Coupling |
| **Explanation** | `SHOW COLUMNS FROM orders` is executed on **every single HTTP request** (and inside the polling loop of `bot_worker.php`). Under 50 concurrent students polling `check_status.php` every 5 seconds, this generates 600 unnecessary metadata queries per minute. On InfinityFree's shared MySQL, this will hit connection limits and cause cascading timeouts. |
| **Severity** | **🟡 MEDIUM** |

---

### M-2. `ensureSchemaUpToDate()` — Destructive ALTER on Every Cold Request
| | |
|---|---|
| **File** | [`config.php`](file:///Users/bhuvangm/dev/projects/mouse/config.php#L187-L240) |
| **Lines** | 187–240 (especially L225) |
| **Category** | Data Integrity / DDL in Hot Path |
| **Explanation** | The auto-migration function runs `ALTER TABLE` statements on the first request of every PHP process. Line 225 is particularly dangerous: `ALTER TABLE orders MODIFY file_path VARCHAR(255) NULL` runs **unconditionally** on every cold start, even if the column is already nullable. On InnoDB, this triggers a full table rebuild. Under concurrent traffic, multiple processes may attempt simultaneous ALTER TABLEs, causing metadata lock contention and cascading 500 errors. |
| **Severity** | **🟡 MEDIUM** |

---

### M-3. Dashboard Polls `check_status.php` Without Exponential Backoff
| | |
|---|---|
| **File** | [`dashboard.php`](file:///Users/bhuvangm/dev/projects/mouse/dashboard.php#L516-L519) |
| **Lines** | 516–519 |
| **Category** | Denial of Service / Resource Exhaustion |
| **Explanation** | The polling interval is a fixed 5-second `setInterval` with no backoff, no visibility check (`document.hidden`), and no maximum retry limit. If a student opens the dashboard and leaves the tab open overnight, it generates 17,280 requests. With 20 students doing this, the server processes 345,600 polling requests per day. Failed requests are silently retried, amplifying load during outages. |
| **Severity** | **🟡 MEDIUM** |

---

### M-4. `bot_worker.php` Deletes Production Webhook on Start
| | |
|---|---|
| **File** | [`bot_worker.php`](file:///Users/bhuvangm/dev/projects/mouse/bot_worker.php#L58) |
| **Lines** | 58 |
| **Category** | Operational Sabotage / Dead Code Conflict |
| **Explanation** | Line 58 calls `deleteWebhook` unconditionally. If a developer accidentally runs `php bot_worker.php` on the production server (or if it's left in a cron job), it will **silently disable the production Telegram webhook**, causing all callback button clicks from the squad group to be dropped. The bot_worker is meant for local dev, but there is no environment guard preventing production execution. |
| **Severity** | **🟡 MEDIUM** |

---

### M-5. Open Redirect Bypass in `auth.php`
| | |
|---|---|
| **File** | [`auth.php`](file:///Users/bhuvangm/dev/projects/mouse/auth.php#L11-L15) |
| **Lines** | 11–15, 27, 74, 85, 99 |
| **Category** | Open Redirect |
| **Explanation** | The redirect validation checks for `://` and `//` but can be bypassed with: `auth.php?redirect=javascript:alert(1)` or `auth.php?redirect=\evil.com` (backslash bypass). The redirect value is used directly in `header("Location: " . $redirect)` without further sanitization. While limited in PHP context, it can facilitate phishing if combined with other vectors. |
| **Severity** | **🟡 MEDIUM** |

---

### M-6. Error Messages Leak Internal State to Users
| | |
|---|---|
| **Files** | [`config.php`](file:///Users/bhuvangm/dev/projects/mouse/config.php#L141), [`auth.php`](file:///Users/bhuvangm/dev/projects/mouse/auth.php#L107), [`recover_account.php`](file:///Users/bhuvangm/dev/projects/mouse/recover_account.php#L110), [`check_status.php`](file:///Users/bhuvangm/dev/projects/mouse/check_status.php#L91) |
| **Category** | Information Disclosure |
| **Explanation** | Multiple endpoints expose raw `$e->getMessage()` to the HTTP response. Database connection errors (config.php:141) will leak the hostname (`sql204.infinityfree.com`), database name, and MySQL error codes. Auth errors (auth.php:107) expose PDO exception details. This information helps attackers fingerprint the infrastructure. |
| **Severity** | **🟡 MEDIUM** |

---

### M-7. No Content-Type Validation on File Uploads (MIME Spoofing)
| | |
|---|---|
| **File** | [`create_order.php`](file:///Users/bhuvangm/dev/projects/mouse/create_order.php#L80-L84) |
| **Lines** | 80–84 |
| **Category** | File Upload Bypass |
| **Explanation** | File validation checks only the extension (`pathinfo(..., PATHINFO_EXTENSION)`) but not the actual MIME type or file magic bytes. An attacker can upload a PHP webshell renamed to `payload.jpg` (if the web server executes `.jpg` files with PHP handlers, which some misconfigured InfinityFree instances do) or a polyglot file that is both a valid JPEG and contains PHP code. The `0777` permissions on the upload directory (L88–90) make this worse. |
| **Severity** | **🟡 MEDIUM** |

---

### M-8. XSS via `downloadUrl` in Dashboard Polling JS
| | |
|---|---|
| **File** | [`dashboard.php`](file:///Users/bhuvangm/dev/projects/mouse/dashboard.php#L504-L510) |
| **Lines** | 504–510 |
| **Category** | Cross-Site Scripting (Stored XSS) |
| **Explanation** | The `updateCardUI` function injects `downloadUrl` directly into innerHTML via template literal: `` `<a href="${downloadUrl}"...>` ``. If an admin or attacker can set `output_file_url` in the database to a `javascript:` URI or a string containing `"onmouseover="alert(1)"`, it will execute in the context of the student's browser. The `check_status.php` endpoint returns this value unsanitized. |
| **Severity** | **🟡 MEDIUM** |

---

### M-9. `claim.php` Test/Mock Order Data Fabrication
| | |
|---|---|
| **File** | [`claim.php`](file:///Users/bhuvangm/dev/projects/mouse/claim.php#L57-L69) |
| **Lines** | 57–69 |
| **Category** | Debug Code in Production / Logic Bypass |
| **Explanation** | If an order reference contains "TEST" or equals "TEST-VERIFY", the code fabricates a mock order object with hardcoded data (including a real WhatsApp number `919019008088`). This debug path is unconditionally accessible in production. Anyone can hit `claim.php?ref=TEST-ANYTHING&action=start` and see the mock order with the squad lead's real WhatsApp number. |
| **Severity** | **🟡 MEDIUM** |

---

### M-10. No Session Cookie Security Hardening
| | |
|---|---|
| **File** | [`config.php`](file:///Users/bhuvangm/dev/projects/mouse/config.php#L7-L9) |
| **Lines** | 7–9 |
| **Category** | Session Hijacking |
| **Explanation** | `session_start()` is called without configuring `session.cookie_httponly`, `session.cookie_secure`, or `session.cookie_samesite`. The default PHP session cookie (`PHPSESSID`) is accessible to JavaScript, transmittable over HTTP, and has no SameSite policy. This enables session hijacking via XSS or network sniffing. |
| **Severity** | **🟡 MEDIUM** |

---

### M-11. `verify_payment.php` Order Lookup Uses `OR` Across Two Columns — Ambiguous Matches
| | |
|---|---|
| **File** | [`verify_payment.php`](file:///Users/bhuvangm/dev/projects/mouse/verify_payment.php#L66-L74) |
| **Lines** | 66–74 |
| **Category** | Logic Flaw / Data Integrity |
| **Explanation** | The query `WHERE o.razorpay_order_id = ? OR o.order_reference = ?` can match the **wrong order** if a Razorpay order ID happens to collide with a different order's reference, or if `$orderRefInput` is empty (it falls back to `$data['order_id']`). This could result in marking the wrong order as paid and dispatching the wrong Telegram alert, especially since `LIMIT 1` is used without an `ORDER BY`. |
| **Severity** | **🟡 MEDIUM** |

---

## LOW Severity Findings

### L-1. Duplicate Telegram Alert Functions
| | |
|---|---|
| **Files** | [`config.php`](file:///Users/bhuvangm/dev/projects/mouse/config.php#L411) (`sendTelegramAlert`), [`verify_payment.php`](file:///Users/bhuvangm/dev/projects/mouse/verify_payment.php#L160) (`sendTelegramSquadAlert`), [`claim.php`](file:///Users/bhuvangm/dev/projects/mouse/claim.php#L145) (`notifyTelegramSquadGroup`) |
| **Category** | Code Duplication / Maintainability |
| **Explanation** | Three separate functions perform nearly identical Telegram `sendMessage` API calls with slightly different signatures and configurations. `sendTelegramAlert` in config.php is never called anywhere. This duplication means security fixes (e.g., enabling SSL verification) must be applied in 3+ places and are easy to miss. |
| **Severity** | **🔵 LOW** |

---

### L-2. `bot_worker.php` Duplicates `telegram_webhook.php` Logic
| | |
|---|---|
| **Files** | [`bot_worker.php`](file:///Users/bhuvangm/dev/projects/mouse/bot_worker.php) (entire file), [`telegram_webhook.php`](file:///Users/bhuvangm/dev/projects/mouse/telegram_webhook.php) |
| **Category** | Code Duplication / Divergent Behavior |
| **Explanation** | Both files implement identical callback processing logic (`start_`/`done_` parsing, DB update, Telegram message editing) but they can diverge silently. If a bug fix is applied to `telegram_webhook.php` but not `bot_worker.php`, the local dev environment will behave differently from production. |
| **Severity** | **🔵 LOW** |

---

### L-3. `schema.sql` Missing `output_file_url`, `updated_at`, `pin_hash`, `remember_token` Columns
| | |
|---|---|
| **File** | [`schema.sql`](file:///Users/bhuvangm/dev/projects/mouse/schema.sql) |
| **Category** | Schema Drift / Incomplete DDL |
| **Explanation** | The schema DDL doesn't include columns that the auto-migration adds (`output_file_url`, `updated_at`, `pin_hash`, `remember_token`). A fresh deployment using only `schema.sql` will trigger the auto-migration on every cold start, but the schema file doesn't serve as a reliable source of truth. |
| **Severity** | **🔵 LOW** |

---

### L-4. `formatWhatsAppNumber()` Assumes Indian Country Code
| | |
|---|---|
| **File** | [`config.php`](file:///Users/bhuvangm/dev/projects/mouse/config.php#L249-L255) |
| **Lines** | 249–255 |
| **Category** | Logic Flaw / Internationalization |
| **Explanation** | Any 10-digit number is blindly prefixed with `91`. A Malaysian student with a 10-digit number would get `91` prepended, creating an invalid Indian number. International students with 11+ digit numbers pass through unchanged but may not have `91` prefix. |
| **Severity** | **🔵 LOW** |

---

### L-5. `config.production.php` — Dead/Orphan Configuration File
| | |
|---|---|
| **File** | `config.production.php` (11,720 bytes) |
| **Category** | Dead Code / Confusion |
| **Explanation** | This file is never `require`d or `include`d by any other file. It likely contains an older version of config.php. If it contains different credentials or logic, it creates confusion about which config is authoritative. It may also expose secrets if directly accessed via the web. |
| **Severity** | **🔵 LOW** |

---

### L-6. Hardcoded IP in `CURLOPT_RESOLVE` Will Break When Telegram Rotates IPs
| | |
|---|---|
| **Files** | [`config.php`](file:///Users/bhuvangm/dev/projects/mouse/config.php#L432), [`verify_payment.php`](file:///Users/bhuvangm/dev/projects/mouse/verify_payment.php#L186), [`claim.php`](file:///Users/bhuvangm/dev/projects/mouse/claim.php#L162) |
| **Category** | Fragile Infrastructure / Availability |
| **Explanation** | `api.telegram.org` is resolved to `149.154.166.110` statically. When Telegram rotates this IP (which they do periodically), all Telegram notifications will silently fail. The workaround was needed for InfinityFree DNS filtering, but it creates a time-bomb. |
| **Severity** | **🔵 LOW** |

---

## Finding Summary Matrix

| ID | Category | File(s) | Severity |
|---|---|---|---|
| C-1 | Credential Exposure | config.php | 🔴 Critical |
| C-2 | Broken Access Control / IDOR | claim.php | 🔴 Critical |
| C-3 | Payment Signature Bypass | verify_payment.php | 🔴 Critical |
| C-4 | Race Condition (Double-Claim) | claim.php, telegram_webhook.php, bot_worker.php | 🔴 Critical |
| C-5 | Spoofed Webhook | telegram_webhook.php | 🔴 Critical |
| H-1 | CSRF | auth.php, recover_account.php, claim.php, index.php | 🟠 High |
| H-2 | Account Takeover via Recovery | recover_account.php | 🟠 High |
| H-3 | PIN Brute-Force | auth.php | 🟠 High |
| H-4 | IDOR (Data Exposure) | check_status.php | 🟠 High |
| H-5 | File Disclosure | create_order.php, uploads/ | 🟠 High |
| H-6 | SSL Verification Disabled | config.php, verify_payment.php, claim.php | 🟠 High |
| H-7 | Name Overwrite | create_order.php | 🟠 High |
| H-8 | Replay Attack | verify_payment.php | 🟠 High |
| H-9 | Transaction Side-Effects | create_order.php | 🟠 High |
| M-1 | Performance (SHOW COLUMNS) | 6 files | 🟡 Medium |
| M-2 | DDL in Hot Path | config.php | 🟡 Medium |
| M-3 | Polling DoS | dashboard.php | 🟡 Medium |
| M-4 | Webhook Deletion | bot_worker.php | 🟡 Medium |
| M-5 | Open Redirect | auth.php | 🟡 Medium |
| M-6 | Error Disclosure | config.php, auth.php, recover_account.php, check_status.php | 🟡 Medium |
| M-7 | File Upload MIME Bypass | create_order.php | 🟡 Medium |
| M-8 | Stored XSS | dashboard.php | 🟡 Medium |
| M-9 | Debug Code in Prod | claim.php | 🟡 Medium |
| M-10 | Session Cookie Config | config.php | 🟡 Medium |
| M-11 | Ambiguous OR Query | verify_payment.php | 🟡 Medium |
| L-1 | Code Duplication | config.php, verify_payment.php, claim.php | 🔵 Low |
| L-2 | Logic Duplication | bot_worker.php, telegram_webhook.php | 🔵 Low |
| L-3 | Schema Drift | schema.sql | 🔵 Low |
| L-4 | i18n Assumption | config.php | 🔵 Low |
| L-5 | Dead File | config.production.php | 🔵 Low |
| L-6 | Hardcoded IP | config.php, verify_payment.php, claim.php | 🔵 Low |

---

> **Next Step:** Once you've reviewed this report, tell me which findings to prioritize and I will provide the complete remediation code for each.
