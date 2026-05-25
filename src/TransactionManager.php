<?php

class TransactionManager
{
    private PDO $db;

    public function __construct()
    {
        $this->db = Database::getInstance();
    }

    public function createTransaction(array $client, array $payload, string $orderId, array $requestMeta): array
    {
        $expiresAt = date('Y-m-d H:i:s', strtotime('+15 minutes'));

        $stmt = $this->db->prepare("
            INSERT INTO transactions 
            (client_id, order_id, amount, payer_name, notes, status, qr_code_expires_at, request_ip, request_headers)
            VALUES (:client_id, :order_id, :amount, :payer_name, :notes, 'PENDING', :expired_at, :ip, :headers)
        ");

        $stmt->execute([
            ':client_id' => $client['client_id'],
            ':order_id' => $orderId,
            ':amount' => $payload['amount'],
            ':payer_name' => $payload['payer_name'],
            ':notes' => $payload['notes'],
            ':expired_at' => $expiresAt,
            ':ip' => $requestMeta['ip'],
            ':headers' => $requestMeta['headers']
        ]);

        return [
            'order_id' => $orderId,
            'amount' => $payload['amount'],
            'payer_name' => $payload['payer_name']
        ];
    }

    public function getTransaction(string $orderId, string $clientId): ?array
    {
        $stmt = $this->db->prepare("
            SELECT order_id, amount, payer_name, notes, status, created_at
            FROM transactions
            WHERE order_id = :order_id AND client_id = :client_id
        ");
        $stmt->execute([':order_id' => $orderId, ':client_id' => $clientId]);
        $result = $stmt->fetch();

        return $result ?: null;
    }
}