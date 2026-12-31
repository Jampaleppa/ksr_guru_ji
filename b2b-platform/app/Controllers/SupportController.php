<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Helpers\AuditLog;
use App\Helpers\Response;
use App\Helpers\Validator;
use App\Middleware\AuthMiddleware;
use App\Models\Notification;

/**
 * Notifications, Support Tickets & WhatsApp Template Preview Controller
 */
final class SupportController extends BaseController
{
    private const WHATSAPP_TEMPLATES = [
        'order_confirmed' => 'KSR B2B | PO #{po_number} confirmed | Amount: INR {amount} | Seller: {seller_name} | Status: {status}',
        'quote_received' => 'KSR B2B | New Quote #{quotation_number} for RFQ #{rfq_number} | Total: INR {amount} | Valid till: {valid_until}',
        'invoice_issued' => 'KSR B2B | GST Invoice #{invoice_number} | PO #{po_number} | Total: INR {amount} | Due: {due_date}',
        'dispatch_update' => 'KSR B2B | Shipment #{shipment_number} dispatched | PO #{po_number} | Tracking: {tracking_number}',
        'payment_reminder' => 'KSR B2B | Payment Reminder | Invoice #{invoice_number} | Balance: INR {amount} | Due: {due_date}',
    ];

    private Notification $notificationModel;

    public function __construct(?Notification $notificationModel = null)
    {
        $this->notificationModel = $notificationModel ?? new Notification();
    }

    public function listNotifications(): never
    {
        $authUser = AuthMiddleware::handle();
        $limit = max(1, min(100, (int) ($_GET['limit'] ?? 20)));
        $items = $this->notificationModel->listForUser((int) $authUser['id'], $limit);

        $unread = 0;
        foreach ($items as $item) {
            if (empty($item['is_read'])) {
                $unread++;
            }
        }

        Response::success([
            'items' => $items,
            'unread_count' => $unread,
        ]);
    }

    public function markNotificationRead(int $id): never
    {
        $authUser = AuthMiddleware::handle();
        $ok = $this->notificationModel->markRead($id, (int) $authUser['id']);
        if (!$ok) {
            Response::error('Notification not found.', 404, [], 'NOTIFICATION_NOT_FOUND');
        }

        Response::success([
            'notification' => $this->notificationModel->findById($id),
        ], 'Notification marked as read.');
    }

    public function listTickets(): never
    {
        $authUser = AuthMiddleware::handle();
        [$page, $perPage] = $this->getPagination();
        $status = isset($_GET['status']) ? trim((string) $_GET['status']) : null;

        $isAdmin = array_intersect((array) ($authUser['roles'] ?? []), ['admin', 'super_admin', 'verifier']) !== [];
        $businessId = ($isAdmin && isset($_GET['all']) && $_GET['all'] === '1')
            ? null
            : $this->resolveBusinessIdForUser($authUser, $this->getQueryInt('business_id'));

        $result = $this->notificationModel->listTickets($businessId, $status, $page, $perPage);
        Response::success($result);
    }

    public function createTicket(): never
    {
        $authUser = AuthMiddleware::handle();
        $input = $this->getJsonBody();
        $businessId = $this->resolveBusinessIdForUser(
            $authUser,
            isset($input['business_id']) ? (int) $input['business_id'] : null
        );

        $v = Validator::make($input, [
            'subject' => 'required|string|min:3|max:200',
            'description' => 'required|string|min:5|max:4000',
            'priority' => 'nullable|in:low,medium,high,urgent',
        ]);

        if ($v->fails()) {
            Response::error('Validation failed.', 422, $v->errors(), 'VALIDATION_ERROR');
        }

        $ticketId = $this->notificationModel->createTicket([
            'user_id' => (int) $authUser['id'],
            'business_id' => $businessId,
            'subject' => trim((string) $input['subject']),
            'description' => trim((string) $input['description']),
            'priority' => (string) ($input['priority'] ?? 'medium'),
            'status' => 'open',
        ]);

        AuditLog::record((int) $authUser['id'], $businessId, 'support_ticket.created', 'support_ticket', $ticketId, null, [
            'subject' => trim((string) $input['subject']),
            'priority' => (string) ($input['priority'] ?? 'medium'),
        ]);

        Response::success([
            'ticket' => [
                'id' => $ticketId,
                'subject' => trim((string) $input['subject']),
                'priority' => (string) ($input['priority'] ?? 'medium'),
                'status' => 'open',
            ],
        ], 'Support ticket created.', 201);
    }

    /**
     * Format single-line |-separated WhatsApp notification preview.
     * Never auto-approves payments, credit, or KYC verification.
     */
    public function previewWhatsApp(): never
    {
        AuthMiddleware::handle();
        $input = $this->getJsonBody();

        $templateKey = trim((string) ($input['template'] ?? 'order_confirmed'));
        if (!isset(self::WHATSAPP_TEMPLATES[$templateKey])) {
            Response::error('Unknown WhatsApp template.', 422, ['template' => array_keys(self::WHATSAPP_TEMPLATES)], 'VALIDATION_ERROR');
        }

        $params = is_array($input['params'] ?? null) ? $input['params'] : [];
        $rendered = self::WHATSAPP_TEMPLATES[$templateKey];
        foreach ($params as $key => $val) {
            $safeVal = preg_replace('/[\r\n|]+/', ' ', trim((string) $val));
            $rendered = str_replace('{' . $key . '}', $safeVal, $rendered);
        }
        $rendered = preg_replace('/\{[a-z0-9_]+\}/i', '-', $rendered);
        $rendered = preg_replace('/\s+/', ' ', trim((string) $rendered));

        Response::success([
            'template' => $templateKey,
            'channel' => 'whatsapp',
            'preview' => $rendered,
            'auto_approve' => false,
        ]);
    }
}
