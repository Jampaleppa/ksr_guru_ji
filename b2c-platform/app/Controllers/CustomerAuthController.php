<?php
declare(strict_types=1);

namespace B2C\Controllers;

use B2C\Helpers\AuditLog;
use B2C\Helpers\Auth;
use B2C\Helpers\Database;
use B2C\Helpers\Response;
use B2C\Helpers\Validator;
use B2C\Middleware\AuthMiddleware;
use B2C\Middleware\CsrfMiddleware;
use B2C\Models\Customer;
use B2C\Models\Order;

/**
 * B2C Customer Authentication, Profile & Address Controller
 */
final class CustomerAuthController extends BaseController
{
    private Customer $customerModel;
    private Order $orderModel;

    public function __construct(?Customer $customerModel = null, ?Order $orderModel = null)
    {
        $this->customerModel = $customerModel ?? new Customer();
        $this->orderModel = $orderModel ?? new Order();
    }

    public function register(): never
    {
        $input = $this->getJsonBody();
        $data = [
            'full_name' => (string) ($input['name'] ?? $input['full_name'] ?? ''),
            'email' => strtolower(trim((string) ($input['email'] ?? ''))),
            'phone' => trim((string) ($input['phone'] ?? '')),
            'password' => (string) ($input['password'] ?? ''),
        ];

        $v = Validator::make($data, [
            'full_name' => 'required|string|min:2|max:120',
            'email' => 'required|email|max:150',
            'phone' => 'required|phone',
            'password' => 'required|string|min:6|max:100',
        ]);

        if ($v->fails()) {
            Response::error('Validation failed.', 422, $v->errors(), 'VALIDATION_ERROR');
        }

        $clean = $v->validated();
        if ($this->customerModel->findByIdentifier($clean['email']) !== null) {
            Response::error('Email already registered.', 409, ['email' => ['Email already exists.']], 'DUPLICATE_EMAIL');
        }
        if ($this->customerModel->findByIdentifier($clean['phone']) !== null) {
            Response::error('Phone already registered.', 409, ['phone' => ['Phone already exists.']], 'DUPLICATE_PHONE');
        }

        $customerId = Database::getInstance()->transaction(function () use ($clean): int {
            $cid = $this->customerModel->create([
                'full_name' => $clean['full_name'],
                'email' => $clean['email'],
                'phone' => $clean['phone'],
                'password_hash' => Auth::hashPassword($clean['password']),
                'status' => 'active',
            ]);
            $this->customerModel->upsertPreferences($cid, ['preferred_language' => 'en', 'preferred_city' => 'Gajendragad', 'preferred_pincode' => '582114']);
            return $cid;
        });

        $customer = $this->customerModel->findById($customerId) ?? [];
        $token = Auth::loginCustomer($customer);
        $otp = Auth::generateOtp(6);
        $challengeToken = Auth::storeOtpChallenge($clean['phone'], $otp, 'register');

        AuditLog::record($customerId, 'customer.register', 'customer', $customerId, null, ['email' => $clean['email']]);

        $appConfig = require B2C_ROOT . '/config/app.php';
        $resp = [
            'customer' => $this->sanitizeCustomer($customer),
            'token' => $token,
            'csrf_token' => CsrfMiddleware::generateToken(),
            'otp_required' => true,
            'otp_challenge_token' => $challengeToken,
        ];
        if (!empty($appConfig['debug'])) {
            $resp['dev_otp'] = $otp;
        }

        Response::success($resp, 'Customer registered successfully.', 201);
    }

    public function login(): never
    {
        $input = $this->getJsonBody();
        $identifier = trim((string) ($input['identifier'] ?? $input['email'] ?? $input['phone'] ?? ''));
        $password = (string) ($input['password'] ?? '');

        $v = Validator::make(['identifier' => $identifier, 'password' => $password], [
            'identifier' => 'required|string|min:3',
            'password' => 'required|string|min:1',
        ]);
        if ($v->fails()) {
            Response::error('Validation failed.', 422, $v->errors(), 'VALIDATION_ERROR');
        }

        $customer = $this->customerModel->findByIdentifier($identifier);
        if ($customer === null || !Auth::verifyPassword($password, (string) ($customer['password_hash'] ?? ''))) {
            AuditLog::record(null, 'customer.login_failed', 'customer', null, null, ['identifier' => $identifier]);
            Response::error('Invalid credentials.', 401, [], 'INVALID_CREDENTIALS');
        }

        $customerId = (int) $customer['id'];
        $token = Auth::loginCustomer($customer);
        $this->customerModel->update($customerId, ['last_login_at' => date('Y-m-d H:i:s')]);
        AuditLog::record($customerId, 'customer.login', 'customer', $customerId);

        Response::success([
            'customer' => $this->sanitizeCustomer($customer),
            'token' => $token,
            'csrf_token' => CsrfMiddleware::generateToken(),
        ], 'Login successful.');
    }

