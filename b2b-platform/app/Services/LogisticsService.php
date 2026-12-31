<?php
declare(strict_types=1);

namespace App\Services;

/**
 * B2B Logistics & Vehicle Suitability Service
 * Validates vehicle capacity against load weight, dimensions, and distance before dispatch assignment.
 */
final class LogisticsService
{
    public const VEHICLE_SPECS = [
        'two_wheeler' => [
            'label' => 'Two-Wheeler',
            'max_weight_kg' => 25.0,
            'max_distance_km' => 25.0,
            'max_volume_cm3' => 60000.0,
        ],
        'three_wheeler_auto' => [
            'label' => 'Three-Wheeler Auto',
            'max_weight_kg' => 500.0,
            'max_distance_km' => 60.0,
            'max_volume_cm3' => 1500000.0,
        ],
        'mini_truck' => [
            'label' => 'Mini Truck / Pickup Van (Tata Ace / Bolero)',
            'max_weight_kg' => 1500.0,
            'max_distance_km' => 250.0,
            'max_volume_cm3' => 5000000.0,
        ],
        'lcv' => [
            'label' => 'Light Commercial Vehicle (LCV 14ft)',
            'max_weight_kg' => 3500.0,
            'max_distance_km' => 500.0,
            'max_volume_cm3' => 12000000.0,
        ],
        'medium_truck' => [
            'label' => 'Medium Commercial Truck (17-20ft)',
            'max_weight_kg' => 7500.0,
            'max_distance_km' => 1200.0,
            'max_volume_cm3' => 25000000.0,
        ],
        'heavy_truck' => [
            'label' => 'Heavy Truck / Container (32ft)',
            'max_weight_kg' => 20000.0,
            'max_distance_km' => 3000.0,
            'max_volume_cm3' => 60000000.0,
        ],
    ];

    public function validateVehicleSuitability(
        string $vehicleType,
        float $totalWeightKg,
        float $distanceKm = 0.0,
        ?array $dimensionsCm = null
    ): array {
        $key = strtolower(trim($vehicleType));
        if (!isset(self::VEHICLE_SPECS[$key])) {
            return [
                'suitable' => false,
                'vehicle_type' => $vehicleType,
                'recommended_vehicle' => $this->recommendVehicle($totalWeightKg, $distanceKm),
                'reasons' => ["Unknown vehicle type '{$vehicleType}'."],
            ];
        }

        $spec = self::VEHICLE_SPECS[$key];
        $reasons = [];

        if ($totalWeightKg <= 0) {
            $reasons[] = 'Load weight must be greater than 0 kg.';
        } elseif ($totalWeightKg > $spec['max_weight_kg']) {
            $reasons[] = "Load weight ({$totalWeightKg} kg) exceeds {$spec['label']} limit ({$spec['max_weight_kg']} kg).";
        }

        if ($distanceKm > 0 && $distanceKm > $spec['max_distance_km']) {
            $reasons[] = "Route distance ({$distanceKm} km) exceeds {$spec['label']} recommended range ({$spec['max_distance_km']} km).";
        }

        if ($dimensionsCm !== null) {
            $l = (float) ($dimensionsCm['length'] ?? $dimensionsCm['l'] ?? 0);
            $w = (float) ($dimensionsCm['width'] ?? $dimensionsCm['w'] ?? 0);
            $h = (float) ($dimensionsCm['height'] ?? $dimensionsCm['h'] ?? 0);
            $vol = $l * $w * $h;
            if ($vol > 0 && $vol > $spec['max_volume_cm3']) {
                $reasons[] = "Cargo volume ({$vol} cm3) exceeds {$spec['label']} capacity ({$spec['max_volume_cm3']} cm3).";
            }
        }

        return [
            'suitable' => $reasons === [],
            'vehicle_type' => $key,
            'vehicle_label' => $spec['label'],
            'max_weight_kg' => $spec['max_weight_kg'],
            'max_distance_km' => $spec['max_distance_km'],
            'recommended_vehicle' => $this->recommendVehicle($totalWeightKg, $distanceKm),
            'reasons' => $reasons,
        ];
    }

    public function recommendVehicle(float $totalWeightKg, float $distanceKm = 0.0): string
    {
        foreach (self::VEHICLE_SPECS as $type => $spec) {
            if ($totalWeightKg <= $spec['max_weight_kg'] && ($distanceKm <= 0 || $distanceKm <= $spec['max_distance_km'])) {
                return $type;
            }
        }
        return 'heavy_truck';
    }
}
