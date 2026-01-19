<?php

namespace Database\Seeders;

use App\Models\ShippingMethod;
use Illuminate\Database\Seeder;

class ShippingMethodSeeder extends Seeder
{
    public function run(): void
    {
        $methods = [
            [
                'name' => 'Standard Shipping',
                'carrier' => 'Colissimo',
                'base_price' => 5.00,
                'estimated_days' => 5,
                'is_active' => true,
            ],
            [
                'name' => 'Express Shipping',
                'carrier' => 'DHL Express',
                'base_price' => 15.00,
                'estimated_days' => 2,
                'is_active' => true,
            ],
            [
                'name' => 'Mondial Relay',
                'carrier' => 'Mondial Relay',
                'base_price' => 3.50,
                'estimated_days' => 7,
                'is_active' => true,
            ],
            [
                'name' => 'Chronopost',
                'carrier' => 'Chronopost',
                'base_price' => 12.00,
                'estimated_days' => 1,
                'is_active' => true,
            ],
        ];

        foreach ($methods as $method) {
            ShippingMethod::create($method);
        }
    }
}