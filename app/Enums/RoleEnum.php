<?php

namespace App\Enums;

enum RoleEnum: string
{
    case SuperAdmin = 'super-admin';
    case Qa = 'qa';
    case Author = 'author';
    case Viewer = 'viewer';

    public function label(): string
    {
        return match ($this) {
            self::SuperAdmin => 'Super Admin',
            self::Qa => 'SOP Manager / QA',
            self::Author => 'Contributor / Author',
            self::Viewer => 'Viewer / Employee',
        };
    }

    /**
     * Seluruh permission yang dikenal sistem.
     *
     * @return list<string>
     */
    public static function allPermissions(): array
    {
        return [
            'categories.view',
            'categories.create',
            'categories.update',
            'categories.delete',
            'departments.view',
            'departments.manage',
            'sops.view',
            'sops.create',
            'sops.update',
            'sops.delete',
            'sops.restore',
            'sops.acknowledge',
            'sops.acknowledgements.view',
            'versions.view',
            'versions.create',
            'versions.update',
            'versions.delete',
            'versions.submit',
            'versions.approve',
            'versions.reject',
            'versions.publish',
            'versions.archive',
            'versions.download',
            'users.view',
            'users.manage',
            'roles.view',
            'roles.manage',
            'activity-log.view',
        ];
    }

    /**
     * Permission yang dimiliki role ini.
     *
     * @return list<string>
     */
    public function permissions(): array
    {
        $common = [
            'categories.view',
            'departments.view',
            'sops.view',
            'versions.view',
            'versions.download',
            'sops.acknowledge',
        ];

        return match ($this) {
            self::SuperAdmin => self::allPermissions(),
            self::Qa => [
                ...$common,
                'categories.create',
                'categories.update',
                'sops.create',
                'sops.update',
                'sops.delete',
                'sops.acknowledgements.view',
                'versions.create',
                'versions.update',
                'versions.delete',
                'versions.submit',
                'versions.approve',
                'versions.reject',
                'versions.publish',
                'versions.archive',
                'activity-log.view',
            ],
            self::Author => [
                ...$common,
                'sops.create',
                'sops.update',
                'versions.create',
                'versions.update',
                'versions.delete',
                'versions.submit',
            ],
            self::Viewer => $common,
        };
    }

    /**
     * Role yang boleh melihat konten/versi yang belum diterbitkan.
     *
     * @return list<string>
     */
    public static function internalRoles(): array
    {
        return [self::SuperAdmin->value, self::Qa->value, self::Author->value];
    }
}
