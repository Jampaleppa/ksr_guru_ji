<?php

namespace App\Services;

use App\Models\Communication as CommunicationModel;

/**
 * Controlled communication worker (Stage 5).
 *
 * Implements the key workflow:
 *   Inbound event -> webhook verification -> policy/consent checks ->
 *   inbox/outbox -> controlled worker.
 *
 * It is deliberately stateless per call: every decision (webhook signature,
 * replay detection, policy/template check, 24h service window, consent,
 * opt-out) is recorded and gated. Nothing is sent unless every check passes.
 *
 * Production use is gated behind the ai_* feature flags and must be reviewed
 * before being enabled. Staging only: synthetic data.
 */
class CommunicationWorker {

    protected $db;
    protected $comm;
    protected $policy;
    protected $security;
    protected $shopping;

    public function __construct($dbConnection = null) {
        $this->db     = $dbConnection;
        $this->comm   = new CommunicationModel($dbConnection);
        $this->policy = new CommunicationPolicyService($dbConnection);
        $this->security = new CommunicationWebhookSecurityService($dbConnection);
        $this->shopping = new WhatsAppShoppingAgent($dbConnection);
    }

    // ------------------------------------------------------------------
    // Inbound processing
    // ------------------------------------------------------------------

    /** Process an inbound webhook event. Returns a structured result array. */
    public function processInbound(array $event): array {
        $result = [
            'accepted' => false,
            'webhook_id' => $event['webhook_id'] ?? null,
            'reason' => null,
            'communication_id' => null,
        ];

        $webhookId = $event['webhook_id'] ?? null;
        if (empty($webhookId)) {
            $result['reason'] = 'missing webhook id';
            return $result;
        }

        // 1. Webhook signature verification
        $payload = $event['raw_payload'] ?? '';
        $signature = $event['signature'] ?? '';
        $signatureValid = $this->security->verifySignature($payload, $signature);

        // 2. Replay detection
        $replay = $this->security->isReplay($webhookId);

        // 3. Audit the webhook regardless of outcome
        $this->security->logWebhook([
            'webhook_id' => $webhookId,
            'event_type' => $event['event_type'] ?? 'message',
            'source' => $event['source'] ?? 'whatsapp',
            'signature' => substr($signature, 0, 32),
            'signature_valid' => (int) $signatureValid,
            'replay_detected' => (int) $replay,
            'ip_address' => $event['ip_address'] ?? null,
            'user_agent' => $event['user_agent'] ?? null,
            'payload_hash' => hash('sha256', $payload),
            'status' => 'received',
        ]);

        if (!$signatureValid) {
            $result['reason'] = 'invalid webhook signature';
            return $result;
        }
        if ($replay) {
            $result['reason'] = 'replay detected';
            return $result;
        }

        // 4. Policy / consent / service-window checks
        $userId = (int) ($event['user_id'] ?? 0);
        $channel = $event['channel'] ?? 'whatsapp';
        $inWindow = $this->comm->inServiceWindow($userId);
        $optedOut = $this->comm->isOptedOut($userId);

        // Record the service window touch for this inbound message
        if ($userId > 0) {
            $this->comm->touchInbound($userId);
        }

        if (!$inWindow && $optedOut) {
            $result['reason'] = 'outside service window and opted out';
            return $result;
        }

        // 6. Route explicit WhatsApp shopping commands to WhatsAppShoppingAgent
        //    before the general AI chat agent. Customer-initiated responses only.
        $body = $event['body'] ?? '';
        if ($this->isShoppingCommand($body)) {
            $reply = $this->shopping->handle($body, (string) ($event['from'] ?? $webhookId));
            if ($reply !== null) {
                $result['accepted'] = true;
                $result['communication_id'] = $cid ?? null;
                $result['reason'] = 'accepted';
                $result['shopping_reply'] = $reply;
                return $result;
            }
        }

        // 5. Persist the inbound communication record
        $cid = $this->comm->create([
            'uid' => uniqid('in_', true),
            'channel' => $channel,
            'direction' => 'inbound',
            'user_id' => $userId,
            'conversation_id' => $event['conversation_id'] ?? null,
            'message_type' => $event['message_type'] ?? 'text',
            'body' => $event['body'] ?? null,
            'status' => 'received',
            'policy_result' => null,
            'webhook_verified' => 1,
            'service_window_ok' => (int) $inWindow,
            'consent_ok' => null,
            'error_code' => null,
            'provider' => $event['provider'] ?? 'whatsapp',
            'provider_message_id' => $webhookId,
        ]);

        $result['accepted'] = true;
        $result['communication_id'] = $cid;
        $result['reason'] = 'accepted';
        return $result;
    }

