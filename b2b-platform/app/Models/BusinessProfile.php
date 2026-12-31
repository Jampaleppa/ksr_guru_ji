<?php
declare(strict_types=1);

namespace App\Models;

use PDO;

/**
 * Business Profile, KYC Documents & Verification Model
 */
class BusinessProfile extends BaseModel
{
    protected string $table = 'business_profiles';

    public function findByUserId(int $userId): ?array
    {
        $stmt = $this->db->prepare(
            'SELECT bp.* FROM business_profiles bp
             LEFT JOIN business_users bu ON bu.business_id = bp.id AND bu.user_id = :uid1 AND bu.is_active = 1
             WHERE (bp.owner_user_id = :uid2 OR bu.user_id IS NOT NULL)
               AND bp.deleted_at IS NULL
             ORDER BY bp.id DESC
             LIMIT 1'
        );
        $stmt->execute([':uid1' => $userId, ':uid2' => $userId]);
        $row = $stmt->fetch();
        return $row !== false ? $row : null;
    }

    public function getBusinessesForUser(int $userId): array
    {
        $stmt = $this->db->prepare(
            'SELECT DISTINCT bp.* FROM business_profiles bp
             LEFT JOIN business_users bu ON bu.business_id = bp.id AND bu.user_id = :uid1 AND bu.is_active = 1
             WHERE (bp.owner_user_id = :uid2 OR bu.user_id IS NOT NULL)
               AND bp.deleted_at IS NULL
             ORDER BY bp.id DESC'
        );
        $stmt->execute([':uid1' => $userId, ':uid2' => $userId]);
        return $stmt->fetchAll();
    }

    public function findByGstin(string $gstin): ?array
    {
        return $this->findOneBy(['gstin' => strtoupper(trim($gstin))]);
    }

    public function isVerified(int $businessId): bool
    {
        $stmt = $this->db->prepare(
            "SELECT COUNT(*) FROM business_profiles
             WHERE id = :id AND verification_status = 'approved' AND status = 'active' AND deleted_at IS NULL"
        );
        $stmt->execute([':id' => $businessId]);
        return (int) $stmt->fetchColumn() > 0;
    }

    public function getVerificationStatus(int $businessId): ?array
    {
        $business = $this->findById($businessId);
        if ($business === null) {
            return null;
        }

        $stmt = $this->db->prepare(
            'SELECT * FROM business_verifications WHERE business_id = :bid ORDER BY id DESC LIMIT 10'
        );
        $stmt->execute([':bid' => $businessId]);
        $history = $stmt->fetchAll();

        return [
            'business_id' => $businessId,
            'verification_status' => $business['verification_status'],
            'status' => $business['status'],
            'verified_at' => $business['verified_at'],
            'history' => $history,
        ];
    }

    public function listByStatus(?string $status = null, int $page = 1, int $perPage = 20): array
    {
        $conditions = [];
        if ($status !== null && $status !== '') {
            $conditions['verification_status'] = $status;
        }
        return $this->paginate($conditions, $page, $perPage, 'id DESC');
    }

    public function updateVerificationStatus(
        int $businessId,
        string $status,
        int $reviewerId,
        ?string $notes = null
    ): bool {
        $businessStatus = match ($status) {
            'approved' => 'active',
            'suspended' => 'suspended',
            'rejected' => 'inactive',
            default => 'pending',
        };

        $stmt = $this->db->prepare(
            'UPDATE business_profiles
             SET verification_status = :vstatus,
                 status = :bstatus,
                 verified_at = CASE WHEN :vstatus_chk = "approved" THEN NOW() ELSE verified_at END,
                 updated_at = NOW()
             WHERE id = :id AND deleted_at IS NULL'
        );
        $ok = $stmt->execute([
            ':vstatus' => $status,
            ':bstatus' => $businessStatus,
            ':vstatus_chk' => $status,
            ':id' => $businessId,
        ]);

        if ($ok) {
            $logStmt = $this->db->prepare(
                'INSERT INTO business_verifications
                    (business_id, verification_type, status, reviewed_by, reviewer_notes, reviewed_at, created_at)
                 VALUES
                    (:bid, :vtype, :status, :reviewer, :notes, NOW(), NOW())'
            );
            $logStmt->execute([
                ':bid' => $businessId,
                ':vtype' => 'kyc_full',
                ':status' => $status,
                ':reviewer' => $reviewerId,
                ':notes' => $notes,
            ]);
        }

        return $ok;
    }

    public function getDocuments(int $businessId): array
    {
        $stmt = $this->db->prepare(
            'SELECT id, business_id, document_type, document_number, original_filename, mime_type, file_size, verification_status, rejection_reason, created_at
             FROM business_documents
             WHERE business_id = :bid AND deleted_at IS NULL
             ORDER BY id DESC'
        );
        $stmt->execute([':bid' => $businessId]);
        return $stmt->fetchAll();
    }

    public function addDocument(int $businessId, array $docData): int
    {
        $stmt = $this->db->prepare(
            'INSERT INTO business_documents
                (business_id, document_type, document_number, file_path, original_filename, mime_type, file_size, verification_status, uploaded_by, created_at)
             VALUES
                (:business_id, :document_type, :document_number, :file_path, :original_filename, :mime_type, :file_size, :verification_status, :uploaded_by, NOW())'
        );
        $stmt->execute([
            ':business_id' => $businessId,
            ':document_type' => $docData['document_type'],
            ':document_number' => $docData['document_number'] ?? null,
            ':file_path' => $docData['file_path'],
            ':original_filename' => $docData['original_filename'] ?? null,
            ':mime_type' => $docData['mime_type'] ?? null,
            ':file_size' => (int) ($docData['file_size'] ?? 0),
            ':verification_status' => $docData['verification_status'] ?? 'pending',
            ':uploaded_by' => $docData['uploaded_by'] ?? null,
        ]);

        return (int) $this->db->lastInsertId();
    }

    public function addAddress(int $businessId, array $addressData): int
    {
        $stmt = $this->db->prepare(
            'INSERT INTO business_addresses
                (business_id, address_type, label, address_line1, address_line2, city, district, state, pincode, country, is_default, created_at)
             VALUES
                (:business_id, :address_type, :label, :address_line1, :address_line2, :city, :district, :state, :pincode, :country, :is_default, NOW())'
        );
        $stmt->execute([
            ':business_id' => $businessId,
            ':address_type' => $addressData['address_type'] ?? 'registered',
            ':label' => $addressData['label'] ?? 'Primary',
            ':address_line1' => $addressData['address_line1'] ?? $addressData['line1'] ?? '',
            ':address_line2' => $addressData['address_line2'] ?? $addressData['line2'] ?? null,
            ':city' => $addressData['city'] ?? '',
            ':district' => $addressData['district'] ?? null,
            ':state' => $addressData['state'] ?? 'Karnataka',
            ':pincode' => $addressData['pincode'] ?? '',
            ':country' => $addressData['country'] ?? 'India',
            ':is_default' => (int) ($addressData['is_default'] ?? 1),
        ]);

        return (int) $this->db->lastInsertId();
    }

    public function linkUser(int $businessId, int $userId, string $role = 'owner'): int
    {
        $stmt = $this->db->prepare(
            'INSERT INTO business_users (business_id, user_id, role_in_business, is_active, created_at)
             VALUES (:bid, :uid, :role, 1, NOW())
             ON DUPLICATE KEY UPDATE role_in_business = VALUES(role_in_business), is_active = 1'
        );
        $stmt->execute([
            ':bid' => $businessId,
            ':uid' => $userId,
            ':role' => $role,
        ]);
        return (int) $this->db->lastInsertId();
    }
}
