<?php

namespace App\Services;

/**
 * WhatsApp policy / template registry (Stage 5).
 *
 * Keeps an approved template registry used by the controlled worker before
 * outbound messages are sent. Does not send anything itself: it only answers
 * "is this template allowed?" so the worker can gate message processing.
 *
 * Production use is gated behind the ai_* feature flags and must be reviewed
 * before being enabled. Staging only: synthetic data.
 */
class CommunicationPolicyService {

    protected $db;

    public function __construct($dbConnection = null) {
        $this->db = $dbConnection;
    }

    /** Look up an active, approved template by name. Returns null if not allowed. */
    public function getTemplate(string $templateName): ?array {
        if ($this->db === null) {
            return null;
        }
        $stmt = $this->db->prepare('
            SELECT * FROM `whatsapp_policy_templates`
            WHERE `template_name` = :name AND `is_active` = 1 AND `is_approved` = 1
            LIMIT 1
        ');
        $stmt->execute([':name' => $templateName]);
        $row = $stmt->fetch();
        return $row ? $row : null;
    }

    /** List active approved templates, optionally filtered by category. */
    public function listTemplates(?string $category = null): array {
        if ($this->db === null) {
            return [];
        }
        if ($category) {
            $stmt = $this->db->prepare('
                SELECT * FROM `whatsapp_policy_templates`
                WHERE `is_active` = 1 AND `is_approved` = 1 AND `category` = :category
                ORDER BY `template_name`
            ');
            $stmt->execute([':category' => $category]);
        } else {
            $stmt = $this->db->prepare('
                SELECT * FROM `whatsapp_policy_templates`
                WHERE `is_active` = 1 AND `is_approved` = 1
                ORDER BY `template_name`
            ');
            $stmt->execute();
        }
        return $stmt->fetchAll() ?: [];
    }

    /** Whether a template name is allowed for outbound use right now. */
    public function isTemplateAllowed(string $templateName): bool {
        return $this->getTemplate($templateName) !== null;
    }
}
