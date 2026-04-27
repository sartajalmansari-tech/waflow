<?php

namespace App\Support;

use App\Models\Tenant;
use Illuminate\Support\Str;

class TenantApiKeys
{
    public static function generate(): array
    {
        $plain = 'waf_live_' . Str::random(48);

        return [
            'plain' => $plain,
            'prefix' => substr($plain, 0, 18),
            'hash' => hash('sha256', $plain),
        ];
    }

    public static function fill(Tenant $tenant, ?array $key = null): array
    {
        $key ??= self::generate();

        $tenant->forceFill([
            'api_key' => $key['prefix'],
            'api_key_prefix' => $key['prefix'],
            'api_key_hash' => $key['hash'],
        ])->save();

        return $key;
    }

    public static function resolve(?string $plain): ?Tenant
    {
        $plain = trim((string) $plain);

        if ($plain === '') {
            return null;
        }

        $prefix = substr($plain, 0, 18);

        $candidates = Tenant::where('api_key_prefix', $prefix)
            ->orWhere('api_key', $plain)
            ->orWhere('api_key', $prefix)
            ->get();

        foreach ($candidates as $tenant) {
            if (self::matches($tenant, $plain)) {
                return $tenant;
            }
        }

        return null;
    }

    public static function matches(Tenant $tenant, string $plain): bool
    {
        $plain = trim($plain);

        if ($tenant->api_key_hash) {
            return hash_equals((string) $tenant->api_key_hash, hash('sha256', $plain));
        }

        return $tenant->api_key && hash_equals((string) $tenant->api_key, $plain);
    }
}
