<?php
declare(strict_types=1);

namespace B2C\Models;

use PDO;

/**
 * B2C Customer, Addresses, Preferences & Loyalty Model
 */
class Customer extends BaseModel
{
    protected string $table = 'customers';

    public function findByIdentifier(string $identifier): ?array
    {
        $clean = trim($identifier);
        $stmt = $this->db->prepare(
            'SELECT * FROM customers WHERE (email = :email OR phone = :phone) AND deleted_at IS NULL LIMIT 1'
        );
        $stmt->execute([
            ':email' => strtolower($clean),
            ':phone' => $clean,
        ]);
        $row = $stmt->fetch();
        return $row !== false ? $row : null;
    }

    public function getAddresses(int $customerId): array
    {
        $stmt = $this->db->prepare(
            'SELECT * FROM customer_addresses WHERE customer_id = :cid AND deleted_at IS NULL ORDER BY is_default DESC, id DESC'
        );
        $stmt->execute([':cid' => $customerId]);
        return $stmt->fetchAll();
    }

    public function addAddress(int $customerId, array $data): int
    {
        if (!empty($data['is_default'])) {
            $this->db->prepare('UPDATE customer_addresses SET is_default = 0 WHERE customer_id = :cid')
                ->execute([':cid' => $customerId]);
        }

        $stmt = $this->db->prepare(
            'INSERT INTO customer_addresses
                (customer_id, label, recipient_name, phone, address_line1, address_line2, landmark, city, state, pincode, is_default, created_at)
             VALUES
                (:cid, :label, :recipient_name, :phone, :line1, :line2, :landmark, :city, :state, :pincode, :is_default, NOW())'
        );
        $stmt->execute([
            ':cid' => $customerId,
            ':label' => $data['label'] ?? 'Home',
            ':recipient_name' => $data['recipient_name'] ?? '',
            ':phone' => $data['phone'] ?? '',
            ':line1' => $data['address_line1'] ?? $data['line1'] ?? '',
            ':line2' => $data['address_line2'] ?? $data['line2'] ?? null,
            ':landmark' => $data['landmark'] ?? null,
            ':city' => $data['city'] ?? 'Gajendragad',
            ':state' => $data['state'] ?? 'Karnataka',
            ':pincode' => $data['pincode'] ?? '582114',
            ':is_default' => (int) ($data['is_default'] ?? 0),
        ]);
        return (int) $this->db->lastInsertId();
    }

    public function getPreferences(int $customerId): ?array
    {
        $stmt = $this->db->prepare('SELECT * FROM customer_preferences WHERE customer_id = :cid LIMIT 1');
        $stmt->execute([':cid' => $customerId]);
        $row = $stmt->fetch();
        return $row !== false ? $row : null;
    }

    public function upsertPreferences(int $customerId, array $prefs): bool
    {
        $stmt = $this->db->prepare(
            'INSERT INTO customer_preferences (customer_id, preferred_language, preferred_city, preferred_pincode, notify_whatsapp, notify_sms, updated_at)
             VALUES (:cid, :lang, :city, :pin, :wa, :sms, NOW())
             ON DUPLICATE KEY UPDATE
                preferred_language = VALUES(preferred_language),
                preferred_city = VALUES(preferred_city),
                preferred_pincode = VALUES(preferred_pincode),
                notify_whatsapp = VALUES(notify_whatsapp),
                notify_sms = VALUES(notify_sms),
                updated_at = NOW()'
        );
        return $stmt->execute([
            ':cid' => $customerId,
            ':lang' => $prefs['preferred_language'] ?? 'en',
            ':city' => $prefs['preferred_city'] ?? 'Gajendragad',
            ':pin' => $prefs['preferred_pincode'] ?? '582114',
            ':wa' => (int) ($prefs['notify_whatsapp'] ?? 1),
            ':sms' => (int) ($prefs['notify_sms'] ?? 1),
        ]);
    }

    public function getLoyaltyAccount(int $customerId): ?array
    {
        $stmt = $this->db->prepare('SELECT * FROM loyalty_accounts WHERE customer_id = :cid LIMIT 1');
        $stmt->execute([':cid' => $customerId]);
        $row = $stmt->fetch();
        if ($row === false) {
            return null;
        }

        $txStmt = $this->db->prepare(
            'SELECT * FROM loyalty_transactions WHERE loyalty_account_id = :lid ORDER BY id DESC LIMIT 20'
        );
        $txStmt->execute([':lid' => (int) $row['id']]);
        $row['transactions'] = $txStmt->fetchAll();
        return $row;
    }
}
