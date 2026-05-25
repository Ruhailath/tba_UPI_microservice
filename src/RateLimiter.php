<?php

class RateLimiter
{
    private PDO $db;
    private int $maxRequests;
    private int $decayMinutes;

    public function __construct()
    {
        $this->db = Database::getInstance();
        $config = require __DIR__ . '/../config/app.php';
        $this->maxRequests = $config['rate_limit']['max_requests'];
        $this->decayMinutes = $config['rate_limit']['decay_minutes'];
        $this->cleanupOldRecords();
    }

    public function checkLimit(string $clientId): void
    {
        $windowStart = date('Y-m-d H:i:00', strtotime("now -{$this->decayMinutes} minutes"));
        
        // Insert or increment counter
        $stmt = $this->db->prepare("
            INSERT INTO rate_limits (client_id, window_start, request_count)
            VALUES (:client_id, :window_start, 1)
            ON DUPLICATE KEY UPDATE request_count = request_count + 1
        ");
        $stmt->execute([
            ':client_id' => $clientId,
            ':window_start' => $windowStart
        ]);

        // Check current count
        $stmt = $this->db->prepare("
            SELECT request_count FROM rate_limits
            WHERE client_id = :client_id AND window_start = :window_start
        ");
        $stmt->execute([
            ':client_id' => $clientId,
            ':window_start' => $windowStart
        ]);
        $count = (int)$stmt->fetchColumn();

        if ($count > $this->maxRequests) {
            http_response_code(429);
            echo json_encode(['error' => 'Rate limit exceeded. Try again later.']);
            exit;
        }
    }

    private function cleanupOldRecords(): void
    {
        $cutoff = date('Y-m-d H:i:00', strtotime("-{$this->decayMinutes} minutes"));
        $stmt = $this->db->prepare("DELETE FROM rate_limits WHERE window_start < :cutoff");
        $stmt->execute([':cutoff' => $cutoff]);
    }
}