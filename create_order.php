<?php
/**
 * Mouse. - Backend Order Creation Endpoint
 * Validates student inputs, handles optional file uploads, records pending orders,
 * enforces CSRF protection (H-1), and creates Razorpay checkout orders.
 */

header('Content-Type: application/json; charset=utf-8');
require_once __DIR__ . '/config.php';

// Only allow POST requests
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['success' => false, 'message' => 'Method not allowed. Use POST.']);
    exit;
}

// ============================================================================
// 1. CSRF PROTECTION (H-1)
// ============================================================================
$csrfToken = $_SERVER['HTTP_X_CSRF_TOKEN'] ?? ($_POST['csrf_token'] ?? '');
if (!verifyCsrfToken($csrfToken)) {
    http_response_code(403);
    echo json_encode([
        'success' => false, 
        'message' => 'Security validation failed. Please refresh the page and try again.'
    ]);
    exit;
}

try {
    // 2. Sanitize & Validate Text Inputs
    $name         = trim($_POST['name'] ?? '');
    $whatsapp     = trim($_POST['whatsapp_number'] ?? '');
    $category     = trim($_POST['category'] ?? 'hardware');
    $serviceTitle = trim($_POST['service_title'] ?? '');
    $deadline     = trim($_POST['deadline'] ?? '');
    $totalAmount  = (float) ($_POST['total_amount'] ?? 0.00);
    $pageCount    = isset($_POST['page_count']) ? (int) $_POST['page_count'] : null;

    if (empty($name) || strlen($name) < 2) {
        throw new Exception('Please enter a valid student name.');
    }

    $cleanWhatsApp = formatWhatsAppNumber($whatsapp);
    if (strlen($cleanWhatsApp) < 10 || strlen($cleanWhatsApp) > 15) {
        throw new Exception('Please enter a valid 10-digit WhatsApp number.');
    }

    if (!in_array($category, ['hardware', 'software'], true)) {
        throw new Exception('Invalid assistance category selected.');
    }

    if (empty($serviceTitle)) {
        throw new Exception('Invalid task selected.');
    }

    if (empty($deadline)) {
        throw new Exception('Please specify a task deadline.');
    }

    $deadlineTimestamp = strtotime($deadline);
    if (!$deadlineTimestamp || $deadlineTimestamp < time()) {
        throw new Exception('Task deadline must be a future date and time.');
    }
    $formattedDeadline = date('Y-m-d H:i:s', $deadlineTimestamp);

    if ($totalAmount <= 0) {
        throw new Exception('Invalid order calculation amount.');
    }

    // 3. Handle File Upload (Strictly Optional)
    $relativeFilePath = null;
    $targetFilePath   = null;

    if (isset($_FILES['document']) && $_FILES['document']['error'] !== UPLOAD_ERR_NO_FILE) {
        $file = $_FILES['document'];
        if ($file['error'] !== UPLOAD_ERR_OK) {
            $uploadErrors = [
                UPLOAD_ERR_INI_SIZE   => 'Uploaded file exceeds server size limit.',
                UPLOAD_ERR_FORM_SIZE  => 'Uploaded file exceeds form limit.',
                UPLOAD_ERR_PARTIAL    => 'File was only partially uploaded.',
                UPLOAD_ERR_NO_TMP_DIR => 'Missing temporary folder on server.',
                UPLOAD_ERR_CANT_WRITE => 'Failed to write file to disk.',
            ];
            throw new Exception($uploadErrors[$file['error']] ?? 'File upload error occurred.');
        }

        $maxBytes = MAX_FILE_SIZE_MB * 1024 * 1024;
        if ($file['size'] > $maxBytes) {
            throw new Exception("Uploaded file exceeds the " . MAX_FILE_SIZE_MB . "MB limit.");
        }

        $ext = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
        $allowedExtensions = ['pdf', 'docx', 'zip', 'png', 'jpg', 'jpeg'];
        if (!in_array($ext, $allowedExtensions, true)) {
            throw new Exception('Only PDF, Word (.docx), Archive (.zip), or Images (.png, .jpg) are accepted.');
        }

        // M-7: Deep MIME inspection to prevent file extension spoofing
        if (class_exists('finfo')) {
            $finfo = new finfo(FILEINFO_MIME_TYPE);
            $detectedMime = $finfo->file($file['tmp_name']);
            $allowedMimes = [
                'pdf'  => ['application/pdf'],
                'docx' => ['application/vnd.openxmlformats-officedocument.wordprocessingml.document', 'application/zip', 'application/octet-stream'],
                'zip'  => ['application/zip', 'application/x-zip-compressed', 'multipart/x-zip', 'application/octet-stream'],
                'png'  => ['image/png'],
                'jpg'  => ['image/jpeg', 'image/pjpeg'],
                'jpeg' => ['image/jpeg', 'image/pjpeg']
            ];
            if (isset($allowedMimes[$ext]) && !in_array($detectedMime, $allowedMimes[$ext], true)) {
                throw new Exception('Security validation failed: File content does not match its file extension.');
            }
        }

        $uploadDir = __DIR__ . DIRECTORY_SEPARATOR . 'uploads';
        if (!file_exists($uploadDir)) {
            @mkdir($uploadDir, 0755, true);
        }

        $uniqueFileName   = 'mouse_' . date('Ymd_His') . '_' . bin2hex(random_bytes(5)) . '.' . $ext;
        $targetFilePath   = $uploadDir . DIRECTORY_SEPARATOR . $uniqueFileName;
        $relativeFilePath = 'uploads/' . $uniqueFileName;

        if (!move_uploaded_file($file['tmp_name'], $targetFilePath)) {
            if (!copy($file['tmp_name'], $targetFilePath)) {
                throw new Exception('Could not save uploaded file to server storage.');
            }
        }
    }

    // 4. Database Operations: Upsert User & Insert Order
    $userPin = trim($_POST['user_pin'] ?? '');
    $pinHash = (!empty($userPin) && strlen($userPin) >= 4) ? password_hash($userPin, PASSWORD_DEFAULT) : null;

    $pdo = getDB();
    $pdo->beginTransaction();

    // Check if user already exists
    $stmt = $pdo->prepare("SELECT id, name, pin_hash FROM users WHERE whatsapp_number = ? LIMIT 1");
    $stmt->execute([$cleanWhatsApp]);
    $user = $stmt->fetch();

    $currentUser = getCurrentUser();
    if ($user) {
        $userId = (int) $user['id'];
        $resolvedName = $user['name'] ?? 'Student';
        // H-7: Only update existing user name if authenticated as this user or previous name was default
        if ($currentUser && (int)$currentUser['id'] === $userId) {
            $updateUser = $pdo->prepare("UPDATE users SET name = ? WHERE id = ?");
            $updateUser->execute([$name, $userId]);
            $resolvedName = $name;
        } elseif (empty($user['name']) || $user['name'] === 'Student') {
            $updateUser = $pdo->prepare("UPDATE users SET name = ? WHERE id = ?");
            $updateUser->execute([$name, $userId]);
            $resolvedName = $name;
        }

        if ($pinHash && empty($user['pin_hash'])) {
            $updatePin = $pdo->prepare("UPDATE users SET pin_hash = ? WHERE id = ?");
            $updatePin->execute([$pinHash, $userId]);
        }
    } else {
        $resolvedName = $name;
        if ($pinHash) {
            $insertUser = $pdo->prepare("INSERT INTO users (name, whatsapp_number, pin_hash) VALUES (?, ?, ?)");
            $insertUser->execute([$name, $cleanWhatsApp, $pinHash]);
        } else {
            $insertUser = $pdo->prepare("INSERT INTO users (name, whatsapp_number) VALUES (?, ?)");
            $insertUser->execute([$name, $cleanWhatsApp]);
        }
        $userId = (int) $pdo->lastInsertId();
    }

    // Generate canonical order reference: MOUSE-YYYYMMDD-XXXXXX
    $orderRef      = generateOrderReference();
    $amountInPaise = (int) round($totalAmount * 100);

    // 5. Create Razorpay Order via REST API
    $razorpayOrderId = null;
    $isDummyKey = (strpos(RAZORPAY_KEY_ID, 'YourKey') !== false || empty(RAZORPAY_KEY_ID));

    if (!$isDummyKey) {
        $rzpUrl = 'https://api.razorpay.com/v1/orders';
        $rzpPayload = json_encode([
            'amount'   => $amountInPaise,
            'currency' => RAZORPAY_CURRENCY,
            'receipt'  => $orderRef,
            'notes'    => [
                'client_name'   => $name,
                'whatsapp'      => $cleanWhatsApp,
                'category'      => $category,
                'service_title' => $serviceTitle,
                'deadline'      => $formattedDeadline
            ]
        ]);

        $ch = curl_init();
        curl_setopt($ch, CURLOPT_URL, $rzpUrl);
        curl_setopt($ch, CURLOPT_USERPWD, RAZORPAY_KEY_ID . ':' . RAZORPAY_KEY_SECRET);
        curl_setopt($ch, CURLOPT_POST, true);
        curl_setopt($ch, CURLOPT_POSTFIELDS, $rzpPayload);
        curl_setopt($ch, CURLOPT_HTTPHEADER, ['Content-Type: application/json']);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_TIMEOUT, 12);
        curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, 4);
        curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, true);

        $rzpResponse = curl_exec($ch);
        $httpCode    = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $curlError   = curl_error($ch);
        curl_close($ch);

        if ($curlError) {
            throw new Exception("Payment gateway connection timed out. Please try again.");
        }

        $rzpData = json_decode($rzpResponse, true);
        if ($httpCode !== 200 || empty($rzpData['id'])) {
            $msg = $rzpData['error']['description'] ?? 'Razorpay order creation failed.';
            error_log("[Razorpay Order Error] " . $msg);
            throw new Exception("Payment gateway initialisation failed: " . $msg);
        }

        $razorpayOrderId = $rzpData['id'];
    } else {
        $razorpayOrderId = 'order_mock_' . bin2hex(random_bytes(7));
    }

    // 6. Insert Order into Database
    $safeFilePath = $relativeFilePath !== null ? $relativeFilePath : '';
    $insertSql = "
        INSERT INTO orders (
            user_id, order_reference, category, service_title, page_count, 
            amount, currency, deadline, file_path, payment_status, 
            razorpay_order_id, job_status
        ) VALUES (
            ?, ?, ?, ?, ?, 
            ?, ?, ?, ?, 'pending', 
            ?, 'received'
        )
    ";

    $insertOrder = $pdo->prepare($insertSql);
    $insertOrder->execute([
        $userId,
        $orderRef,
        $category,
        $serviceTitle,
        $pageCount,
        $totalAmount,
        RAZORPAY_CURRENCY,
        $formattedDeadline,
        $safeFilePath,
        $razorpayOrderId
    ]);

    $pdo->commit();

    // H-9: Establish session strictly after transaction commit
    loginUser($userId, $resolvedName, $cleanWhatsApp, true);
    $_SESSION['latest_order_ref'] = $orderRef;
    $_SESSION['user_whatsapp']    = $cleanWhatsApp;

    echo json_encode([
        'success'           => true,
        'order_id'          => $orderRef,
        'order_reference'   => $orderRef,
        'razorpay_order_id' => $razorpayOrderId,
        'amount'            => $amountInPaise,
        'currency'          => RAZORPAY_CURRENCY,
        'key'               => RAZORPAY_KEY_ID,
        'user_name'         => $name,
        'user_whatsapp'     => $cleanWhatsApp,
        'service_title'     => $serviceTitle,
        'is_mock'           => $isDummyKey
    ]);

} catch (Exception $e) {
    if (isset($pdo) && $pdo->inTransaction()) {
        $pdo->rollBack();
    }
    if (isset($targetFilePath) && file_exists($targetFilePath)) {
        @unlink($targetFilePath);
    }
    error_log("[Order Creation Error] " . $e->getMessage());
    http_response_code(400);
    echo json_encode(['success' => false, 'message' => $e->getMessage()]);
}
