<?php

namespace Database\Seeders;

use App\Models\Plan;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;

class PlanSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        Plan::insert([
            [
                'name'=>'Basic',
                'slug' => 'basic',
                'price_id'=>'price_1RYO98FxgtNXLvTstVpWPfy7',
                'product_id'=>'prod_SQLVlPrSjMr7eg',
            ],
            [
                'name'=>'Pro',
                'slug' => 'pro',
                'price_id'=>'price_1RYHVxFxgtNXLvTsBUzxbcaG',
                'product_id'=>'prod_SQbnnQ96ZHezoq',
            ],
            [
                'name'=>'Enterprise',
                'slug' => 'enterprise',
                'price_id'=>'price_1RYHVQFxgtNXLvTs8japA1vD',
                'product_id'=>'prod_SQbspofa0ZaKfS',
            ],
            [
                'name'=>'Free',
                'slug' => 'free',
                'price_id'=>'price_1S6TcxFxgtNXLvTsByEGudo7',
                'product_id'=>'prod_T2YkcCh2svlHG3',
            ],
        ]);
    }
}
