<?php

namespace App\Models;

/**
 * Communication model / repository for Stage 5.
 *
 * Provides data access for the customer-support communication
 * tables introduced by 005_stage5_communications.sql:
 *  - communications            (inbound/outbound message records)
 *  - whatsapp_policy_templates (approved template registry)
 *  - whatsapp_webhook_security (webhook signature/replay audit)
 *  - customer_service_window   (24h service window + consent)
 *
 * All methods are read/write helpers for the controlled worker.
 * Production use is gated behind the ai_* feature flags and must
 * be reviewed before being enabled. Staging only: synthetic data.
 */
class Communication {

    protected $db;

    public function __construct($dbConnection = null) {
        $this->db = $dbConnection;
    }

    // ------------------------------------------------------------------
    // Communications
    // ------------------------------------------------------------------

    /** Insert a new communication record and return its id, or false. */
    public function create(array $data) {
        $fields = [
            'uid', 'channel', 'direction', 'user_id', 'conversation_id',
            'message_type', 'body', 'status', 'policy_result',
            'webhook_verified', 'service_window_ok', 'consent_ok',
            'error_code', 'provider', 'provider_message_id',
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
            return false;
        }
        $sql = 'INSERT INTO `communications` (' . implode(', ', $cols) . ')
                VALUES (' . implode(', ', $vals) . ')';
        $stmt = $this->db->prepare($sql);
        foreach ($fields as $f) {
            if (array_key_exists($f, $data)) {
                $stmt->bindValue(':' . $f, $data[$f]);
            }
        }
        if (!$stmt->execute()) {
            return false;
        }
        return (int) $this->db->lastInsertId();
    }

    /** Find a communication by its uid. */
    public function findByUid(string $uid): ?array {
        $stmt = $this->db->prepare('SELECT * FROM `communications` WHERE `uid` = :uid LIMIT 1');
        $stmt->execute([':uid' => $uid]);
        $row = $stmt->fetch();
        return $row ? $row : null;
    }

