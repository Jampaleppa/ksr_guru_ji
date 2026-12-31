<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Helpers\AuditLog;
use App\Helpers\Auth;
use App\Helpers\Response;
use App\Helpers\Validator;
use App\Middleware\AuthMiddleware;
use App\Models\Campaign;
use App\Services\VerificationService;
use InvalidArgumentException;

/**
 * B2B Sponsored Promotions & Advertising Controller
 * Enforces verified seller rule and clear "Sponsored" labelling.
 */
final class PromotionController extends BaseController
{
    private Campaign $campaignModel;
    private VerificationService $verificationService;

    public function __construct(?Campaign $campaignModel = null, ?VerificationService $verificationService = null)
    {
        $this->campaignModel = $campaignModel ?? new Campaign();
        $this->verificationService = $verificationService ?? new VerificationService();
    }

    public function listPromotions(): never
    {
        $mine = isset($_GET['mine']) && $_GET['mine'] === '1';
        $status = isset($_GET['status']) ? trim((string) $_GET['status']) : null;

        if ($mine) {
            $authUser = AuthMiddleware::handle();
            $businessId = $this->resolveBusinessIdForUser($authUser, $this->getQueryInt('business_id'));
            [$page, $perPage] = $this->getPagination();
            $result = $this->campaignModel->listForSeller($businessId, $status, $page, $perPage);
            foreach ($result['items'] as &$item) {
                $item['is_sponsored'] = true;
                $item['sponsor_label'] = 'Sponsored';
            }
            unset($item);
            Response::success($result);
        }

        $categoryId = $this->getQueryInt('category_id');
        $limit = max(1, min(50, (int) ($_GET['limit'] ?? 10)));
        $items = $this->campaignModel->listActiveSponsored($categoryId, $limit);
        foreach ($items as &$item) {
            $item['is_sponsored'] = true;
            $item['sponsor_label'] = 'Sponsored';
        }
        unset($item);

        Response::success(['items' => $items]);
    }

    public function createPromotion(): never
    {
        $authUser = AuthMiddleware::handle();
        $input = $this->getJsonBody();
        $requestedBid = isset($input['business_id']) ? (int) $input['business_id'] : null;
        $businessId = $this->resolveBusinessIdForUser($authUser, $requestedBid);

        // Enforce verified seller rule
        $this->verificationService->requireVerifiedBusiness($businessId);

        $v = Validator::make($input, [
            'campaign_name' => 'required|string|min:3|max:180',
            'product_id' => 'nullable|integer|min:1',
            'category_id' => 'nullable|integer|min:1',
            'budget' => 'required|numeric|min:100',
            'placement' => 'nullable|in:catalogue_top,category_banner,search_boost',
            'start_date' => 'nullable|string|max:20',
            'end_date' => 'nullable|string|max:20',
        ]);

        if ($v->fails()) {
            Response::error('Validation failed.', 422, $v->errors(), 'VALIDATION_ERROR');
        }

        $startDate = !empty($input['start_date']) ? trim((string) $input['start_date']) : date('Y-m-d');
        $endDate = !empty($input['end_date']) ? trim((string) $input['end_date']) : date('Y-m-d', strtotime('+30 days'));

        $campaignId = $this->campaignModel->createCampaign([
            'seller_business_id' => $businessId,
            'product_id' => !empty($input['product_id']) ? (int) $input['product_id'] : null,
            'category_id' => !empty($input['category_id']) ? (int) $input['category_id'] : null,
            'campaign_name' => trim((string) $input['campaign_name']),
            'placement' => (string) ($input['placement'] ?? 'catalogue_top'),
            'budget' => (float) $input['budget'],
            'start_date' => $startDate,
            'end_date' => $endDate,
            'status' => 'active',
        ]);

        $campaign = $this->campaignModel->findById($campaignId);
        if ($campaign !== null) {
            $campaign['is_sponsored'] = true;
            $campaign['sponsor_label'] = 'Sponsored';
        }

        AuditLog::record(
            (int) $authUser['id'],
            $businessId,
            'promotion.created',
            'sponsored_campaign',
            $campaignId,
            null,
            ['campaign_name' => trim((string) $input['campaign_name']), 'budget' => (float) $input['budget']]
        );

        Response::success([
            'campaign' => $campaign,
            'is_sponsored' => true,
            'sponsor_label' => 'Sponsored',
        ], 'Sponsored campaign created.', 201);
    }

    public function recordEvent(int $id): never
    {
        $input = $this->getJsonBody();
        $eventType = trim((string) ($input['event_type'] ?? 'click'));
        $spendDelta = isset($input['spend_delta']) ? (float) $input['spend_delta'] : ($eventType === 'click' ? 2.5 : 0.0);

        $campaign = $this->campaignModel->findById($id);
        if ($campaign === null) {
            Response::error('Campaign not found.', 404, [], 'CAMPAIGN_NOT_FOUND');
        }

        try {
            $ok = $this->campaignModel->recordMetric($id, $eventType, $spendDelta);
            $authUser = Auth::user();
            AuditLog::record(
                $authUser ? (int) $authUser['id'] : null,
                (int) $campaign['seller_business_id'],
                'promotion.event_' . $eventType,
                'sponsored_campaign',
                $id,
                null,
                ['event_type' => $eventType, 'spend_delta' => $spendDelta]
            );

            $updated = $this->campaignModel->findById($id);
            if ($updated !== null) {
                $updated['is_sponsored'] = true;
                $updated['sponsor_label'] = 'Sponsored';
            }

            Response::success([
                'recorded' => $ok,
                'campaign' => $updated,
            ]);
        } catch (InvalidArgumentException $e) {
            Response::error($e->getMessage(), 422, [], 'INVALID_EVENT_TYPE');
        }
    }
}
