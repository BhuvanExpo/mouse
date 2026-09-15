# 🐭 Mouse. — Campus Peer-Service Platform

<div align="center">

![PHP](https://img.shields.io/badge/PHP-8.0+-777BB4?style=for-the-badge&logo=php&logoColor=white)
![MySQL](https://img.shields.io/badge/MySQL-8.0+-4479A1?style=for-the-badge&logo=mysql&logoColor=white)
![Razorpay](https://img.shields.io/badge/Razorpay-Payments-02042B?style=for-the-badge&logo=razorpay&logoColor=white)
![Telegram](https://img.shields.io/badge/Telegram-Bot-26A5E4?style=for-the-badge&logo=telegram&logoColor=white)
![Tailwind CSS](https://img.shields.io/badge/Tailwind-CSS-06B6D4?style=for-the-badge&logo=tailwindcss&logoColor=white)

**A production-ready campus peer-service platform that lets students outsource paperwork tasks — powered by Razorpay payments and real-time Telegram squad dispatch.**

</div>

---

## 📖 Table of Contents

1. [How It Works](#-how-it-works)
2. [How to Use It](#-how-to-use-it-student-flow)
3. [Squad Specialist Flow](#-squad-specialist-telegram-flow)
4. [Features](#-features)
5. [Tech Stack](#-tech-stack)
6. [Project Structure](#-project-structure)
7. [Self-Hosting Guide](#-self-hosting-guide)
8. [Configuration Reference](#-configuration-reference)
9. [Database Schema](#-database-schema)
10. [Security Architecture](#-security-architecture)

---

## 🧠 How It Works

Mouse. is a **3-sided marketplace** connecting students who need paperwork done → with a squad of peer specialists → coordinated via Telegram Bot.

```
Student                Platform                 Squad (Telegram)
   │                      │                          │
   │  1. Choose service   │                          │
   │─────────────────────>│                          │
   │  2. Fill form &      │                          │
   │     upload files     │                          │
   │─────────────────────>│                          │
   │  3. Pay via          │                          │
   │     Razorpay         │                          │
   │─────────────────────>│                          │
   │                      │  4. Signature verified   │
   │                      │     Order stored in DB   │
   │                      │  5. Telegram alert sent  │
   │                      │─────────────────────────>│
   │                      │                          │  6. Specialist clicks
   │                      │                          │     "Accept & Start"
   │                      │<─────────────────────────│
   │                      │  7. Status → in_progress │
   │  8. Dashboard shows  │                          │
   │     live status      │                          │
   │<─────────────────────│                          │
   │                      │                          │  9. Specialist marks
   │                      │                          │     "Done" when finished
   │                      │<─────────────────────────│
   │  10. Dashboard →     │                          │
   │      "Completed" ✅  │                          │
   │<─────────────────────│                          │
```

### The Full Order Lifecycle

| Stage | `job_status` | `payment_status` | Description |
|-------|-------------|-----------------|-------------|
| 1 | — | `pending` | Form submitted, Razorpay order created |
| 2 | `received` | `paid` | Payment verified, squad alert dispatched |
| 3 | `in_progress` | `paid` | Specialist accepted the task |
| 4 | `completed` | `paid` | Task marked done by specialist |

### Key Design Decisions

- **No admin portal needed** — squad specialists operate 100% through Telegram inline buttons.
- **Atomic state transitions** — database-level locks prevent two specialists from claiming the same order simultaneously.
- **HMAC-signed claim links** — each "Accept & Start" URL is cryptographically signed so only valid links from your server work.
- **Idempotency** — payment verification is guarded against duplicate processing and replay attacks.
- **Dual-environment** — auto-detects local (XAMPP / PHP server) vs. production and switches DB/URL configs automatically.

---

## 🎓 How to Use It (Student Flow)

### Step 1 — Choose a Service

Visit the homepage and pick a service category:

**💻 Software Services** (document / portal work)

| Service | What It Does | Price |
|---------|-------------|-------|
| SSP Scholarship / Bus Pass Filing | Fills the Online Portal for you | ₹99 |
| Research Paper / Thesis Formatting | Formats your paper to submission guidelines | ₹249 |
| Note Transcription | Converts handwritten notes to digital text | ₹2/page |

**🖥 Hardware Services** (printing, binding)

| Item | Price |
|------|-------|
| Black & White Printing | ₹2/page |
| Spiral Binding | ₹30 |
| Hard Cover Binding | ₹80 |
| Sticker Label | ₹20 |

### Step 2 — Fill the Form

- Enter your **name** and **WhatsApp number**
- Select a **deadline** for your task
- Upload any **required files** (PDF, DOC, DOCX, JPG, PNG — max 20 MB)
- Review the auto-calculated total amount

### Step 3 — Pay via Razorpay

A Razorpay checkout popup appears. Payment options:
- UPI (Google Pay, PhonePe, Paytm)
- Debit / Credit Card
- Net Banking
- Wallets

### Step 4 — Track on Dashboard

After payment, you are automatically logged in and redirected to your **Order Dashboard**:
- Real-time status badge (auto-refreshes every 10 seconds)
- Download output files once the task is completed
- Recover your account anytime with WhatsApp number + Order reference

---

## 📲 Squad Specialist (Telegram) Flow

1. Squad members join a **private Telegram group** where the bot posts alerts.
2. When a new paid order arrives, the bot sends:

```
🚨 NEW PAID TASK DISPATCH: #MOUSE-20260910-FECDF7

👤 Student:    Arjun Sharma
🛠  Task:      Research Paper / Thesis Formatting
💰 Paid:       ₹249.00
⏰ Deadline:   12 Sep 2026, 11:59 PM
📱 WhatsApp:   https://wa.me/919012345678
📎 Attachment: https://yourdomain.com/uploads/file.pdf

[🛠 Accept & Start]  [✅ Mark Done]  [💬 Chat on WhatsApp]
```

3. The **first specialist** to click **🛠 Accept & Start** atomically claims the task. Other specialists see it as already claimed.
4. When finished, they click **✅ Mark Done** — the student's dashboard immediately updates to `Completed ✅`.

---

## ✨ Features

- ✅ **Razorpay Payment Integration** — Full checkout with HMAC-SHA256 signature verification
- ✅ **Telegram Bot Dispatch** — Inline keyboard buttons with cryptographic claim links
- ✅ **Atomic Task Claiming** — Race-condition-safe with DB-level locking
- ✅ **Real-Time Dashboard** — Auto-polling order status every 10 seconds
- ✅ **Hardened Sessions** — HttpOnly, SameSite, Secure cookies with rotation on auth
- ✅ **CSRF Protection** — Synchronizer token on all state-mutating POST forms
- ✅ **Rate Limiting** — Brute-force protection on login and account recovery
- ✅ **File Upload Security** — MIME type validation, extension allowlist, .htaccess locking
- ✅ **Account Recovery** — Recover session via WhatsApp number + order reference
- ✅ **Dual-Environment Config** — Auto-switches local vs. production settings
- ✅ **Idempotency Guards** — Safe against payment replay attacks
- ✅ **No-Framework Architecture** — Pure PHP 8 + PDO, zero Composer dependencies

---

## 🧰 Tech Stack

| Layer | Technology |
|-------|-----------|
| **Backend** | PHP 8.0+ (procedural, no framework) |
| **Database** | MySQL 8.0 / MariaDB 10.6+ with PDO prepared statements |
| **Payments** | Razorpay Checkout SDK + Orders API |
| **Notifications** | Telegram Bot API (`sendMessage`, inline keyboards) |
| **Frontend** | Tailwind CSS CDN + Vanilla JavaScript |
| **Fonts** | Plus Jakarta Sans (Google Fonts) |
| **Hosting** | XAMPP, cPanel, InfinityFree, Hostinger, or any PHP host |

---

## 📁 Project Structure

```
mouse/
├── index.php              # Landing page & order intake form (multi-step wizard)
├── create_order.php       # Validates form, uploads files, creates Razorpay order
├── verify_payment.php     # Verifies Razorpay signature, stores order, dispatches Telegram alert
├── dashboard.php          # Student order tracking portal with real-time status polling
├── claim.php              # Squad action handler (Accept/Start/Done with HMAC verification)
├── check_status.php       # JSON API endpoint for dashboard polling
├── auth.php               # Login, logout, session management
├── recover_account.php    # Account recovery via WhatsApp + Order Reference
├── bot_worker.php         # Telegram bot command processor
├── telegram_webhook.php   # Webhook entry point (receives Telegram updates)
├── config.php             # Master config: DB, Razorpay, Telegram, sessions, helpers
├── config.production.php  # Thin production override (optional)
├── schema.sql             # MySQL database schema — run once to set up
├── .env.example           # Template for environment variables — copy to .env
├── uploads/               # Uploaded student files (execution-blocked by .htaccess)
└── README.md              # This file
```

---

## 🚀 Self-Hosting Guide

### Prerequisites

| Requirement | Minimum Version |
|------------|----------------|
| PHP | 8.0+ with `pdo_mysql`, `curl`, `fileinfo` extensions |
| MySQL / MariaDB | 8.0 / 10.6+ |
| Web Server | Apache (mod_rewrite) or Nginx |
| HTTPS | Required for Razorpay live keys |

---

### Option A — Local Development (XAMPP)

**1. Clone the repository**
```bash
git clone https://github.com/YOUR_USERNAME/mouse.git
cd mouse
```

**2. Place in XAMPP web root**
```bash
# macOS
mv mouse /Applications/XAMPP/xamppfiles/htdocs/mouse

# Linux
mv mouse /opt/lampp/htdocs/mouse

# Windows
# Move the folder to: C:\xampp\htdocs\mouse
```

**3. Import the database**

Open **phpMyAdmin** at `http://localhost/phpmyadmin`:
- Create a database named `mouse_db`
- Click **Import** → select `schema.sql` → click **Go**

Or via CLI:
```bash
mysql -u root -p -e "CREATE DATABASE mouse_db CHARACTER SET utf8mb4;"
mysql -u root -p mouse_db < schema.sql
```

**4. Configure credentials**
```bash
cp .env.example .env
```

Edit `.env`:
```env
DB_HOST=127.0.0.1
DB_NAME=mouse_db
DB_USER=root
DB_PASS=

BASE_URL=http://localhost/mouse

RAZORPAY_KEY_ID=rzp_test_XXXXXXXXXXXX
RAZORPAY_KEY_SECRET=XXXXXXXXXXXXXXXXXXXXXXXX

TELEGRAM_BOT_TOKEN=123456789:AABBCCDDEEFFaabbccddeeff
TELEGRAM_CHAT_ID=-1001234567890
APP_SECRET_KEY=any_random_32plus_char_secret_here
```

**5. Open in browser**
```
http://localhost/mouse/index.php
```

---

### Option B — PHP Built-in Server (Quickest for Dev)

```bash
git clone https://github.com/YOUR_USERNAME/mouse.git
cd mouse
cp .env.example .env
# Edit .env with your credentials
php -S localhost:8000
```

Open `http://localhost:8000` in your browser.

---

### Option C — Shared Hosting (cPanel / Hostinger / InfinityFree)

**1. Upload files via FTP**

Using FileZilla or another FTP client:
- Connect with your hosting FTP credentials
- Upload all project files to `public_html/` or the domain's `htdocs/`

Or via `curl` from your local terminal:
```bash
FTP_USER="your_ftp_user"
FTP_PASS="your_ftp_pass"
FTP_HOST="your_ftp_host"
REMOTE="ftp://${FTP_USER}:${FTP_PASS}@${FTP_HOST}/public_html"

for f in *.php schema.sql .env.example; do
  curl -T "$f" "${REMOTE}/$f"
done
```

**2. Create and import the database**
- Log in to **cPanel** → **MySQL Databases**
- Create a database + user and grant **All Privileges**
- Go to **phpMyAdmin** → select your new database → **Import** → `schema.sql`

**3. Create a `.env` file** in `public_html/` with your production values:
```env
DB_HOST=sql.your-host.com
DB_NAME=yourusername_mouse
DB_USER=yourusername_dbuser
DB_PASS=your_db_password

BASE_URL=https://yourdomain.com

RAZORPAY_KEY_ID=rzp_live_XXXXXXXXXXXX
RAZORPAY_KEY_SECRET=XXXXXXXXXXXXXXXXXXXXXXXX

TELEGRAM_BOT_TOKEN=123456789:AABBCCDDEEFFaabbccddeeff
TELEGRAM_CHAT_ID=-1001234567890
APP_SECRET_KEY=generate_a_long_random_secret_here
```

**4. Create and protect the uploads directory**
```bash
mkdir -p public_html/uploads
```

Create `public_html/uploads/.htaccess`:
```apache
Options -ExecCGI -Indexes
AddHandler cgi-script .php .php3 .php4 .php5 .phtml .pl .py .jsp .asp .sh .cgi
```

---

### Setting Up Telegram Bot

**Step 1: Create a Bot**
1. Open Telegram → search for **@BotFather**
2. Send `/newbot` and follow the prompts
3. Copy the **Bot Token** (format: `123456789:AABBCCDDEEFFaabbccddeeff`)

**Step 2: Create a Squad Group**
1. Create a new private Telegram group (e.g., "Mouse. Squad")
2. Add your bot to the group and make it an **Admin** (needed to post messages)

**Step 3: Get the Group Chat ID**
1. Send any message in your group
2. Visit this URL in your browser (replace `YOUR_BOT_TOKEN`):
   ```
   https://api.telegram.org/botYOUR_BOT_TOKEN/getUpdates
   ```
3. Find `"chat": {"id": -100XXXXXXXXXX}` — that negative number is your `TELEGRAM_CHAT_ID`

**Step 4: Register Webhook** (optional — for `/done` bot command support)
```bash
curl -X POST "https://api.telegram.org/bot<YOUR_BOT_TOKEN>/setWebhook" \
  -d "url=https://yourdomain.com/telegram_webhook.php" \
  -d "secret_token=your_webhook_secret"
```

**Step 5: Update `.env`**
```env
TELEGRAM_BOT_TOKEN=123456789:AABBCCDDEEFFaabbccddeeff
TELEGRAM_CHAT_ID=-1001234567890
TELEGRAM_WEBHOOK_SECRET=your_webhook_secret
```

---

### Setting Up Razorpay

**Step 1: Create an account** at [razorpay.com](https://razorpay.com)

**Step 2: Get Test API Keys**
- Dashboard → **Settings** → **API Keys** → **Generate Test Key**
- Copy the **Key ID** and **Key Secret**

**Step 3: Update `.env`**
```env
RAZORPAY_KEY_ID=rzp_test_XXXXXXXXXXXX
RAZORPAY_KEY_SECRET=XXXXXXXXXXXXXXXXXXXXXXXX
```

**Step 4: Test the payment flow**
- Use Razorpay test cards: `4111 1111 1111 1111` / Any future date / CVV `123`
- UPI Test ID: `success@razorpay`

**Step 5: Go Live**
- Complete KYC on Razorpay dashboard
- Replace test keys with live keys (`rzp_live_...`)
- Ensure your site has **HTTPS**

---

## ⚙️ Configuration Reference

All settings can be provided via `.env` or directly in `config.php`.

| Variable | Description | Example |
|----------|-------------|---------|
| `DB_HOST` | MySQL server hostname | `127.0.0.1` |
| `DB_PORT` | MySQL port | `3306` |
| `DB_NAME` | Database name | `mouse_db` |
| `DB_USER` | Database username | `root` |
| `DB_PASS` | Database password | `your_password` |
| `BASE_URL` | Full URL to your app (no trailing slash) | `https://yourdomain.com` |
| `RAZORPAY_KEY_ID` | Razorpay API Key ID | `rzp_test_XXXX` |
| `RAZORPAY_KEY_SECRET` | Razorpay API Secret | `XXXXXX` |
| `RAZORPAY_CURRENCY` | Payment currency | `INR` |
| `TELEGRAM_BOT_TOKEN` | Bot token from @BotFather | `123:AAAA...` |
| `TELEGRAM_CHAT_ID` | Squad group chat ID (negative for groups) | `-1001234567890` |
| `TELEGRAM_WEBHOOK_SECRET` | Webhook secret for verifying bot updates | `any_random_secret` |
| `SQUAD_LEAD_NUMBER` | WhatsApp number for escalations | `919012345678` |
| `APP_SECRET_KEY` | HMAC secret for signed claim URLs (**keep private!**) | `32+char_random_string` |

---

## 🗄️ Database Schema

```sql
users
├── id               INT PK AUTO_INCREMENT
├── name             VARCHAR(100)
├── whatsapp_number  VARCHAR(15)
├── pin_hash         VARCHAR(255)     -- bcrypt 4-digit PIN
├── remember_token   VARCHAR(100)     -- persistent login token
└── created_at       TIMESTAMP

orders
├── id                   INT PK AUTO_INCREMENT
├── order_reference      VARCHAR(50) UNIQUE  -- e.g. MOUSE-20260910-FECDF7
├── user_id              INT FK → users.id
├── category             ENUM(hardware, software)
├── service_title        VARCHAR(255)
├── page_count           INT NULL
├── deadline             DATETIME
├── file_path            VARCHAR(255)        -- relative path in /uploads
├── output_file_url      VARCHAR(255)        -- delivery file URL
├── amount               DECIMAL(10,2)
├── currency             VARCHAR(5)
├── payment_status       ENUM(pending, paid, failed)
├── razorpay_order_id    VARCHAR(100)
├── razorpay_payment_id  VARCHAR(100)
├── job_status           ENUM(received, in_progress, completed)
├── assigned_member      VARCHAR(100)        -- specialist who claimed it
├── telegram_message_id  VARCHAR(50)
├── created_at           TIMESTAMP
└── updated_at           TIMESTAMP ON UPDATE CURRENT_TIMESTAMP

login_attempts          -- rate-limit / brute-force protection
├── id                   INT PK
├── identifier           VARCHAR(100)   -- phone number or IP
├── attempt_type         VARCHAR(50)
└── attempted_at         TIMESTAMP
```

---

## 🔒 Security Architecture

| Threat | Mitigation |
|--------|-----------|
| **SQL Injection** | PDO prepared statements everywhere, zero raw string interpolation |
| **IDOR on claim links** | HMAC-SHA256 signed tokens — forging requires knowing `APP_SECRET_KEY` |
| **CSRF** | Synchronizer tokens on all POST forms |
| **Payment Replay** | Idempotency: `payment_status = 'paid'` guard before processing |
| **Race Conditions** | `SELECT ... FOR UPDATE` + atomic `UPDATE WHERE job_status = 'received'` |
| **Session Hijacking** | HttpOnly + SameSite=Lax + Secure cookies, rotation on login |
| **Brute Force** | Rate limiting: 5 attempts / 30 min per identifier |
| **File Execution** | uploads/.htaccess blocks all script execution in uploads dir |
| **XSS** | `htmlspecialchars()` on all user-controlled output |
| **Directory Traversal** | `basename()` on all file paths |

---

## 📜 License

MIT License — free to use, modify, and deploy for your own campus.

---

<div align="center">
Made with ❤️ for campus students · Built by <a href="https://github.com/bhuvangm">@bhuvangm</a>
</div>
