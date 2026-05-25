<?php

class UpiLinkGenerator
{
    public static function generateLink(string $merchantVpa, string $payerName, float $amount, string $notes, string $orderId): string
    {
        $params = [
            'pa' => $merchantVpa,
            'pn' => $payerName,
            'am' => number_format($amount, 2, '.', ''),
            'cu' => 'INR',
            'tn' => $notes,
            'tr' => $orderId
        ];

        $query = http_build_query($params, '', '&', PHP_QUERY_RFC3986);
        return 'upi://pay?' . $query;
    }

    public static function generateOrderId(): string
    {
        return 'ORD_' . bin2hex(random_bytes(8)) . '_' . time();
    }
}