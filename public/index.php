
<?php

require_once __DIR__ . '/../vendor/autoload.php';
require_once __DIR__ . '/../config/constants.php';
require_once __DIR__ . '/../config/app.php';
use Endroid\QrCode\QrCode;
use Endroid\QrCode\Encoding\Encoding;
use Endroid\QrCode\ErrorCorrectionLevel;
use Endroid\QrCode\Writer\PngWriter;
$appConfig = require __DIR__ . '/../config/app.php';
if ($appConfig['environment'] === 'development') {
    error_reporting(E_ALL);
    ini_set('display_errors', 1);
} else {
    error_reporting(0);
    ini_set('display_errors', 0);
}

// Set timezone
date_default_timezone_set($appConfig['timezone']);

// Autoloader for our classes
spl_autoload_register(function ($class) {
    $file = __DIR__ . '/../src/' . $class . '.php';
    if (file_exists($file)) {
        require_once $file;
    }
});

// Ensure HTTPS enforcement (for production)
if ($appConfig['environment'] === 'production' && (!isset($_SERVER['HTTPS']) || $_SERVER['HTTPS'] !== 'on')) {
    http_response_code(403);
    echo json_encode(['error' => 'HTTPS required']);
    exit;
}

// Router
$method = $_SERVER['REQUEST_METHOD'];
$uri = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
$uri = rtrim($uri, '/');

try {
    if ($method === 'POST' && $uri === '/upi/generate-link') {
        handleGenerateLink();
    } elseif ($method === 'GET' && preg_match('/^\/upi\/status\/([a-zA-Z0-9_]+)$/', $uri, $matches)) {
        handleStatus($matches[1]);
    } elseif ($method === 'GET' && preg_match('/^\/upi\/qrcode-image\/([a-zA-Z0-9_]+)$/', $uri, $matches)) {
        serveQrImage($matches[1]);
    } else {
        http_response_code(404);
        echo json_encode(['error' => 'Endpoint not found']);
    }
} catch (Exception $e) {
    error_log($e->getMessage());
    http_response_code(500);
    echo json_encode(['error' => 'Internal server error']);
}

function handleGenerateLink(): void
{
    // 1. Authenticate client
    $auth = new Auth();
    $client = $auth->authenticate();

    // 2. Rate limiting
    $rateLimiter = new RateLimiter();
    $rateLimiter->checkLimit($client['client_id']);

    // 3. Parse and validate input
    $input = json_decode(file_get_contents('php://input'), true);
    if (!$input) {
        http_response_code(400);
        echo json_encode(['error' => 'Invalid JSON payload']);
        exit;
    }

    $required = ['payer_name', 'amount', 'notes'];
    foreach ($required as $field) {
        if (empty($input[$field])) {
            http_response_code(400);
            echo json_encode(['error' => "Missing required field: {$field}"]);
            exit;
        }
    }

    $payerName = trim($input['payer_name']);
    $amount = filter_var($input['amount'], FILTER_VALIDATE_FLOAT);
    $notes = trim($input['notes']);

    if ($amount === false || $amount <= 0) {
        http_response_code(400);
        echo json_encode(['error' => 'Amount must be a positive number']);
        exit;
    }

    if (strlen($payerName) > 100) {
        http_response_code(400);
        echo json_encode(['error' => 'Payer name too long (max 100 chars)']);
        exit;
    }

    if (strlen($notes) > 255) {
        http_response_code(400);
        echo json_encode(['error' => 'Notes too long (max 255 chars)']);
        exit;
    }

    // 4. Generate unique order_id
    $orderId = UpiLinkGenerator::generateOrderId();

    // 5. Store transaction with audit metadata
    $transactionManager = new TransactionManager();
    $requestMeta = [
        'ip' => $_SERVER['REMOTE_ADDR'] ?? '0.0.0.0',
        'headers' => json_encode(getallheaders())
    ];

    $transactionManager->createTransaction($client, [
        'amount' => $amount,
        'payer_name' => $payerName,
        'notes' => $notes
    ], $orderId, $requestMeta);

    // 6. Generate UPI deep link
    $upiLink = UpiLinkGenerator::generateLink(
        $client['merchant_vpa'],
        $payerName,
        $amount,
        $notes,
        $orderId
    );

    // 7.---- Generate QR code and save to temporary file ----
    $qrStorageDir = __DIR__ . '/../storage/qrcodes/';
    $qrFilePath = $qrStorageDir . $orderId . '.png';

    $writer = new PngWriter();
    
    // Create QrCode with size 300 and margin 10
    $qrCode = new QrCode(
        data: $upiLink,
        encoding: new Encoding('UTF-8'),
        errorCorrectionLevel: ErrorCorrectionLevel::Low,
        size: 300,
        margin: 10
    );
    $result = $writer->write($qrCode);

    file_put_contents($qrFilePath, $result->getString());

    // Build absolute URL to the QR code (via our new endpoint)
    $protocol = isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] === 'on' ? 'https' : 'http';
    $host = $_SERVER['HTTP_HOST'];
    $qrCodeUrl = $protocol . '://' . $host . '/upi/qrcode-image/' . $orderId;


    // 8. Return response
    echo json_encode([
        'upi_link' => $upiLink,
        'qr_code_url' => $qrCodeUrl,          // temporary, expiring URL
        'order_id' => $orderId
    ], JSON_UNESCAPED_SLASHES);
}

function handleStatus(string $orderId): void
{
    // Authenticate first
    $auth = new Auth();
    $client = $auth->authenticate();

    // Rate limit even for status checks
    $rateLimiter = new RateLimiter();
    $rateLimiter->checkLimit($client['client_id']);

    $transactionManager = new TransactionManager();
    $transaction = $transactionManager->getTransaction($orderId, $client['client_id']);

    if (!$transaction) {
        http_response_code(404);
        echo json_encode(['error' => 'Transaction not found']);
        exit;
    }

    echo json_encode([
        'order_id' => $transaction['order_id'],
        'amount' => $transaction['amount'],
        'payer_name' => $transaction['payer_name'],
        'notes' => $transaction['notes'],
        'status' => $transaction['status'],
        'created_at' => $transaction['created_at']
    ]);
}

function serveQrImage(string $orderId): void
{

    while (ob_get_level()) ob_end_clean();

    $db = Database::getInstance();
    $stmt = $db->prepare("SELECT qr_code_expires_at FROM transactions WHERE order_id = :order_id");
    $stmt->execute([':order_id' => $orderId]);
    $row = $stmt->fetch();
    
    if (!$row) {
        http_response_code(404);
        echo json_encode(['error' => 'Transaction not found']);
        exit;
    }    
    $expiresAt = strtotime($row['qr_code_expires_at']);
    $qrStorageDir = __DIR__ . '/../storage/qrcodes/';
    $qrFilePath = $qrStorageDir . $orderId . '.png';

    // File does not exist
    if (!file_exists($qrFilePath) or (time() > $expiresAt)) {
        http_response_code(404);
        echo json_encode(['error' => 'QR code not found or already expired.']);
        exit;
    }
    // Serve the image    
    header('Content-Type: image/png');
    header('Content-Length: ' . filesize($qrFilePath));
    header('Cache-Control: private, no-cache, no-store, must-revalidate');
    readfile($qrFilePath);
    exit;
}