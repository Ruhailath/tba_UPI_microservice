<?php

class Auth
{
    private PDO $db;

    public function __construct()
    {
        $this->db = Database::getInstance();
    }

    /**
     * Authenticate client using client_id and api_key from headers
     * @return array Client data with merchant_vpa etc.
     * @throws Exception On authentication failure
     */
    public function authenticate(): array
    {
        $headers = getallheaders();
        $clientId = $headers['X-Client-Id'] ?? $_SERVER['HTTP_X_CLIENT_ID'] ?? null;
        $apiKey = $headers['X-API-Key'] ?? $_SERVER['HTTP_X_API_KEY'] ?? null;

        if (!$clientId || !$apiKey) {
            $this->fail('Missing authentication credentials', 401);
        }

        $stmt = $this->db->prepare("SELECT client_id, api_key_hash, merchant_vpa FROM clients WHERE client_id = :client_id");
        $stmt->execute([':client_id' => $clientId]);
        $client = $stmt->fetch();

        if (!$client || !password_verify($apiKey, $client['api_key_hash'])) {
            $this->fail('Invalid client credentials', 401);
        }

        return $client;
    }

    private function fail(string $message, int $code): void
    {
        http_response_code($code);
        echo json_encode(['error' => $message]);
        exit;
    }
}