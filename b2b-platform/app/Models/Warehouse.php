<?php
declare(strict_types=1);

namespace App\Models;

/**
 * Warehouse Model
 */
class Warehouse extends BaseModel
{
    protected string $table = 'warehouses';

    public function getByBusiness(int $businessId): array
    {
        return $this->findAll(['business_id' => $businessId, 'is_active' => 1], 'is_primary DESC, id ASC', 100, 0);
    }

    public function findByCode(int $businessId, string $code): ?array
    {
        return $this->findOneBy([
            'business_id' => $businessId,
            'code' => strtoupper(trim($code)),
        ]);
    }

    public function createWarehouse(int $businessId, array $data): int
    {
        $data['business_id'] = $businessId;
        if (isset($data['code'])) {
            $data['code'] = strtoupper(trim((string) $data['code']));
        }
        return $this->create($data);
    }
}
