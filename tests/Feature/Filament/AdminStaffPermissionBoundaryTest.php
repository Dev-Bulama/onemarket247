<?php

use App\Models\User;
use Database\Seeders\RolePermissionSeeder;
use Spatie\Permission\Models\Role;

/**
 * Phase 1 of the audit/full-repair engagement found that only ~20 of 47
 * admin Filament resources reference any permission check at all. This
 * test exercises real HTTP requests (not just reading code) to see what
 * each narrow Staff preset can actually reach, focused on the most
 * sensitive resources each preset's permission list does NOT include.
 * Findings get logged to audit/04-BUGS.md, not asserted blind — this file
 * records what's confirmed so far as regression coverage.
 */
beforeEach(function () {
    (new RolePermissionSeeder)->run();
});

function staffUser(string $role): User
{
    $user = User::factory()->admin()->create();
    $user->assignRole(Role::where('name', $role)->where('guard_name', 'admin')->first());

    return $user;
}

test('catalog staff cannot view payments', function () {
    $this->actingAs(staffUser('Catalog Staff'), 'admin')
        ->get('/admin/payments')
        ->assertForbidden();
});

test('catalog staff cannot view withdrawals', function () {
    $this->actingAs(staffUser('Catalog Staff'), 'admin')
        ->get('/admin/withdrawals')
        ->assertForbidden();
});

test('catalog staff cannot view administrators', function () {
    $this->actingAs(staffUser('Catalog Staff'), 'admin')
        ->get('/admin/administrators')
        ->assertForbidden();
});

test('catalog staff cannot view roles', function () {
    $this->actingAs(staffUser('Catalog Staff'), 'admin')
        ->get('/admin/roles')
        ->assertForbidden();
});

test('support staff cannot view payments', function () {
    $this->actingAs(staffUser('Support Staff'), 'admin')
        ->get('/admin/payments')
        ->assertForbidden();
});

test('support staff cannot view withdrawals', function () {
    $this->actingAs(staffUser('Support Staff'), 'admin')
        ->get('/admin/withdrawals')
        ->assertForbidden();
});

test('support staff cannot view administrators', function () {
    $this->actingAs(staffUser('Support Staff'), 'admin')
        ->get('/admin/administrators')
        ->assertForbidden();
});

test('finance staff cannot view administrators', function () {
    $this->actingAs(staffUser('Finance Staff'), 'admin')
        ->get('/admin/administrators')
        ->assertForbidden();
});

test('finance staff cannot view roles', function () {
    $this->actingAs(staffUser('Finance Staff'), 'admin')
        ->get('/admin/roles')
        ->assertForbidden();
});

test('finance staff can view payments (within their permission set)', function () {
    $this->actingAs(staffUser('Finance Staff'), 'admin')
        ->get('/admin/payments')
        ->assertOk();
});

test('catalog staff can view products (within their permission set)', function () {
    $this->actingAs(staffUser('Catalog Staff'), 'admin')
        ->get('/admin/products')
        ->assertOk();
});
