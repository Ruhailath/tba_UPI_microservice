<?php
// CLI script to register a new client
// Usage: php create_client.php "merchant@vpa" [client_id_optional]
require_once __DIR__ . '/../config/constants.php';
require_once __DIR__ . '/../src/Database.php';

if (php_sapi_name() !== 'cli') {
    die("This script can only be run from command line.\n");
}

if ($argc < 2) {
    echo "Usage: php create_client.php <merchant_vpa> [client_id]\n";
    echo "Example: php create_client.php merchant@icici ORD123\n";
    exit(1);
}

$merchantVpa = $argv[1];
$clientId = $argv[2] ?? 'CLI_' . bin2hex(random_bytes(6));

// Generate a strong API key (32 bytes base64)
$apiKeyPlain = base64_encode(random_bytes(32));
$apiKeyHash = password_hash($apiKeyPlain, PASSWORD_BCRYPT, ['cost' => 12]);

try {
    $db = Database::getInstance();
    $stmt = $db->prepare("INSERT INTO clients (client_id, api_key_hash, merchant_vpa) VALUES (:id, :hash, :vpa)");
    $stmt->execute([
        ':id' => $clientId,
        ':hash' => $apiKeyHash,
        ':vpa' => $merchantVpa
    ]);
    
    echo "\n✅ Client registered successfully!\n";
    echo "Client ID: {$clientId}\n";
    echo "API Key (store securely): {$apiKeyPlain}\n";
    echo "Merchant VPA: {$merchantVpa}\n\n";
    echo "⚠️  Save this API key now — it will not be shown again.\n";
    
} catch (PDOException $e) {
    if ($e->errorInfo[1] == 1062) {
        echo "❌ Client ID '{$clientId}' already exists. Choose a different ID.\n";
    } else {
        echo "❌ Database error: " . $e->getMessage() . "\n";
    }
    exit(1);
}