<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Helpers\AuditLog;
use App\Helpers\Auth;
use App\Helpers\Database;
use App\Helpers\Response;
use App\Helpers\Validator;
use App\Middleware\AuthMiddleware;
use App\Middleware\CsrfMiddleware;
use App\Models\BusinessProfile;
use App\Models\User;

/**
 * Authentication Controller: register, login, logout, verifyOtp
 */
final class AuthController extends BaseController
{
    private const SELF_REGISTER_ROLES = ['business_buyer', 'seller', 'supplier', 'distributor', 'manufacturer'];

    private User $userModel;
    private BusinessProfile $businessModel;

    public function __construct(?User $userModel = null, ?BusinessProfile $businessModel = null)
    {
        $this->userModel = $userModel ?? new User();
        $this->businessModel = $businessModel ?? new BusinessProfile();
    }

    public function register(): never
    {
        $input = $this->getJsonBody();
        $name = (string) ($input['name'] ?? $input['full_name'] ?? '');
        $data = [
            'full_name' => $name,
            'email' => strtolower(trim((string) ($input['email'] ?? ''))),
            'phone' => trim((string) ($input['phone'] ?? '')),
            'password' => (string) ($input['password'] ?? ''),
            'role' => (string) ($input['role'] ?? 'business_buyer'),
        ];

        $v = Validator::make($data, [
            'full_name' => 'required|string|min:2|max:120',
            'email' => 'required|email|max:150',
            'phone' => 'required|phone',
            'password' => 'required|string|min:8|max:100',
            'role' => 'required|in:' . implode(',', self::SELF_REGISTER_ROLES),
        ]);

        if ($v->fails()) {
            Response::error('Validation failed.', 422, $v->errors(), 'VALIDATION_ERROR');
        }

        $clean = $v->validated();

        if ($this->userModel->findByEmail($clean['email']) !== null) {
            Response::error('An account with this email already exists.', 409, ['email' => ['Email already registered.']], 'DUPLICATE_EMAIL');
        }

        if ($this->userModel->findByPhone($clean['phone']) !== null) {
            Response::error('An account with this phone number already exists.', 409, ['phone' => ['Phone already registered.']], 'DUPLICATE_PHONE');
        }

        $userId = Database::getInstance()->transaction(function () use ($clean): int {
            return $this->userModel->createWithRole([
                'full_name' => $clean['full_name'],
                'email' => $clean['email'],
                'phone' => $clean['phone'],
                'password_hash' => Auth::hashPassword($clean['password']),
                'status' => 'active',
            ], $clean['role']);
        });

        $user = $this->userModel->findById($userId) ?? ['id' => $userId, 'full_name' => $clean['full_name'], 'email' => $clean['email'], 'phone' => $clean['phone'], 'status' => 'active'];
        $roles = $this->userModel->getRoles($userId);
        $token = Auth::loginUser($user, $roles, null);

        $otp = Auth::generateOtp(6);
        $challengeToken = Auth::storeOtpChallenge($clean['phone'], $otp, 'register');

        AuditLog::record($userId, null, 'auth.register', 'user', $userId, null, [
            'email' => $clean['email'],
            'phone' => $clean['phone'],
            'role' => $clean['role'],
        ]);

        $appConfig = require B2B_ROOT . '/config/app.php';
        $responseData = [
            'user' => $this->sanitizeUser($user, $roles),
            'token' => $token,
            'csrf_token' => CsrfMiddleware::generateToken(),
            'otp_required' => true,
            'otp_challenge_token' => $challengeToken,
        ];
        if (!empty($appConfig['debug'])) {
            $responseData['dev_otp'] = $otp;
        }

        Response::success($responseData, 'Registration successful. Please verify your OTP.', 201);
    }

