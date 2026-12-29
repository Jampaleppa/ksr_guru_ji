<?php

namespace App\Services;

/**
 * WhatsApp webhook security service (Stage 5).
 *
 * Verifies the incoming webhook signature and performs replay detection.
 * Signing secret comes from the environment only (WHATSAPP_WEBHOOK_SECRET,
 * never committed). Returns a structured result the controlled worker uses
 * to accept or reject an inbound event.
 *
 * Production use is gated behind the ai_* feature flags and must be reviewed
 * before being enabled. Staging only: synthetic data.
 */
class CommunicationWebhookSecurityService {

    protected $db;

    public function __construct($dbConnection = null) {
        $this->db = $dbConnection;
    }

    /** HMAC-SHA256 verification of a WhatsApp webhook signature. */
    public function verifySignature(string $payload, string $signature): bool {
        $secret = getenv('WHATSAPP_WEBHOOK_SECRET');
        if ($secret === false || $secret === '') {
            return false;
        }
        $expected = hash_hmac('sha256', $payload, $secret);
        return hash_equals($expected, $signature);
    }

    /** Replay detection: has this webhook id already been processed? */
    public function isReplay(string $webhookId): bool {
        if ($this->db === null) {
            return false;
        }
        $stmt = $this->db->prepare('SELECT 1 FROM `whatsapp_webhook_security` WHERE `webhook_id` = :id LIMIT 1');
        $stmt->execute([':id' => $webhookId]);
        return $stmt->fetchColumn() !== false;
    }

    /** Record a webhook security audit entry. Returns inserted id or null. */
    public function logWebhook(array $data): ?int {
        if ($this->db === null) {
            return null;
        }
        $fields = [
            'webhook_id', 'event_type', 'source', 'signature',
            'signature_valid', 'replay_detected', 'ip_address',
            'user_agent', 'payload_hash', 'status',
        ];
        $cols = [];
        $vals = [];
        foreach ($fields as $f) {
            if (array_key_exists($f, $data)) {
                $cols[] = '`' . $f . '`';
                $vals[] = ':' . $f;
            }
        }
        if (empty($cols)) {
            return null;
        }
        $sql = 'INSERT INTO `whatsapp_webhook_security` (' . implode(', ', $cols) . ')
                VALUES (' . implode(', ', $vals) . ')';
        $stmt = $this->db->prepare($sql);
        foreach ($fields as $f) {
            if (array_key_exists($f, $data)) {
                $stmt->bindValue(':' . $f, $data[$f]);
            }
        }
        if (!$stmt->execute()) {
            return null;
        }
        return (int) $this->db->lastInsertId();
    }
}
