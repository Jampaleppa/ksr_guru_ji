<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Helpers\AuditLog;
use App\Helpers\Database;
use App\Helpers\Response;
use App\Helpers\Validator;
use App\Middleware\AuthMiddleware;
use App\Models\BusinessProfile;
use App\Models\User;
use App\Services\VerificationService;
use Throwable;

/**
 * Business Onboarding, Profile & Private KYC Document Controller
 */
final class BusinessController extends BaseController
{
    private BusinessProfile $businessModel;
    private User $userModel;
    private VerificationService $verificationService;

    public function __construct(
        ?BusinessProfile $businessModel = null,
        ?User $userModel = null,
        ?VerificationService $verificationService = null
    ) {
        $this->businessModel = $businessModel ?? new BusinessProfile();
        $this->userModel = $userModel ?? new User();
        $this->verificationService = $verificationService ?? new VerificationService($this->businessModel);
    }

    public function register(): never
    {
        $authUser = AuthMiddleware::handle();
        $userId = (int) $authUser['id'];
        $input = $this->getJsonBody();

        $v = Validator::make($input, [
            'legal_name' => 'required|string|min:2|max:180',
            'trade_name' => 'required|string|min:2|max:180',
            'business_type' => 'required|in:proprietorship,partnership,llp,private_limited,public_limited,cooperative,huf,other',
            'gstin' => 'nullable|gstin',
            'pan' => 'nullable|pan',
            'roles' => 'nullable|array',
            'address' => 'required|array',
        ]);

        if ($v->fails()) {
            Response::error('Validation failed.', 422, $v->errors(), 'VALIDATION_ERROR');
        }

        $addr = (array) ($input['address'] ?? []);
        $addrValidator = Validator::make([
            'line1' => $addr['line1'] ?? $addr['address_line1'] ?? '',
            'city' => $addr['city'] ?? '',
            'state' => $addr['state'] ?? 'Karnataka',
            'pincode' => $addr['pincode'] ?? '',
        ], [
            'line1' => 'required|string|min:3|max:255',
            'city' => 'required|string|min:2|max:100',
            'state' => 'required|string|min:2|max:100',
            'pincode' => 'required|string|min:6|max:10',
        ]);

        if ($addrValidator->fails()) {
            Response::error('Address validation failed.', 422, $addrValidator->errors(), 'VALIDATION_ERROR');
        }

        $gstin = !empty($input['gstin']) ? strtoupper(trim((string) $input['gstin'])) : null;
        if ($gstin !== null && $this->businessModel->findByGstin($gstin) !== null) {
            Response::error('A business with this GSTIN is already registered.', 409, ['gstin' => ['GSTIN already exists.']], 'DUPLICATE_GSTIN');
        }

        $businessId = Database::getInstance()->transaction(function () use ($input, $addr, $userId, $gstin): int {
            $bid = $this->businessModel->create([
                'owner_user_id' => $userId,
                'legal_name' => trim((string) $input['legal_name']),
                'trade_name' => trim((string) $input['trade_name']),
                'business_type' => (string) $input['business_type'],
                'gstin' => $gstin,
                'pan' => !empty($input['pan']) ? strtoupper(trim((string) $input['pan'])) : null,
                'primary_phone' => isset($input['phone']) ? trim((string) $input['phone']) : null,
                'primary_email' => isset($input['email']) ? strtolower(trim((string) $input['email'])) : null,
                'verification_status' => 'pending',
                'status' => 'pending',
            ]);

            $this->businessModel->linkUser($bid, $userId, 'owner');
            $this->businessModel->addAddress($bid, [
                'address_type' => 'registered',
                'label' => 'Registered Office',
                'address_line1' => trim((string) ($addr['line1'] ?? $addr['address_line1'] ?? '')),
                'address_line2' => isset($addr['line2']) ? trim((string) $addr['line2']) : null,
                'city' => trim((string) ($addr['city'] ?? '')),
                'district' => isset($addr['district']) ? trim((string) $addr['district']) : null,
                'state' => trim((string) ($addr['state'] ?? 'Karnataka')),
                'pincode' => trim((string) ($addr['pincode'] ?? '')),
                'is_default' => 1,
            ]);

            $allowedRoles = ['business_buyer', 'seller', 'supplier', 'distributor', 'manufacturer'];
            foreach ((array) ($input['roles'] ?? []) as $role) {
                $r = trim((string) $role);
                if (in_array($r, $allowedRoles, true)) {
                    $this->userModel->assignRole($userId, $r);
                }
            }

            return $bid;
        });

        $business = $this->businessModel->findById($businessId);
        AuditLog::record($userId, $businessId, 'business.registered', 'business_profile', $businessId, null, $business);

        Response::success(['business' => $business], 'Business registered and pending KYC verification.', 201);
    }

