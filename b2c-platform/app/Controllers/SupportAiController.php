<?php
declare(strict_types=1);

namespace B2C\Controllers;

use B2C\Helpers\Auth;
use B2C\Helpers\Response;
use B2C\Helpers\Validator;
use B2C\Models\AiSupportLog;
use B2C\Models\Order;
use B2C\Models\Product;

/**
 * B2C AI Support Assistant & WhatsApp Preview Controller
 * Supports: Customer Support AI, Order AI, Return AI, Product Search AI, Emergency Services Agent.
 * Safety Guardrail: Strictly advisory — NEVER auto-approves refunds, payment status, or seller actions.
 */
final class SupportAiController extends BaseController
{
    private const WHATSAPP_TEMPLATES = [
        'order_placed' => 'KSR GURU JI | Order #{order_number} placed | Total: INR {amount} | Status: {status}',
        'order_dispatched' => 'KSR GURU JI | Order #{order_number} out for delivery | Rider: {rider_name} | Phone: {rider_phone}',
        'order_delivered' => 'KSR GURU JI | Order #{order_number} delivered | Thank you for shopping local!',
        'return_requested' => 'KSR GURU JI | Return request for Order #{order_number} received | Status: Pending Admin Review',
    ];

    private AiSupportLog $aiLogModel;
    private Order $orderModel;
    private Product $productModel;

    public function __construct(
        ?AiSupportLog $aiLogModel = null,
        ?Order $orderModel = null,
        ?Product $productModel = null
    ) {
        $this->aiLogModel = $aiLogModel ?? new AiSupportLog();
        $this->orderModel = $orderModel ?? new Order();
        $this->productModel = $productModel ?? new Product();
    }

    public function assist(): never
    {
        $input = $this->getJsonBody();
        $v = Validator::make($input, [
            'agent_type' => 'nullable|string|max:40',
            'query' => 'required|string|min:2|max:500',
            'lang' => 'nullable|in:en,kn',
            'order_id' => 'nullable|integer|min:1',
        ]);

        if ($v->fails()) {
            Response::error('Validation failed.', 422, $v->errors(), 'VALIDATION_ERROR');
        }

        $rawAgent = strtolower(trim((string) ($input['agent_type'] ?? 'support')));
        $agentMap = [
            'support' => 'customer_support',
            'customer_support' => 'customer_support',
            'order' => 'order_ai',
            'order_ai' => 'order_ai',
            'return' => 'return_ai',
            'return_ai' => 'return_ai',
            'search' => 'product_search_ai',
            'product_search_ai' => 'product_search_ai',
            'emergency' => 'emergency_services',
            'emergency_services' => 'emergency_services',
        ];
        $agentType = $agentMap[$rawAgent] ?? 'customer_support';
        $query = trim((string) $input['query']);
        $lang = (string) ($input['lang'] ?? 'en');
        $orderId = !empty($input['order_id']) ? (int) $input['order_id'] : null;
        $customerId = Auth::id();

        $responsePayload = $this->buildAdvisoryResponse($agentType, $query, $lang, $customerId, $orderId);

        $this->aiLogModel->logInteraction(
            $customerId,
            $agentType,
            $query,
            $responsePayload['reply'],
            ['lang' => $lang, 'order_id' => $orderId],
            false
        );

        Response::success($responsePayload);
    }

