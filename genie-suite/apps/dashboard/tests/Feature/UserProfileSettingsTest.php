<?php

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;

uses(RefreshDatabase::class);

test('an authenticated user can update their display name', function () {
    $user = User::factory()->create([
        'name' => 'Adrian',
        'email' => 'adrian@spaceburgers.my',
    ]);

    $this->actingAs($user)
        ->from('/')
        ->put(route('user-profile-information.update'), [
            'name' => 'Aisha Rahman',
            'email' => 'adrian@spaceburgers.my',
        ])
        ->assertRedirect('/')
        ->assertSessionHas('status', 'profile-information-updated');

    $user->refresh();

    expect($user->name)->toBe('Aisha Rahman')
        ->and($user->email)->toBe('adrian@spaceburgers.my');
});

test('profile name cannot be blank', function () {
    $user = User::factory()->create(['name' => 'Adrian']);

    $this->actingAs($user)
        ->from('/')
        ->put(route('user-profile-information.update'), [
            'name' => '',
            'email' => $user->email,
        ])
        ->assertRedirect('/')
        ->assertSessionHasErrors(['name'], errorBag: 'updateProfileInformation');

    expect($user->fresh()->name)->toBe('Adrian');
});

test('an authenticated user can change their password', function () {
    $user = User::factory()->create([
        'password' => Hash::make('password'),
    ]);

    $this->actingAs($user)
        ->from('/')
        ->put(route('user-password.update'), [
            'current_password' => 'password',
            'password' => 'new-password',
            'password_confirmation' => 'new-password',
        ])
        ->assertRedirect('/')
        ->assertSessionHas('status', 'password-updated');

    expect(Hash::check('new-password', $user->fresh()->password))->toBeTrue();
});

test('password change is rejected when the current password is wrong', function () {
    $user = User::factory()->create([
        'password' => Hash::make('password'),
    ]);

    $this->actingAs($user)
        ->from('/')
        ->put(route('user-password.update'), [
            'current_password' => 'not-the-password',
            'password' => 'new-password',
            'password_confirmation' => 'new-password',
        ])
        ->assertRedirect('/')
        ->assertSessionHasErrors(['current_password'], errorBag: 'updatePassword');

    expect(Hash::check('password', $user->fresh()->password))->toBeTrue();
});

test('guests cannot update profile information', function () {
    $this->put(route('user-profile-information.update'), [
        'name' => 'Aisha',
        'email' => 'aisha@example.com',
    ])->assertRedirect(route('login'));
});

test('authenticated pages share a default CEO role on the profile', function () {
    $user = User::factory()->create();

    $this->actingAs($user)
        ->get(sharedPropsPage())
        ->assertSuccessful()
        ->assertInertia(fn ($page) => $page
            ->where('auth.user.role', User::DEFAULT_ROLE));
});