    public function logout(): never
    {
        $user = Auth::customer();
        if ($user !== null) {
            AuditLog::record((int) $user['id'], 'customer.logout', 'customer', (int) $user['id']);
        }
        Auth::logout();
        Response::success(['logged_out' => true], 'Logged out successfully.');
    }

    public function verifyOtp(): never
    {
        $input = $this->getJsonBody();
        $v = Validator::make($input, [
            'identifier' => 'required|string|min:3',
            'otp' => 'required|string|min:4|max:8',
            'purpose' => 'nullable|in:register,login',
            'challenge_token' => 'nullable|string',
        ]);
        if ($v->fails()) {
            Response::error('Validation failed.', 422, $v->errors(), 'VALIDATION_ERROR');
        }

        $clean = $v->validated();
        $purpose = (string) ($clean['purpose'] ?? 'register');
        $ok = Auth::verifyOtp((string) $clean['identifier'], (string) $clean['otp'], $purpose, $clean['challenge_token'] ?? null);
        if (!$ok) {
            Response::error('Invalid or expired OTP.', 400, [], 'INVALID_OTP');
        }

        $customer = $this->customerModel->findByIdentifier((string) $clean['identifier']);
        if ($customer === null) {
            $authUser = AuthMiddleware::handle();
            $customer = $this->customerModel->findById((int) $authUser['id']);
        }
        if ($customer === null) {
            Response::error('Customer not found.', 404, [], 'CUSTOMER_NOT_FOUND');
        }

        $customerId = (int) $customer['id'];
        $verifyField = str_contains((string) $clean['identifier'], '@') ? 'email_verified_at' : 'phone_verified_at';
        $this->customerModel->update($customerId, [$verifyField => date('Y-m-d H:i:s'), 'status' => 'active']);
        $token = Auth::loginCustomer($customer);

        Response::success([
            'verified' => true,
            'token' => $token,
            'customer' => $this->sanitizeCustomer($customer),
        ], 'OTP verified.');
    }

    public function me(): never
    {
        $authUser = AuthMiddleware::handle();
        $customerId = (int) $authUser['id'];
        $customer = $this->customerModel->findById($customerId);
        if ($customer === null) {
            Response::error('Customer not found.', 404, [], 'CUSTOMER_NOT_FOUND');
        }

        $orders = $this->orderModel->listForCustomer($customerId, 1, 10);

        Response::success([
            'customer' => $this->sanitizeCustomer($customer),
            'addresses' => $this->customerModel->getAddresses($customerId),
            'preferences' => $this->customerModel->getPreferences($customerId),
            'loyalty_account' => $this->customerModel->getLoyaltyAccount($customerId),
            'recent_orders' => $orders['items'] ?? [],
        ]);
    }

    public function addAddress(): never
    {
        $authUser = AuthMiddleware::handle();
        $customerId = (int) $authUser['id'];
        $input = $this->getJsonBody();

        $v = Validator::make($input, [
            'label' => 'nullable|string|max:40',
            'recipient_name' => 'required|string|min:2|max:120',
            'phone' => 'required|phone',
            'address_line1' => 'required|string|min:3|max:255',
            'city' => 'required|string|min:2|max:100',
            'state' => 'nullable|string|max:100',
            'pincode' => 'required|string|min:6|max:10',
        ]);
        if ($v->fails()) {
            Response::error('Validation failed.', 422, $v->errors(), 'VALIDATION_ERROR');
        }

        $addrId = $this->customerModel->addAddress($customerId, $input);
        $addresses = $this->customerModel->getAddresses($customerId);

        Response::success(['address_id' => $addrId, 'addresses' => $addresses], 'Address saved.', 201);
    }

    private function sanitizeCustomer(array $c): array
    {
        return [
            'id' => (int) ($c['id'] ?? 0),
            'name' => (string) ($c['full_name'] ?? $c['name'] ?? ''),
            'email' => (string) ($c['email'] ?? ''),
            'phone' => (string) ($c['phone'] ?? ''),
            'status' => (string) ($c['status'] ?? 'active'),
        ];
    }
}