    /**
     * Pure advisory response builder (also unit-testable without DB).
     */
    public function buildAdvisoryResponse(
        string $agentType,
        string $query,
        string $lang = 'en',
        ?int $customerId = null,
        ?int $orderId = null
    ): array {
        $isKn = $lang === 'kn';
        $suggestions = [];
        $links = [];
        $emergencyContacts = null;

        if ($agentType === 'emergency_services') {
            $reply = $isKn
                ? 'ತುರ್ತು ಸೇವೆಗಳ ಸಹಾಯ (ಗಜೇಂದ್ರಗಡ): ಪೊಲೀಸ್ 112, ಆಂಬ್ಯುಲೆನ್ಸ್ 108, ಅಗ್ನಿಶಾಮಕ 101. ತಕ್ಷಣ ತುರ್ತು ಕರೆ ಮಾಡಿ.'
                : 'Emergency Services (Gajendragad / India): Police 112, Ambulance 108, Fire 101, Women Helpline 1091. Please call immediately for urgent help.';
            $emergencyContacts = [
                ['service' => 'Police / Emergency', 'number' => '112'],
                ['service' => 'Ambulance', 'number' => '108'],
                ['service' => 'Fire', 'number' => '101'],
            ];
            $suggestions = ['Call 112', 'Call 108'];
        } elseif ($agentType === 'return_ai') {
            $reply = $isKn
                ? 'ರಿಟರ್ನ್ ಮತ್ತು ಮರುಪಾವತಿ: ನಿಮ್ಮ ಖಾತೆ ಪುಟದಿಂದ ರಿಟರ್ನ್ ವಿನಂತಿಯನ್ನು ಸಲ್ಲಿಸಿ. ಎಲ್ಲಾ ಮರುಪಾವತಿಗಳನ್ನು ನಮ್ಮ ತಂಡವು ಪರಿಶೀಲಿಸಿ ಅನುಮೋದಿಸುತ್ತದೆ (ಸ್ವಯಂ-ಅನುಮೋದನೆ ಇಲ್ಲ).'
                : 'Returns & Refunds: Submit a return request from your Account > Orders page. All refunds require human admin review and are never auto-approved.';
            $links[] = ['label' => 'My Orders & Returns', 'url' => 'account.html'];
            $suggestions = ['Open Account > Orders', 'Raise Support Ticket'];
        } elseif ($agentType === 'order_ai') {
            $orderStatusText = '';
            if ($customerId !== null && $orderId !== null) {
                $order = $this->orderModel->findWithDetails($orderId, $customerId);
                if ($order !== null) {
                    $orderStatusText = " Order #{$order['order_number']} is currently '{$order['status']}' (Payment: {$order['payment_status']}).";
                }
            }
            $reply = ($isKn
                ? 'ಆರ್ಡರ್ ಟ್ರ್ಯಾಕಿಂಗ್: ನಿಮ್ಮ ಲೈವ್ ಆರ್ಡರ್ ಸ್ಥಿತಿಯನ್ನು ಖಾತೆ ಪುಟದಲ್ಲಿ ಪರಿಶೀಲಿಸಬಹುದು.'
                : 'Order Tracking: You can check live order and rider updates in your Account > Orders timeline.') . $orderStatusText;
            $links[] = ['label' => 'Track Orders', 'url' => 'account.html'];
            $suggestions = ['View Order Timeline', 'Contact Support'];
        } elseif ($agentType === 'product_search_ai') {
            $matches = $this->productModel->searchCatalogue(['q' => $query], 1, 5);
            $count = count($matches['items'] ?? []);
            $reply = $isKn
                ? "ನಿಮ್ಮ ಹುಡುಕಾಟ '{$query}' ಗಾಗಿ {$count} ಉತ್ಪನ್ನಗಳು ಲಭ್ಯವಿವೆ."
                : "Found {$count} verified product(s) matching '{$query}' in Gajendragad shops.";
            foreach ($matches['items'] ?? [] as $item) {
                $links[] = [
                    'label' => $item['name'] . ' (INR ' . $item['sale_price'] . ')',
                    'url' => 'product.html?id=' . $item['id'],
                ];
            }
            $suggestions = ['Browse Categories', 'Compare Wholesale B2B'];
        } else {
            $reply = $isKn
                ? 'ನಮಸ್ಕಾರ! ಆರ್ಡರ್ ಟ್ರ್ಯಾಕಿಂಗ್, ರಿಟರ್ನ್ಸ್, ಉತ್ಪನ್ನ ಹುಡುಕಾಟ ಅಥವಾ ಸಪೋರ್ಟ್ ಟಿಕೆಟ್‌ಗಳ ಬಗ್ಗೆ ನಾನು ಸಹಾಯ ಮಾಡಬಲ್ಲೆ.'
                : 'Hello! I can assist you with order tracking, return requests, product search, and support tickets. Note: payments and refunds are always verified by our team.';
            $links[] = ['label' => 'Account & Support', 'url' => 'account.html'];
            $suggestions = ['Track my order', 'Request a return', 'Emergency numbers'];
        }

        return [
            'agent_type' => $agentType,
            'reply' => $reply,
            'suggestions' => $suggestions,
            'links' => $links,
            'emergency_contacts' => $emergencyContacts,
            'auto_approved' => false,
            'requires_human_review' => true,
        ];
    }

    public function previewWhatsApp(): never
    {
        $input = $this->getJsonBody();
        $templateKey = trim((string) ($input['template'] ?? 'order_placed'));
        if (!isset(self::WHATSAPP_TEMPLATES[$templateKey])) {
            Response::error('Unknown WhatsApp template.', 422, ['template' => array_keys(self::WHATSAPP_TEMPLATES)], 'VALIDATION_ERROR');
        }

        $params = is_array($input['params'] ?? null) ? $input['params'] : [];
        $rendered = self::WHATSAPP_TEMPLATES[$templateKey];
        foreach ($params as $k => $v) {
            $safeVal = preg_replace('/[\r\n|]+/', ' ', trim((string) $v));
            $rendered = str_replace('{' . $k . '}', $safeVal, $rendered);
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