    public function getProfile(): never
    {
        $authUser = AuthMiddleware::handle();
        $userId = (int) $authUser['id'];
        $businesses = $this->businessModel->getBusinessesForUser($userId);

        if ($businesses === []) {
            Response::success([
                'business' => null,
                'businesses' => [],
                'verifications' => null,
                'documents' => [],
            ], 'No business profile registered yet.');
        }

        $requestedId = $this->getQueryInt('business_id');
        $primary = $businesses[0];
        if ($requestedId !== null) {
            foreach ($businesses as $b) {
                if ((int) $b['id'] === $requestedId) {
                    $primary = $b;
                    break;
                }
            }
        }

        $bid = (int) $primary['id'];
        $documents = $this->businessModel->getDocuments($bid);
        $verStatus = $this->businessModel->getVerificationStatus($bid);
        $tracker = $this->verificationService->buildVerificationTracker(
            $primary,
            $documents,
            $verStatus['history'] ?? []
        );

        Response::success([
            'business' => $primary,
            'businesses' => $businesses,
            'verifications' => $tracker,
            'documents' => $documents,
        ]);
    }

    public function updateProfile(int $id): never
    {
        $authUser = AuthMiddleware::handle();
        $businessId = $this->resolveBusinessIdForUser($authUser, $id);
        $existing = $this->businessModel->findById($businessId);

        if ($existing === null) {
            Response::error('Business profile not found.', 404, [], 'BUSINESS_NOT_FOUND');
        }

        $input = $this->getJsonBody();
        $v = Validator::make($input, [
            'trade_name' => 'nullable|string|min:2|max:180',
            'legal_name' => 'nullable|string|min:2|max:180',
            'gstin' => 'nullable|gstin',
            'pan' => 'nullable|pan',
            'primary_phone' => 'nullable|phone',
            'primary_email' => 'nullable|email|max:150',
        ]);

        if ($v->fails()) {
            Response::error('Validation failed.', 422, $v->errors(), 'VALIDATION_ERROR');
        }

        $updates = [];
        foreach (['trade_name', 'legal_name', 'primary_phone', 'primary_email'] as $field) {
            if (isset($input[$field]) && $input[$field] !== '') {
                $updates[$field] = trim((string) $input[$field]);
            }
        }
        if (!empty($input['gstin'])) {
            $updates['gstin'] = strtoupper(trim((string) $input['gstin']));
        }
        if (!empty($input['pan'])) {
            $updates['pan'] = strtoupper(trim((string) $input['pan']));
        }

        if ($updates !== []) {
            $this->businessModel->update($businessId, $updates);
            AuditLog::record((int) $authUser['id'], $businessId, 'business.updated', 'business_profile', $businessId, $existing, $updates);
        }

        Response::success(['business' => $this->businessModel->findById($businessId)], 'Business profile updated.');
    }

    /**
     * Upload private KYC document -> stored in storage/documents/{id}/ (NEVER in public/).
     */
    public function uploadDocuments(int $id): never
    {
        $authUser = AuthMiddleware::handle();
        $businessId = $this->resolveBusinessIdForUser($authUser, $id);

        $docType = trim((string) ($_POST['document_type'] ?? ''));
        $docNumber = isset($_POST['document_number']) ? trim((string) $_POST['document_number']) : null;

        $v = Validator::make(['document_type' => $docType], [
            'document_type' => 'required|in:gst_certificate,pan_card,shop_act_license,fssai_license,udyam_certificate,bank_cancelled_cheque,owner_id_proof,other',
        ]);

        if ($v->fails()) {
            Response::error('Validation failed.', 422, $v->errors(), 'VALIDATION_ERROR');
        }

        if (empty($_FILES['file']) || !is_array($_FILES['file'])) {
            Response::error('Document file is required.', 422, ['file' => ['No file uploaded.']], 'FILE_REQUIRED');
        }

        try {
            $doc = $this->verificationService->storePrivateDocument(
                $businessId,
                $_FILES['file'],
                $docType,
                $docNumber,
                (int) $authUser['id']
            );

            $business = $this->businessModel->findById($businessId);
            if ($business !== null && ($business['verification_status'] ?? '') === 'pending') {
                $this->businessModel->update($businessId, ['verification_status' => 'under_review']);
            }

            AuditLog::record((int) $authUser['id'], $businessId, 'business.document_uploaded', 'business_document', (int) $doc['id'], null, $doc);

            Response::success(['document' => $doc], 'Document uploaded securely to private storage.', 201);
        } catch (Throwable $e) {
            Response::error($e->getMessage(), 400, [], 'UPLOAD_FAILED');
        }
    }

    public function getVerificationStatus(int $id): never
    {
        $authUser = AuthMiddleware::handle();
        $businessId = $this->resolveBusinessIdForUser($authUser, $id);

        $business = $this->businessModel->findById($businessId);
        if ($business === null) {
            Response::error('Business profile not found.', 404, [], 'BUSINESS_NOT_FOUND');
        }

        $documents = $this->businessModel->getDocuments($businessId);
        $statusData = $this->businessModel->getVerificationStatus($businessId);
        $tracker = $this->verificationService->buildVerificationTracker(
            $business,
            $documents,
            $statusData['history'] ?? []
        );

        Response::success($tracker);
    }
}
