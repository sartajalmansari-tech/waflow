<?php

use App\Models\User;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Artisan::command('app:clean-data {--tenant-id=} {--force}', function () {
    $tenantId = $this->option('tenant-id');
    $scope = $tenantId ? "tenant_id={$tenantId}" : 'all tenants';

    if (!$this->option('force')) {
        if (!$this->confirm("This will delete runtime data for {$scope}. Continue?")) {
            $this->warn('Cancelled.');
            return;
        }
    }

    DB::transaction(function () use ($tenantId) {
        $deleteByTenant = function (string $table) use ($tenantId) {
            $query = DB::table($table);
            if ($tenantId) {
                $query->where('tenant_id', (int) $tenantId);
            }

            return $query->delete();
        };

        $flowQuery = DB::table('flows');
        if ($tenantId) {
            $flowQuery->where('tenant_id', (int) $tenantId);
        }

        $flowIds = $flowQuery->pluck('id')->all();
        $nodeIds = [];
        if ($flowIds !== []) {
            $nodeIds = DB::table('flow_nodes')->whereIn('flow_id', $flowIds)->pluck('id')->all();
        }

        if ($flowIds !== []) {
            DB::table('flow_edges')->whereIn('flow_id', $flowIds)->delete();
            DB::table('flow_nodes')->whereIn('flow_id', $flowIds)->delete();
            DB::table('flows')->whereIn('id', $flowIds)->delete();
        } elseif (!$tenantId) {
            DB::table('flow_edges')->delete();
            DB::table('flow_nodes')->delete();
            DB::table('flows')->delete();
        }

        if ($nodeIds !== []) {
            DB::table('flow_edges')->whereIn('from_node_id', $nodeIds)->delete();
            DB::table('flow_edges')->whereIn('to_node_id', $nodeIds)->delete();
        }

        $deleteByTenant('flow_triggers');
        $deleteByTenant('flow_executions');
        $deleteByTenant('events');
        $deleteByTenant('message_logs');
        $deleteByTenant('conversation_messages');
        $deleteByTenant('conversations');
        $deleteByTenant('contact_tag');
        $deleteByTenant('tags');
        $deleteByTenant('contacts');
        $deleteByTenant('whatsapp_templates');
        $deleteByTenant('service_booking_assignments');
        $deleteByTenant('service_bookings');
        $deleteByTenant('service_ticket_updates');
        $deleteByTenant('service_tickets');
        $deleteByTenant('technicians');
    });

    $this->info("Runtime data cleaned for {$scope}.");
})->purpose('Clean runtime SaaS data while keeping tenant settings and users.');

Artisan::command('app:create-super-admin {email?} {password?} {--name=Super Admin} {--force-reset}', function () {
    $email = trim((string) ($this->argument('email') ?: env('LOCAL_SUPER_ADMIN_EMAIL', 'superadmin@waflow.local')));
    $password = (string) ($this->argument('password') ?: env('LOCAL_SUPER_ADMIN_PASSWORD', 'SuperAdmin@12345'));
    $name = trim((string) $this->option('name')) ?: 'Super Admin';

    if ($email === '' || !str_contains($email, '@')) {
        $this->error('Please provide a valid email.');
        return;
    }

    if (strlen($password) < 8) {
        $this->error('Password must be at least 8 characters.');
        return;
    }

    DB::transaction(function () use ($email, $password, $name) {
        if ($this->option('force-reset')) {
            User::query()->where('email', '!=', $email)->delete();
            DB::table('sessions')->delete();
        }

        User::updateOrCreate(
            ['email' => $email],
            [
                'tenant_id' => null,
                'name' => $name,
                'password' => $password,
                'role' => 'platform_admin',
            ]
        );
    });

    $this->info('Super admin ready.');
    $this->line('Email: ' . $email);
    $this->line('Role: platform_admin');
    if ($this->option('force-reset')) {
        $this->line('Other users removed: yes');
    }
})->purpose('Create or reset a single platform super admin user.');
