<?php

namespace Tests\Feature;

use App\Enums\Permission;
use App\Enums\Role;
use App\Filament\Pages\ClinicFlowSettingsPage;
use App\Support\RolesSync;
use App\Support\Settings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Spatie\Permission\Models\Permission as PermissionModel;
use Spatie\Permission\Models\Role as RoleModel;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

/**
 * Instalare actualizata la 0.9.0 cu lista veche de roluri: lipsesc rolul „assistant” si drepturile fluxului clinic.
 * Completarea adauga doar ce lipseste si pastreaza drepturile schimbate de clinica. Date fictive.
 */
class RolesSyncTest extends TestCase
{
    use RefreshDatabase;

    public function test_missing_roles_and_permissions_are_added_without_touching_custom_rights(): void
    {
        $this->seedBusiness();
        $admin = $this->staff(Role::Admin);
        RoleModel::findByName(Role::Assistant->value, 'web')->delete();
        $flow = [Permission::VISITS_MANAGE, Permission::VISITS_CLINICAL, Permission::TASKS_WORK, Permission::TASKS_MANAGE, Permission::TASKS_VALIDATE, Permission::FLOW_SETTINGS];
        PermissionModel::query()->whereIn('name', $flow)->delete();
        // drept scos de clinica medicului, inainte de actualizare
        RoleModel::findByName(Role::Doctor->value, 'web')->revokePermissionTo(Permission::WALLET_ADJUST);
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        // ca pe server: super-administratorul intra pe pagina, dar lista angajatilor cere rolul lipsa
        $owner = $this->staff(Role::SuperAdmin);
        $this->actingAs($owner)->get('/admin/flux-clinic/telefoane')->assertServerError();

        $made = RolesSync::run();
        $this->assertSame([Role::Assistant->value], $made['roles']);
        $this->assertEqualsCanonicalizing($flow, $made['permissions']);
        $this->assertSame((string) config('hikevet.version'), Settings::get('roles.synced_version'));

        $doctor = RoleModel::findByName(Role::Doctor->value, 'web');
        $this->assertTrue($doctor->hasPermissionTo(Permission::VISITS_CLINICAL), 'Drepturile noi ajung la rolurile care le au implicit.');
        $this->assertFalse($doctor->hasPermissionTo(Permission::WALLET_ADJUST), 'Dreptul scos de clinică rămâne scos.');
        $this->assertTrue(RoleModel::findByName(Role::Assistant->value, 'web')->hasPermissionTo(Permission::TASKS_WORK));
        $this->assertTrue($admin->fresh()->can(Permission::FLOW_SETTINGS));

        $this->assertNull(RolesSync::run(), 'O singură dată pe versiune.');
        $this->actingAs($owner)->get('/admin/flux-clinic/telefoane')->assertOk();
        Livewire::actingAs($admin->fresh())->test(ClinicFlowSettingsPage::class)->assertOk()->assertSee('PIN-urile echipei');
    }
}