    /** Find communications for a user, newest first, with optional limit. */
    public function findByUser(int $userId, int $limit = 50): array {
        $stmt = $this->db->prepare('
            SELECT * FROM `communications`
            WHERE `user_id` = :user_id
            ORDER BY `created_at` DESC
            LIMIT :limit
        ');
        $stmt->bindValue(':user_id', $userId, \PDO::PARAM_INT);
        $stmt->bindValue(':limit', (int) $limit, \PDO::PARAM_INT);
        $stmt->execute();
        return $stmt->fetchAll() ?: [];
    }

    /** Update the status and provider fields of a communication. */
    public function updateStatus(int $id, string $status, array $extra = []): bool {
        $sets = ['`status` = :status'];
        $params = [':status' => $status];
        $allowed = ['provider_message_id', 'error_code', 'policy_result', 'webhook_verified', 'service_window_ok', 'consent_ok'];
        foreach ($allowed as $f) {
            if (array_key_exists($f, $extra)) {
                $sets[] = '`' . $f . '` = :' . $f;
                $params[':' . $f] = $extra[$f];
            }
        }
        $sql = 'UPDATE `communications` SET ' . implode(', ', $sets) .
               ', `updated_at` = CURRENT_TIMESTAMP WHERE `id` = :id';
        $params[':id'] = $id;
        $stmt = $this->db->prepare($sql);
        foreach ($params as $k => $v) {
            $stmt->bindValue($k, $v);
        }
        return $stmt->execute();
    }

    /** Mark a communication as processed (queued -> processing -> sent/delivered/failed). */
    public function markProcessed(int $id, string $status, array $extra = []): bool {
        return $this->updateStatus($id, $status, $extra);
    }

    // ------------------------------------------------------------------
    // WhatsApp policy templates
    // ------------------------------------------------------------------

    /** Get an active template by name. Returns null when not found/inactive. */
    public function getTemplate(string $templateName): ?array {
        $stmt = $this->db->prepare('
            SELECT * FROM `whatsapp_policy_templates`
            WHERE `template_name` = :name AND `is_active` = 1
            LIMIT 1
        ');
        $stmt->execute([':name' => $templateName]);
        $row = $stmt->fetch();
        return $row ? $row : null;
    }

    /** List active templates, optionally filtered by category. */
    public function listTemplates(?string $category = null): array {
        if ($category) {
            $stmt = $this->db->prepare('
                SELECT * FROM `whatsapp_policy_templates`
                WHERE `is_active` = 1 AND `category` = :category
                ORDER BY `template_name`
            ');
            $stmt->execute([':category' => $category]);
        } else {
            $stmt = $this->db->prepare('
                SELECT * FROM `whatsapp_policy_templates`
                WHERE `is_active` = 1
                ORDER BY `template_name`
            ');
            $stmt->execute();
        }
        return $stmt->fetchAll() ?: [];
    }

    // ------------------------------------------------------------------
    // WhatsApp webhook security audit
    // ------------------------------------------------------------------

    /** Record a webhook security audit entry. Returns the inserted id. */
    public function logWebhook(array $data): ?int {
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

    /** Check whether a webhook id has already been processed (replay detection). */
    public function webhookSeen(string $webhookId): bool {
        $stmt = $this->db->prepare('SELECT 1 FROM `whatsapp_webhook_security` WHERE `webhook_id` = :id LIMIT 1');
        $stmt->execute([':id' => $webhookId]);
        return $stmt->fetchColumn() !== false;
    }

    // ------------------------------------------------------------------
    // Customer service window & consent
    // ------------------------------------------------------------------

    /** Get (or create) the service-window row for a user. */
    public function getServiceWindow(int $userId): ?array {
        $stmt = $this->db->prepare('SELECT * FROM `customer_service_window` WHERE `user_id` = :id LIMIT 1');
        $stmt->execute([':id' => $userId]);
        $row = $stmt->fetch();
        if ($row) {
            return $row;
        }
        $stmt = $this->db->prepare('
            INSERT INTO `customer_service_window` (`user_id`) VALUES (:id)
        ');
        $stmt->bindValue(':id', $userId, \PDO::PARAM_INT);
        if (!$stmt->execute()) {
            return null;
        }
        return $this->getServiceWindow($userId);
    }

    /** Record an inbound message: touches the service window for the user. */
    public function touchInbound(int $userId): bool {
        $now = new \DateTimeImmutable('now', new \DateTimeZone('UTC'));
        $expires = $now->modify('+24 hour')->format('Y-m-d H:i:s');
        $stmt = $this->db->prepare('
            INSERT INTO `customer_service_window` (`user_id`, `last_inbound_at`, `window_expires_at`)
            VALUES (:id, :now, :expires)
            ON DUPLICATE KEY UPDATE
                `last_inbound_at` = :now,
                `window_expires_at` = :expires,
                `updated_at` = CURRENT_TIMESTAMP
        ');
        $stmt->bindValue(':id', $userId, \PDO::PARAM_INT);
        $stmt->bindValue(':now', $now->format('Y-m-d H:i:s'));
        $stmt->bindValue(':expires', $expires);
        return $stmt->execute();
    }

    /** Check whether the user is currently inside the 24h service window. */
    public function inServiceWindow(int $userId): bool {
        $row = $this->getServiceWindow($userId);
        if (!$row || empty($row['window_expires_at'])) {
            return false;
        }
        $now = new \DateTimeImmutable('now', new \DateTimeZone('UTC'));
        $expires = new \DateTimeImmutable($row['window_expires_at'], new \DateTimeZone('UTC'));
        return $now < $expires;
    }

    /** Record/refresh consent for a channel. channel in {whatsapp,sms,email}. */
    public function setConsent(int $userId, string $channel, bool $granted, ?string $version = null): bool {
        $col = 'consent_' . $channel;
        $allowed = ['consent_whatsapp', 'consent_sms', 'consent_email'];
        if (!in_array($col, $allowed, true)) {
            return false;
        }
        $sets = ['`' . $col . '` = :val', '`updated_at` = CURRENT_TIMESTAMP'];
        $params = [':val' => (int) $granted, ':id' => $userId];
        if ($granted) {
            $sets[] = '`consent_given_at` = CURRENT_TIMESTAMP';
            if ($version) {
                $sets[] = '`consent_version` = :ver';
                $params[':ver'] = $version;
            }
        }
        $sql = 'INSERT INTO `customer_service_window` (`user_id`, `' . $col . '`)
                VALUES (:id, :val)
                ON DUPLICATE KEY UPDATE ' . implode(', ', $sets);
        $stmt = $this->db->prepare($sql);
        foreach ($params as $k => $v) {
            $stmt->bindValue($k, $v);
        }
        return $stmt->execute();
    }

    /** Record an opt-out for the user (stops outbound messages). */
    public function optOut(int $userId): bool {
        $stmt = $this->db->prepare('
            INSERT INTO `customer_service_window` (`user_id`, `opted_out_at`)
            VALUES (:id, CURRENT_TIMESTAMP)
            ON DUPLICATE KEY UPDATE
                `opted_out_at` = CURRENT_TIMESTAMP,
                `updated_at` = CURRENT_TIMESTAMP
        ');
        $stmt->bindValue(':id', $userId, \PDO::PARAM_INT);
        return $stmt->execute();
    }

    /** Whether the user has opted out of outbound messages. */
    public function isOptedOut(int $userId): bool {
        $stmt = $this->db->prepare('SELECT `opted_out_at` FROM `customer_service_window` WHERE `user_id` = :id LIMIT 1');
        $stmt->execute([':id' => $userId]);
        $row = $stmt->fetch();
        return $row ? !empty($row['opted_out_at']) : false;
    }
}
