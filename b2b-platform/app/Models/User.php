<?php
declare(strict_types=1);

namespace App\Models;

/**
 * User & RBAC Role Model
 */
class User extends BaseModel
{
    protected string $table = 'users';

    public function findByEmail(string $email): ?array
    {
        return $this->findOneBy(['email' => strtolower(trim($email))]);
    }

    public function findByPhone(string $phone): ?array
    {
        return $this->findOneBy(['phone' => trim($phone)]);
    }

    public function findByIdentifier(string $identifier): ?array
    {
        $clean = trim($identifier);
        $stmt = $this->db->prepare(
            'SELECT * FROM users WHERE (email = :email OR phone = :phone) AND deleted_at IS NULL LIMIT 1'
        );
        $stmt->execute([
            ':email' => strtolower($clean),
            ':phone' => $clean,
        ]);
        $row = $stmt->fetch();
        return $row !== false ? $row : null;
    }

    /**
     * @return array<int, string>
     */
    public function getRoles(int $userId): array
    {
        $stmt = $this->db->prepare(
            'SELECT role FROM user_roles WHERE user_id = :user_id AND is_active = 1'
        );
        $stmt->execute([':user_id' => $userId]);
        return $stmt->fetchAll(\PDO::FETCH_COLUMN) ?: [];
    }

    public function assignRole(int $userId, string $role): bool
    {
        $stmt = $this->db->prepare(
            'INSERT INTO user_roles (user_id, role, is_active, created_at)
             VALUES (:user_id, :role, 1, NOW())
             ON DUPLICATE KEY UPDATE is_active = 1'
        );
        return $stmt->execute([
            ':user_id' => $userId,
            ':role' => $role,
        ]);
    }

    public function hasRole(int $userId, string $role): bool
    {
        return in_array($role, $this->getRoles($userId), true);
    }

    public function createWithRole(array $userData, string $role = 'business_buyer'): int
    {
        if (isset($userData['email'])) {
            $userData['email'] = strtolower(trim((string) $userData['email']));
        }
        $userId = $this->create($userData);
        $this->assignRole($userId, $role);
        return $userId;
    }
}
