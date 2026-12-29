<?php
// ============================================================================
// AI Enterprise — PublicDirectoryService
// Stage 7: Student, Public Office and Emergency Directory (Staging Only)
//
// Access rules (the security ground truth of this stage):
//   * source_listed / needs_review / rejected / archived  -> NEVER expose
//     non-emergency phone or email publicly.
//   * official_source                                      -> expose official
//     emergency numbers while review_expires_at is current; portals get links
//     only, no non-emergency phone/email.
//   * verified                                             -> expose phone /
//     email ONLY while review_expires_at is valid (<= 365 days in future).
//   * Emergency panel: tel:112 is always available, even without a database.
//
// KSR GURU JI is not an emergency dispatcher and makes no such claim.
// ============================================================================

namespace App\AI;

use App\Core\Database;

class PublicDirectoryService
{
    private Database $db;

    public function __construct(Database $db)
    {
        $this->db = $db;
    }

    /* -----------------------------------------------------------------------
       Search
       ---------------------------------------------------------------------- */

    /**
     * Search the public directory.
     *
     * @param string $q         free-text query
     * @param string|null $category one of education, scholarships, jobs_skills,
     *                              offices, public_services, emergency
     * @param string|null $location filter by location
     * @return array ['ok'=>bool, 'message'=>string, 'data'=>array, 'code'=>string]
     */
    public function search(string $q = '', ?string $category = null, ?string $location = null): array
    {
        try {
            $sql = "SELECT id, title, category, source_title, source_url,
                           destination_url, location, description, language,
                           status, phone, email, review_expires_at, is_emergency
                    FROM ai_public_directory
                    WHERE status IN ('source_listed','official_source','verified')
                      AND (review_expires_at IS NULL OR review_expires_at >= CURDATE())";
            $params = [];

            if ($q !== '') {
                $sql .= " AND (title LIKE ? OR description LIKE ? OR source_title LIKE ?)";
                $like = '%' . $q . '%';
                $params = array_merge($params, [$like, $like, $like]);
            }
            if ($category !== null) {
                $sql .= " AND category = ?";
                $params[] = $category;
            }
            if ($location !== null) {
                $sql .= " AND location = ?";
                $params[] = $location;
            }

            $sql .= " ORDER BY is_emergency DESC, title ASC LIMIT 50";
            $stmt = $this->db->pdo()->prepare($sql);
            $stmt->execute($params);
            $rows = $stmt->fetchAll();

            return $this->ok('results', $this->sanitizeRows($rows));
        } catch (\Throwable $e) {
            // Database not configured -> still return a usable empty result
            return $this->ok('results', []);
        }
    }

    /* -----------------------------------------------------------------------
       Emergency contacts (always returns 112 fallback)
       ---------------------------------------------------------------------- */

    /**
     * Emergency contacts. Always includes tel:112 as the prominent India
     * emergency number, even when the database is unavailable.
     *
     * @return array ['ok'=>bool, 'message'=>string, 'data'=>array]
     */
    public function emergencyContacts(): array
    {
        $contacts = [];

        try {
            $stmt = $this->db->pdo()->prepare(
                "SELECT title, category, source_title, source_url, destination_url,
                          location, description, language, phone, email,
                          review_expires_at, is_emergency
                   FROM ai_public_directory
                   WHERE status IN ('source_listed','official_source','verified')
                     AND is_emergency = 1
                     AND (review_expires_at IS NULL OR review_expires_at >= CURDATE())
                   ORDER BY title ASC"
            );
            $stmt->execute();
            $rows = $stmt->fetchAll();
            $contacts = $this->sanitizeRows($rows);
        } catch (\Throwable $e) {
            // fall back to the built-in emergency panel
        }

        // 112 is always present, even without a database
        $has112 = false;
        foreach ($contacts as $c) {
            if ((string) ($c['phone'] ?? '') === '112' || str_contains((string) ($c['destination_url'] ?? ''), '112')) {
                $has112 = true;
                break;
            }
        }
        if (!$has112) {
            array_unshift($contacts, [
                'title'             => 'Emergency Response 112 (India)',
                'category'          => 'emergency',
                'source_title'      => 'Ministry of Home Affairs — ERSS 112',
                'source_url'        => 'https://www.mha.gov.in/',
                'destination_url'   => 'tel:112',
                'location'          => 'India',
                'description'       => 'India single emergency number for police, fire and ambulance. KSR GURU JI is not an emergency dispatcher.',
                'language'          => 'en+kn',
                'phone'             => '112',
                'email'             => null,
                'review_expires_at' => null,
                'is_emergency'      => true,
            ]);
        }

        return $this->ok('emergency', $contacts);
    }

    /* -----------------------------------------------------------------------
       Admin review
       ---------------------------------------------------------------------- */

