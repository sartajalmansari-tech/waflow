<?php

namespace App\Support;

class RolePermissions
{
    public const ROLES = [
        'platform_admin' => 'Platform Admin',
        'owner' => 'Owner',
        'admin' => 'Admin',
        'agent' => 'Agent',
        'billing' => 'Billing',
        'viewer' => 'Viewer',
    ];

    private const PERMISSIONS = [
        'platform_admin' => ['*'],
        'owner' => [
            'dashboard.view',
            'flows.view',
            'flows.manage',
            'contacts.view',
            'contacts.manage',
            'templates.view',
            'templates.manage',
            'inbox.view',
            'inbox.manage',
            'team.view',
            'team.manage',
            'settings.view',
            'settings.manage',
            'demo.manage',
        ],
        'admin' => [
            'dashboard.view',
            'flows.view',
            'flows.manage',
            'contacts.view',
            'contacts.manage',
            'templates.view',
            'templates.manage',
            'inbox.view',
            'inbox.manage',
            'team.view',
            'settings.view',
            'settings.manage',
            'demo.manage',
        ],
        'agent' => [
            'dashboard.view',
            'contacts.view',
            'contacts.manage',
            'templates.view',
            'inbox.view',
            'inbox.manage',
            'flows.view',
        ],
        'billing' => [
            'dashboard.view',
            'settings.view',
            'contacts.view',
            'templates.view',
            'inbox.view',
        ],
        'viewer' => [
            'dashboard.view',
            'flows.view',
            'contacts.view',
            'templates.view',
            'inbox.view',
            'settings.view',
        ],
    ];

    public static function forRole(?string $role): array
    {
        return self::PERMISSIONS[$role ?: 'viewer'] ?? self::PERMISSIONS['viewer'];
    }

    public static function can(?string $role, string $permission): bool
    {
        $permissions = self::forRole($role);

        return in_array('*', $permissions, true) || in_array($permission, $permissions, true);
    }
}
