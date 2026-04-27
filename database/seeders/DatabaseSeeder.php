<?php

namespace Database\Seeders;

use App\Models\Tenant;
use App\Models\User;
use App\Services\DemoDataService;
use App\Support\TenantApiKeys;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $tenant = Tenant::firstOrCreate(
            ['slug' => 'test-company'],
            [
                'name' => 'Test Company',
                'status' => 'trial',
                'plan' => 'growth',
                'owner_name' => 'Test Owner',
                'owner_email' => 'owner@waflow.test',
                'billing_email' => 'billing@waflow.test',
                'timezone' => 'Asia/Kolkata',
                'locale' => 'en',
                'monthly_message_limit' => 5000,
                'api_key' => 'pending',
                'settings' => [],
                'trial_ends_at' => now()->addDays(14),
            ]
        );

        if (!$tenant->api_key_hash) {
            TenantApiKeys::fill($tenant);
            $tenant->refresh();
        }

        User::updateOrCreate(
            ['email' => 'admin@waflow.test'],
            [
                'tenant_id' => null,
                'name' => 'Platform Admin',
                'password' => 'password',
                'role' => 'platform_admin',
            ]
        );

        User::updateOrCreate(
            ['email' => 'owner@waflow.test'],
            [
                'tenant_id' => $tenant->id,
                'name' => 'Test Owner',
                'password' => 'password',
                'role' => 'owner',
            ]
        );

        User::updateOrCreate(
            ['email' => 'agent@waflow.test'],
            [
                'tenant_id' => $tenant->id,
                'name' => 'Test Agent',
                'password' => 'password',
                'role' => 'agent',
            ]
        );

        app(DemoDataService::class)->install($tenant->refresh());
    }
}