    /**
     * Admin review of a directory item.
     *
     * @param int $itemId
     * @param string $status one of source_listed, official_source, verified,
     *                       needs_review, rejected, archived
     * @param ?string $reviewExpiresAt
     * @param ?string $reviewerNotes
     * @param ?string $phone
     * @param ?string $email
     * @param ?string $destinationUrl
     * @param int $adminId
     * @return array
     */
    public function reviewItem(
        int $itemId,
        string $status,
        ?string $reviewExpiresAt = null,
        ?string $reviewerNotes = null,
        ?string $phone = null,
        ?string $email = null,
        ?string $destinationUrl = null,
        int $adminId = 0
    ): array {
        $allowed = ['source_listed','official_source','verified','needs_review','rejected','archived'];
        if (!in_array($status, $allowed, true)) {
            return $this->fail('invalid status');
        }

        // verified and official_source require a review expiry date
        if (in_array($status, ['verified','official_source'], true) && $reviewExpiresAt === null) {
            return $this->fail('review expiry date required for ' . $status);
        }

        // verified: expiry max 365 days in future
        if ($status === 'verified' && $reviewExpiresAt !== null) {
            $max = date('Y-m-d', strtotime('+365 days'));
            if ($reviewExpiresAt > $max) {
                return $this->fail('review expiry cannot be more than 365 days in the future');
            }
        }

        try {
            $this->db->beginTransaction();

            // capture old state for audit
            $old = $this->db->fetchOne(
                "SELECT status, phone, email, destination_url FROM ai_public_directory WHERE id = ?",
                [$itemId]
            );
            if ($old === null) {
                $this->db->rollback();
                return $this->fail('item not found');
            }

            $this->db->execute(
                "UPDATE ai_public_directory
                     SET status = ?,
                         review_expires_at = ?,
                         reviewer_notes = ?,
                         phone = ?,
                         email = ?,
                         destination_url = ?,
                         reviewed_by = ?,
                         updated_at = CURRENT_TIMESTAMP
                   WHERE id = ?",
                [
                    $status,
                    $reviewExpiresAt,
                    $reviewerNotes,
                    $phone,
                    $email,
                    $destinationUrl,
                    $adminId,
                    $itemId,
                ]
            );

            $this->db->execute(
                "INSERT INTO ai_directory_audit_logs
                     (item_id, action, old_status, new_status, admin_id, reviewer_notes)
                   VALUES (?, 'review', ?, ?, ?, ?)",
                [
                    $itemId,
                    $old['status'] ?? null,
                    $status,
                    $adminId,
                    $reviewerNotes,
                ]
            );

            $this->db->commit();
            return $this->ok('reviewed', ['id' => $itemId, 'status' => $status]);
        } catch (\Throwable $e) {
            try { $this->db->rollback(); } catch (\Throwable $e2) {}
            return $this->fail($e->getMessage());
        }
    }

    /* -----------------------------------------------------------------------
       Admin list
       ---------------------------------------------------------------------- */

    /**
     * List directory items for admin review, optionally filtered by status.
     *
     * @param string|null $status
     * @return array
     */
    public function listItems(?string $status = null): array
    {
        try {
            $sql = "SELECT id, title, category, source_title, source_url,
                           destination_url, location, description, language,
                           status, phone, email, review_expires_at,
                           reviewed_by, reviewer_notes, is_emergency,
                           created_at, updated_at
                    FROM ai_public_directory";
            $params = [];
            if ($status !== null) {
                $sql .= " WHERE status = ?";
                $params[] = $status;
            }
            $sql .= " ORDER BY is_emergency DESC, title ASC LIMIT 200";
            $stmt = $this->db->pdo()->prepare($sql);
            $stmt->execute($params);
            return $this->ok('items', $stmt->fetchAll());
        } catch (\Throwable $e) {
            return $this->ok('items', []);
        }
    }

    /* -----------------------------------------------------------------------
       Internal helpers
       ---------------------------------------------------------------------- */

    /**
     * Apply the contact-withholding policy to rows before returning them.
     */
    private function sanitizeRows(array $rows): array
    {
        $today = date('Y-m-d');
        $out   = [];
        foreach ($rows as $row) {
            $status = $row['status'] ?? 'source_listed';
            $emergency = !empty($row['is_emergency']);

            $rowCopy = $row;

            // Non-emergency contacts are only public when verified and current.
            if ($status !== 'verified' || $emergency) {
                unset($rowCopy['phone'], $rowCopy['email']);
            } elseif (!empty($row['review_expires_at']) && $row['review_expires_at'] < $today) {
                // verified but expired -> hide contacts again
                unset($rowCopy['phone'], $rowCopy['email']);
            } else {
                // verified + current: keep phone/email
            }

            // official_source portals: no non-emergency phone/email (emergency
            // helplines already handled above; keep official number only for
            // emergency records whose review is current).
            if ($status === 'official_source' && !$emergency) {
                unset($rowCopy['phone'], $rowCopy['email']);
            }

            // Always expose a direct emergency phone link label
            if ($emergency && !empty($row['phone'])) {
                $rowCopy['phone_link'] = 'tel:' . $row['phone'];
            }

            $out[] = $rowCopy;
        }
        return $out;
    }

    private function ok(string $key, $data): array
    {
        return ['ok' => true, 'key' => $key, 'data' => $data, 'code' => 'ok'];
    }

    private function fail(string $message): array
    {
        return ['ok' => false, 'error' => $message, 'code' => 'error'];
    }
}
