<?php

namespace Database\Seeders;

use App\Models\SubscriptionPlan;
use Illuminate\Database\Seeder;

class SubscriptionPlanSeeder extends Seeder
{
    public function run(): void
    {
        $plans = [
            [
                'name' => 'Gratuit',
                'description' => 'Essai gratuit de 7 jours.',
                'monthly_price' => 0,
                'currency' => 'XOF',
                'period_unit' => 'day',
                'period_count' => 7,
                'product_limit' => null,
                'member_limit' => null,
                'is_active' => true,
            ],
            [
                'name' => 'Mensuel',
                'description' => 'Accès à Vendora pendant un mois.',
                'monthly_price' => 10000,
                'currency' => 'XOF',
                'period_unit' => 'month',
                'period_count' => 1,
                'product_limit' => null,
                'member_limit' => null,
                'is_active' => true,
            ],
            [
                'name' => 'Annuel',
                'description' => 'Accès à Vendora pendant 12 mois.',
                'monthly_price' => 30000,
                'currency' => 'XOF',
                'period_unit' => 'month',
                'period_count' => 12,
                'product_limit' => null,
                'member_limit' => null,
                'is_active' => true,
            ],
        ];

        foreach ($plans as $plan) {
            SubscriptionPlan::query()->firstOrCreate(['name' => $plan['name']], $plan);
        }
    }
}
