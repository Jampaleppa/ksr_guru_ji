<?php
// ============================================================================
// AI Enterprise — HealthcareDirectoryService
// Stage 8: Healthcare Essential Services Directory (Staging Only)
//
// Access rules (the security ground truth of this stage):
//   * source_listed / needs_review / rejected / archived -> NEVER expose
//     phone or email publicly. Facility name, address and service tags only.
//   * verified -> expose phone / email ONLY while review_expires_at is valid
//     (<= 365 days in future).
//   * Emergency panel: tel:112 is always available, even without a database.
//
// KSR GURU JI is not a medical provider or emergency dispatcher and makes no
// such claim. All appointments are requests only; confirmation must come from
// the facility itself.
// ============================================================================

namespace App\AI;

use App\Core\Database;

class HealthcareDirectoryService
{
    private Database $db;

    public function __construct(Database $db)
    {
        $this->db = $db;
    }

    /* -----------------------------------------------------------------------
       Public search (read-only, no auth)
       ---------------------------------------------------------------------- */

    /**
     * Search healthcare facilities. Withholds phone/email unless verified +
     * review current. Emergency records keep tel: links.
     *
     * @return array ['ok'=>bool, 'message'=>string, 'data'=>array]
     */
    public function search(?string $q, ?string $category, ?string $city): array
    {
        try {
            $sql = "SELECT id, facility_name, category, facility_type, source_title,
                           source_url, destination_url, address, city, district,
                           pincode, phone, email, language, status,
                           review_expires_at, reviewer_notes, is_emergency,
                           operates_24x7, has_ambulance, has_icu, has_blood_bank,
                           trauma_care, maternity_services, dialysis
                    FROM health_facility_profiles
                    WHERE status IN ('source_listed','official_source','verified')
                      AND (review_expires_at IS NULL OR review_expires_at >= CURDATE())
                    " . ($q !== null && $q !== ''
                        ? " AND (facility_name LIKE ? OR category LIKE ? OR city LIKE ? OR address LIKE ?)"
                        : "") .
                        ($category !== null ? " AND category = ?" : "") .
                        ($city !== null ? " AND city = ?" : "") .
                        " ORDER BY is_emergency DESC, facility_name ASC LIMIT 50";

            $params = [];
            if ($q !== null && $q !== '') {
                $like = '%' . $q . '%';
                $params = array_merge($params, [$like, $like, $like, $like]);
            }
            if ($category !== null) {
                $params[] = $category;
            }
            if ($city !== null) {
                $params[] = $city;
            }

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
       Emergency contacts (always returns tel:112 fallback)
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
                "SELECT facility_name, category, source_title, source_url,
                          destination_url, address, city, description_placeholder,
                          phone, email, review_expires_at, is_emergency
                   FROM health_facility_profiles
                   WHERE status IN ('source_listed','official_source','verified')
                     AND is_emergency = 1
                     AND (review_expires_at IS NULL OR review_expires_at >= CURDATE())
                   ORDER BY facility_name ASC"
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
                'facility_name'    => 'Emergency Response 112 (India)',
                'category'         => 'emergency',
                'phone'            => '112',
                'phone_link'       => 'tel:112',
                'destination_url'  => 'tel:112',
                'address'          => 'India-wide',
                'city'             => 'Gadag',
                'description'      => 'India’s single emergency number. Police, Fire, Ambulance. Works even without a SIM card.',
                'is_emergency'     => 1,
                'operates_24x7'    => 1,
            ]);
        }

        return $this->ok('results', $contacts);
    }

    /* -----------------------------------------------------------------------
       Appointment consent + request (patient-facing, session-scoped)
       ---------------------------------------------------------------------- */

    /**
     * Record a patient's appointment consent for a facility.
     */
    public function recordConsent(string $sessionId, int $facilityId, string $consentText, ?string $ipAddress = null, ?string $userAgent = null): array
    {
        try {
            $this->db->beginTransaction();
            $this->db->execute(
                "INSERT INTO health_appointment_consents
                     (session_id, facility_id, consent_type, consent_text, ip_address, user_agent)
                   VALUES (?, 'appointment', ?, ?, ?, ?)",
                [$sessionId, $facilityId, $consentText, $ipAddress, $userAgent]
            );
            $this->db->commit();
            return $this->ok('consent_recorded', ['facility_id' => $facilityId]);
        } catch (\Throwable $e) {
            try { $this->db->rollback(); } catch (\Throwable $e2) {}
            return $this->fail($e->getMessage());
        }
    }

    /**
     * Create an appointment request for a facility (request only, not a booking).
     */
    public function requestAppointment(array $input): array
    {
        $required = ['session_id', 'facility_id'];
        foreach ($required as $field) {
            if (empty($input[$field] ?? null)) {
                return $this->fail("$field is required");
            }
        }

        try {
            $this->db->beginTransaction();
            $this->db->execute(
                "INSERT INTO health_appointment_requests
                     (session_id, facility_id, patient_name, patient_age, patient_phone,
                      reason, preferred_date, preferred_time, status)
                   VALUES (?, ?, ?, ?, ?, ?, ?, ?, 'requested')",
                [
                    $input['session_id'],
                    $input['facility_id'],
                    $input['patient_name'] ?? null,
                    $input['patient_age'] ?? null,
                    $input['patient_phone'] ?? null,
                    $input['reason'] ?? null,
                    $input['preferred_date'] ?? null,
                    $input['preferred_time'] ?? null,
                ]
            );
            $requestId = (int) $this->db->pdo()->lastInsertId();

            $this->db->execute(
                "INSERT INTO health_appointment_events
                     (request_id, event_type, event_note, eligibility_ok)
                   VALUES (?, 'requested', 'Appointment request created by patient', NULL)",
                [$requestId]
            );

            $this->db->commit();
            return $this->ok('appointment_requested', ['request_id' => $requestId]);
        } catch (\Throwable $e) {
            try { $this->db->rollback(); } catch (\Throwable $e2) {}
            return $this->fail($e->getMessage());
        }
    }

    /* -----------------------------------------------------------------------
       Admin list + review
       ---------------------------------------------------------------------- */

    /**
     * List facilities for admin review, optionally filtered by status.
     */
    public function listItems(?string $status): array
    {
        try {
            $sql = "SELECT id, facility_name, category, facility_type, city,
                           status, phone, email, source_url, destination_url,
                           review_expires_at, is_emergency, updated_at
                    FROM health_facility_profiles";
            $params = [];
            if ($status !== null) {
                $sql .= " WHERE status = ?";
                $params[] = $status;
            }
            $sql .= " ORDER BY is_emergency DESC, facility_name ASC LIMIT 200";
            $stmt = $this->db->pdo()->prepare($sql);
            $stmt->execute($params);
            return $this->ok('items', $stmt->fetchAll());
        } catch (\Throwable $e) {
            return $this->ok('items', []);
        }
    }

    /**
     * Admin review: set a facility's status (verified/rejected/needs_review/etc.).
     */
    public function reviewItem(
        int $itemId,
        string $status,
        ?string $reviewExpiresAt,
        string $reviewerNotes,
        ?string $phone,
        ?string $email,
        ?string $destinationUrl,
        int $adminId
    ): array {
        try {
            $this->db->beginTransaction();

            $old = $this->db->fetch(
                "SELECT status, phone, email, destination_url FROM health_facility_profiles WHERE id = ?",
                [$itemId]
            );
            if (!$old) {
                return $this->fail('Facility not found');
            }

            $this->db->execute(
                "UPDATE health_facility_profiles
                     SET status = ?,
                         review_expires_at = ?,
                         reviewer_notes = ?,
                         phone = COALESCE(?, phone),
                         email = COALESCE(?, email),
                         destination_url = COALESCE(?, destination_url),
                         updated_at = CURRENT_TIMESTAMP
                   WHERE id = ?",
                [$status, $reviewExpiresAt, $reviewerNotes, $phone, $email, $destinationUrl, $itemId]
            );

            $this->db->execute(
                "INSERT INTO ai_directory_audit_logs
                     (item_id, action, old_status, new_status, admin_id, reviewer_notes)
                   VALUES (?, 'review', ?, ?, ?, ?)",
                [$itemId, $old['status'] ?? null, $status, $adminId, $reviewerNotes]
            );

            $this->db->commit();
            return $this->ok('reviewed', ['id' => $itemId, 'status' => $status]);
        } catch (\Throwable $e) {
            try { $this->db->rollback(); } catch (\Throwable $e2) {}
            return $this->fail($e->getMessage());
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
            $status   = $row['status'] ?? 'source_listed';
            $emergency = !empty($row['is_emergency']);

            $rowCopy = $row;

            // Non-emergency contacts are only public when verified and current.
            if ($status !== 'verified' || $emergency) {
                unset($rowCopy['phone'], $rowCopy['email']);
            } elseif (!empty($row['review_expires_at']) && $row['review_expires_at'] < $today) {
                unset($rowCopy['phone'], $rowCopy['email']);
            }

            // official_source portals: no non-emergency phone/email.
            if ($status === 'official_source' && !$emergency) {
                unset($rowCopy['phone'], $rowCopy['email']);
            }

            // Always expose a direct emergency phone link label
            if ($emergency && !empty($row['phone'])) {
                $rowCopy['phone_link'] = 'tel:' . $row['phone'];
            }

            // Convenience service flags for the UI
            $rowCopy['services'] = [];
            foreach (['operates_24x7', 'has_ambulance', 'has_icu', 'has_blood_bank',
                      'trauma_care', 'maternity_services', 'dialysis'] as $flag) {
                if (!empty($row[$flag])) {
                    $rowCopy['services'][] = $flag;
                }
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
