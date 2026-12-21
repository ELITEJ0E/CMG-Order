<?php

declare(strict_types=1);

use App\Domain\Staff\Permission;
use App\Domain\Staff\Role;
use Tests\Unit\Domain\RuleCases;

it('lets each role do what the shared cases say', function (array $case) {
    $role = Role::from($case['input']['role']);
    $permission = Permission::from($case['input']['permission']);

    expect($role->can($permission))->toBe($case['expected']['allowed'])
        ->and(in_array($permission, $role->permissions(), true))->toBe($case['expected']['allowed']);
})->with(RuleCases::of('permissions'));

it('has a case for every role and every permission', function () {
    $pairs = array_map(fn (array $case) => $case['input']['role'].':'.$case['input']['permission'], RuleCases::read('permissions')['cases']);

    foreach (Role::cases() as $role) {
        foreach (Permission::cases() as $permission) {
            expect($pairs)->toContain("{$role->value}:{$permission->value}");
        }
    }

    expect($pairs)->toHaveCount(count(Role::cases()) * count(Permission::cases()));
});

it('makes the managers the approvers', function () {
    expect(array_filter(Role::cases(), fn (Role $role) => $role->isManager()))
        ->toBe([2 => Role::AssistantManager, 3 => Role::OutletManager]);
});
