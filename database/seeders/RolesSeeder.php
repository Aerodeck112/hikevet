<?php

namespace Database\Seeders;

use App\Enums\Permission;
use App\Enums\Role;
use Illuminate\Database\Seeder;
use Spatie\Permission\Models\Permission as PermissionModel;
use Spatie\Permission\Models\Role as RoleModel;
use Spatie\Permission\PermissionRegistrar;

class RolesSeeder extends Seeder
{
    public function run(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        foreach (Permission::all() as $permission) {
            PermissionModel::findOrCreate($permission, 'web');
        }

        foreach (Role::cases() as $role) {
            RoleModel::findOrCreate($role->value, 'web')->syncPermissions($role->permissions());
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    /**
     * Completeaza doar ce lipseste, fara sa schimbe drepturile deja date: rolurile noi primesc drepturile lor
     * implicite, iar drepturile noi se dau rolurilor care le au implicit. Intoarce ce a creat.
     *
     * @return array{roles: list<string>, permissions: list<string>}
     */
    public static function ensure(): array
    {
        $registrar = app(PermissionRegistrar::class);
        $registrar->forgetCachedPermissions();
        $existing = PermissionModel::query()->where('guard_name', 'web')->pluck('name')->all();
        $newPermissions = array_values(array_diff(Permission::all(), $existing));
        foreach ($newPermissions as $permission) {
            PermissionModel::findOrCreate($permission, 'web');
        }
        $registrar->forgetCachedPermissions();

        $newRoles = [];
        foreach (Role::cases() as $role) {
            $model = RoleModel::query()->where('name', $role->value)->where('guard_name', 'web')->first();
            if (! $model) {
                RoleModel::findOrCreate($role->value, 'web')->syncPermissions($role->permissions());
                $newRoles[] = $role->value;

                continue;
            }
            $grant = array_values(array_intersect($role->permissions(), $newPermissions));
            if ($grant !== []) {
                $model->givePermissionTo($grant);
            }
        }
        $registrar->forgetCachedPermissions();

        return ['roles' => $newRoles, 'permissions' => $newPermissions];
    }
}