    // ------------------------------------------------------------------
    // Outbound processing
    // ------------------------------------------------------------------

    /** Process an outbound message request. Returns a structured result array. */
    public function processOutbound(array $request): array {
        $result = [
            'accepted' => false,
            'communication_id' => null,
            'reason' => null,
        ];

        $userId = (int) ($request['user_id'] ?? 0);
        $channel = $request['channel'] ?? 'whatsapp';
        $template = $request['template'] ?? null;
        $body = $request['body'] ?? null;

        // Opt-out check: never send to an opted-out user
        if ($userId > 0 && $this->comm->isOptedOut($userId)) {
            $result['reason'] = 'user opted out';
            return $result;
        }

        // Service window check for non-template outbound messages
        $inWindow = $this->comm->inServiceWindow($userId);
        if (!$inWindow && !$template) {
            $result['reason'] = 'outside 24h service window';
            return $result;
        }

        // Policy/template check: template messages need an approved template
        if ($template && !$this->policy->isTemplateAllowed($template)) {
            $result['reason'] = 'template not approved';
            return $result;
        }

        // Consent check for the channel
        $consentOk = $userId > 0 ? $this->channelConsentOk($userId, $channel) : false;
        if (!$consentOk) {
            $result['reason'] = 'consent not given';
            return $result;
        }

        // Persist the outbound communication record (queued, not sent yet)
        $cid = $this->comm->create([
            'uid' => uniqid('out_', true),
            'channel' => $channel,
            'direction' => 'outbound',
            'user_id' => $userId,
            'conversation_id' => $request['conversation_id'] ?? null,
            'message_type' => $template ? 'template' : 'text',
            'body' => $body,
            'status' => 'queued',
            'policy_result' => $template ? 'template_approved' : 'direct',
            'webhook_verified' => null,
            'service_window_ok' => (int) $inWindow,
            'consent_ok' => (int) $consentOk,
            'error_code' => null,
            'provider' => $request['provider'] ?? 'whatsapp',
            'provider_message_id' => null,
        ]);

        $result['accepted'] = true;
        $result['communication_id'] = $cid;
        $result['reason'] = 'queued';
        return $result;
    }

    /** Whether the user has consented to the given channel. */
    protected function channelConsentOk(int $userId, string $channel): bool {
        $col = 'consent_' . $channel;
        $allowed = ['consent_whatsapp', 'consent_sms', 'consent_email'];
        if (!in_array($col, $allowed, true)) {
            return false;
        }
        $stmt = $this->db->prepare('SELECT `' . $col . '` FROM `customer_service_window` WHERE `user_id` = :id LIMIT 1');
        $stmt->bindValue(':id', $userId, \PDO::PARAM_INT);
        $stmt->execute();
        $row = $stmt->fetch();
        return $row ? !empty($row[$col]) : false;
    }

    // ------------------------------------------------------------------
    // Delivery status update (worker marks a queued message sent/failed)
    // ------------------------------------------------------------------

    public function markDelivered(int $communicationId, string $providerMessageId): bool {
        return $this->comm->updateStatus($communicationId, 'delivered', [
            'provider_message_id' => $providerMessageId,
        ]);
    }

    public function markFailed(int $communicationId, string $errorCode): bool {
        return $this->comm->updateStatus($communicationId, 'failed', [
            'error_code' => $errorCode,
        ]);
    }

    // ------------------------------------------------------------------
    // Shopping command recognition (Stage 6)
    // ------------------------------------------------------------------

    /** Whether an inbound body is an explicit WhatsApp shopping command. */
    protected function isShoppingCommand(string $body): bool {
        $first = strtok(strtolower(trim($body)), " \t");
        if ($first === false) {
            return false;
        }
        return in_array($first, [
            'shop', 'help', 'search', 'add', 'cart', 'remove', 'clear', 'area', 'checkout', 'confirm',
            'दुकान', 'मदद', 'खोज', 'जोड़', 'टोकरी', 'हटाएं', 'साफ', 'क्षेत्र', 'चेकआउट', 'पुष्टि',
        ], true);
    }
}
