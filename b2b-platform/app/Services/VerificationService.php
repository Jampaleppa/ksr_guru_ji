<?php
declare(strict_types=1);

namespace App\Services;

use App\Helpers\Database;
use App\Helpers\Response;
use App\Models\BusinessProfile;
use RuntimeException;

/**
 * Business Verification & Private KYC Document Service
 */
final class VerificationService
{
    private BusinessProfile $businessModel;

    public function __construct(?BusinessProfile $businessModel = null)
    {
        $this->businessModel = $businessModel ?? new BusinessProfile();
    }

    public function isBusinessVerified(int $businessId): bool
    {
        return $this->businessModel->isVerified($businessId);
    }

    /**
     * Enforce that a business is approved and active before publishing/selling.
     */
    public function requireVerifiedBusiness(int $businessId): array
    {
        $business = $this->businessModel->findById($businessId);
        if ($business === null) {
            Response::error('Business profile not found.', 404, [], 'BUSINESS_NOT_FOUND');
        }

        if (($business['verification_status'] ?? '') !== 'approved' || ($business['status'] ?? '') !== 'active') {
            Response::error(
                'Unverified or inactive businesses cannot publish products or sell on the marketplace.',
                403,
                [
                    'verification_status' => $business['verification_status'] ?? 'pending',
                    'status' => $business['status'] ?? 'pending',
                ],
                'SELLER_NOT_VERIFIED'
            );
        }

        return $business;
    }

    public function userHasBusinessAccess(int $userId, int $businessId, array $userRoles = []): bool
    {
        if (array_intersect($userRoles, ['admin', 'super_admin', 'verifier']) !== []) {
            return true;
        }

        $pdo = Database::getInstance()->getConnection();
        $stmt = $pdo->prepare(
            'SELECT COUNT(*) FROM business_profiles bp
             LEFT JOIN business_users bu ON bu.business_id = bp.id AND bu.user_id = :uid1 AND bu.is_active = 1
             WHERE bp.id = :bid
               AND (bp.owner_user_id = :uid2 OR bu.user_id IS NOT NULL)
               AND bp.deleted_at IS NULL'
        );
        $stmt->execute([
            ':uid1' => $userId,
            ':uid2' => $userId,
            ':bid' => $businessId,
        ]);

        return (int) $stmt->fetchColumn() > 0;
    }

    public function buildVerificationTracker(array $business, array $documents, array $history): array
    {
        $vStatus = (string) ($business['verification_status'] ?? 'pending');
        $hasDocs = count($documents) > 0;

        $steps = [
            [
                'key' => 'profile_submitted',
                'label' => 'Business Profile Submitted',
                'completed' => true,
            ],
            [
                'key' => 'documents_uploaded',
                'label' => 'KYC Documents Uploaded',
                'completed' => $hasDocs || in_array($vStatus, ['under_review', 'approved'], true),
            ],
            [
                'key' => 'under_review',
                'label' => 'Compliance Review',
                'completed' => in_array($vStatus, ['under_review', 'approved', 'rejected', 'suspended'], true),
            ],
            [
                'key' => 'final_decision',
                'label' => match ($vStatus) {
                    'approved' => 'Verified & Approved',
                    'rejected' => 'Rejected',
                    'suspended' => 'Suspended',
                    default => 'Awaiting Approval',
                },
                'completed' => $vStatus === 'approved',
            ],
        ];

        $latestRemark = null;
        if ($history !== []) {
            $latestRemark = $history[0]['reviewer_notes'] ?? null;
        }

        return [
            'business_id' => (int) $business['id'],
            'verification_status' => $vStatus,
            'status' => (string) ($business['status'] ?? 'pending'),
            'verified_at' => $business['verified_at'] ?? null,
            'steps' => $steps,
            'remarks' => $latestRemark,
            'history' => $history,
        ];
    }

    /**
     * Store KYC document strictly in storage/documents/{businessId}/ (never in public/).
     */
    public function storePrivateDocument(
        int $businessId,
        array $file,
        string $documentType,
        ?string $documentNumber,
        int $uploadedBy
    ): array {
        if (($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
            throw new RuntimeException('File upload failed with error code: ' . (string) ($file['error'] ?? 'unknown'));
        }

        $tmpPath = (string) ($file['tmp_name'] ?? '');
        if ($tmpPath === '' || !is_uploaded_file($tmpPath)) {
            throw new RuntimeException('Invalid uploaded file.');
        }

        $appConfig = require B2B_ROOT . '/config/app.php';
        $uploadCfg = $appConfig['uploads'] ?? [];
        $maxBytes = (int) ($uploadCfg['max_size_bytes'] ?? (10 * 1024 * 1024));
        $allowedMimes = (array) ($uploadCfg['allowed_doc_mimes'] ?? ['application/pdf', 'image/jpeg', 'image/png', 'image/webp']);
        $allowedExts = (array) ($uploadCfg['allowed_doc_extensions'] ?? ['pdf', 'jpg', 'jpeg', 'png', 'webp']);

        $fileSize = (int) ($file['size'] ?? 0);
        if ($fileSize <= 0 || $fileSize > $maxBytes) {
            throw new RuntimeException('File size must be between 1 byte and ' . (int) ($maxBytes / 1048576) . ' MB.');
        }

        $originalName = basename((string) ($file['name'] ?? 'document'));
        $ext = strtolower(pathinfo($originalName, PATHINFO_EXTENSION));
        if (!in_array($ext, $allowedExts, true)) {
            throw new RuntimeException('Unsupported file extension. Allowed: ' . implode(', ', $allowedExts));
        }

        $finfo = new \finfo(FILEINFO_MIME_TYPE);
        $mimeType = (string) $finfo->file($tmpPath);
        if (!in_array($mimeType, $allowedMimes, true)) {
            throw new RuntimeException('Unsupported file MIME type: ' . $mimeType);
        }

        $baseStorage = rtrim((string) ($appConfig['paths']['documents'] ?? (B2B_ROOT . '/storage/documents')), '/\\');
        $targetDir = $baseStorage . DIRECTORY_SEPARATOR . $businessId;
        if (!is_dir($targetDir) && !mkdir($targetDir, 0750, true) && !is_dir($targetDir)) {
            throw new RuntimeException('Failed to create private document storage directory.');
        }

        $safeType = preg_replace('/[^a-z0-9_\-]/i', '_', $documentType) ?: 'doc';
        $storedName = $safeType . '_' . bin2hex(random_bytes(12)) . '.' . $ext;
        $destPath = $targetDir . DIRECTORY_SEPARATOR . $storedName;

        if (!move_uploaded_file($tmpPath, $destPath)) {
            throw new RuntimeException('Failed to move uploaded document to private storage.');
        }

        $relativePrivatePath = 'storage/documents/' . $businessId . '/' . $storedName;

        $docId = $this->businessModel->addDocument($businessId, [
            'document_type' => $documentType,
            'document_number' => $documentNumber,
            'file_path' => $relativePrivatePath,
            'original_filename' => $originalName,
            'mime_type' => $mimeType,
            'file_size' => $fileSize,
            'verification_status' => 'pending',
            'uploaded_by' => $uploadedBy,
        ]);

        return [
            'id' => $docId,
            'business_id' => $businessId,
            'document_type' => $documentType,
            'document_number' => $documentNumber,
            'original_filename' => $originalName,
            'mime_type' => $mimeType,
            'file_size' => $fileSize,
            'verification_status' => 'pending',
        ];
    }
}