    public function login(): never
    {
        $input = $this->getJsonBody();
        $identifier = trim((string) ($input['identifier'] ?? $input['email'] ?? $input['phone'] ?? ''));
        $password = (string) ($input['password'] ?? '');

        $v = Validator::make(
            ['identifier' => $identifier, 'password' => $password],
            ['identifier' => 'required|string|min:3', 'password' => 'required|string|min:1']
        );
        if ($v->fails()) {
            Response::error('Validation failed.', 422, $v->errors(), 'VALIDATION_ERROR');
        }

        $user = $this->userModel->findByIdentifier($identifier);
        if ($user === null || !Auth::verifyPassword($password, (string) ($user['password_hash'] ?? ''))) {
            AuditLog::record(null, null, 'auth.login_failed', 'user', null, null, ['identifier' => $identifier]);
            Response::error('Invalid credentials.', 401, [], 'INVALID_CREDENTIALS');
        }

        if (($user['status'] ?? 'active') !== 'active') {
            Response::error('Your account is currently ' . ($user['status'] ?? 'inactive') . '.', 403, [], 'ACCOUNT_INACTIVE');
        }

        $userId = (int) $user['id'];
        $roles = $this->userModel->getRoles($userId);
        $businesses = $this->businessModel->getBusinessesForUser($userId);
        $primaryBusinessId = $businesses !== [] ? (int) $businesses[0]['id'] : null;

        $token = Auth::loginUser($user, $roles, $primaryBusinessId);
        $this->userModel->update($userId, ['last_login_at' => date('Y-m-d H:i:s')]);

        AuditLog::record($userId, $primaryBusinessId, 'auth.login', 'user', $userId);

        Response::success([
            'user' => $this->sanitizeUser($user, $roles),
            'token' => $token,
            'csrf_token' => CsrfMiddleware::generateToken(),
            'roles' => $roles,
            'businesses' => $businesses,
        ], 'Login successful.');
    }

    public function logout(): never
    {
        $authUser = Auth::user();
        if ($authUser !== null) {
            AuditLog::record((int) $authUser['id'], $authUser['business_id'] ?? null, 'auth.logout', 'user', (int) $authUser['id']);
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
        $challengeToken = isset($clean['challenge_token']) ? (string) $clean['challenge_token'] : null;

        $ok = Auth::verifyOtp((string) $clean['identifier'], (string) $clean['otp'], $purpose, $challengeToken);
        if (!$ok) {
            Response::error('Invalid or expired OTP.', 400, [], 'INVALID_OTP');
        }

        $user = $this->userModel->findByIdentifier((string) $clean['identifier']);
        if ($user === null) {
            $authUser = AuthMiddleware::handle();
            $user = $this->userModel->findById((int) $authUser['id']);
        }

        if ($user === null) {
            Response::error('User not found.', 404, [], 'USER_NOT_FOUND');
        }

        $userId = (int) $user['id'];
        $now = date('Y-m-d H:i:s');
        $verifyField = str_contains((string) $clean['identifier'], '@') ? 'email_verified_at' : 'phone_verified_at';
        $this->userModel->update($userId, [$verifyField => $now, 'status' => 'active']);
        $roles = $this->userModel->getRoles($userId);
        $businesses = $this->businessModel->getBusinessesForUser($userId);
        $primaryBusinessId = $businesses !== [] ? (int) $businesses[0]['id'] : null;
        $token = Auth::loginUser($user, $roles, $primaryBusinessId);

        AuditLog::record($userId, $primaryBusinessId, 'auth.otp_verified', 'user', $userId, null, ['purpose' => $purpose]);

        Response::success([
            'verified' => true,
            'token' => $token,
            'user' => $this->sanitizeUser($user, $roles),
            'roles' => $roles,
            'businesses' => $businesses,
        ], 'OTP verified successfully.');
    }

    private function sanitizeUser(array $user, array $roles): array
    {
        return [
            'id' => (int) $user['id'],
            'name' => (string) ($user['full_name'] ?? $user['name'] ?? ''),
            'email' => (string) ($user['email'] ?? ''),
            'phone' => (string) ($user['phone'] ?? ''),
            'status' => (string) ($user['status'] ?? 'active'),
            'roles' => $roles,
        ];
    }
}
