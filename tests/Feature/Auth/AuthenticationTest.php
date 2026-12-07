<?php

declare(strict_types=1);

use App\Models\User;

it('registers a rider and hands back a usable token', function () {
    $response = $this->postJson(apiV1('auth/register'), [
        'name' => 'Nour Hassan',
        'email' => 'nour@example.com',
        'phone' => '+201000000001',
        'password' => 'password123',
        'password_confirmation' => 'password123',
        'role' => 'rider',
    ]);

    $response->assertCreated()
        ->assertJsonPath('data.user.email', 'nour@example.com')
        ->assertJsonPath('data.user.role', 'rider')
        ->assertJsonStructure(['data' => ['user' => ['id', 'name', 'email', 'role'], 'token']]);

    $this->assertDatabaseHas('users', ['email' => 'nour@example.com', 'role' => 'rider']);

    $token = (string) $response->json('data.token');

    $this->withHeader('Authorization', 'Bearer '.$token)
        ->getJson(apiV1('auth/me'))
        ->assertOk()
        ->assertJsonPath('data.email', 'nour@example.com');
});

it('registers a driver together with a driver profile', function () {
    $response = $this->postJson(apiV1('auth/register'), [
        'name' => 'Karim Adel',
        'email' => 'karim@example.com',
        'password' => 'password123',
        'password_confirmation' => 'password123',
        'role' => 'driver',
        'vehicle_model' => 'Toyota Corolla',
        'vehicle_plate' => 'ABC-1234',
    ]);

    $response->assertCreated()
        ->assertJsonPath('data.user.role', 'driver')
        ->assertJsonPath('data.user.driver_profile.vehicle_plate', 'ABC-1234')
        ->assertJsonPath('data.user.driver_profile.status', 'offline');

    $this->assertDatabaseHas('driver_profiles', [
        'vehicle_model' => 'Toyota Corolla',
        'vehicle_plate' => 'ABC-1234',
        'status' => 'offline',
    ]);
});

it('rejects a driver registration without vehicle details', function () {
    $this->postJson(apiV1('auth/register'), [
        'name' => 'Karim Adel',
        'email' => 'karim@example.com',
        'password' => 'password123',
        'password_confirmation' => 'password123',
        'role' => 'driver',
    ])->assertStatus(422)->assertJsonValidationErrors(['vehicle_model', 'vehicle_plate']);
});

it('rejects a duplicate email', function () {
    User::factory()->create(['email' => 'taken@example.com']);

    $this->postJson(apiV1('auth/register'), [
        'name' => 'Someone Else',
        'email' => 'taken@example.com',
        'password' => 'password123',
        'password_confirmation' => 'password123',
        'role' => 'rider',
    ])->assertStatus(422)->assertJsonValidationErrors(['email']);
});

it('logs a user in and rejects wrong credentials', function () {
    User::factory()->create(['email' => 'rider@example.com', 'password' => 'secret-password']);

    $this->postJson(apiV1('auth/login'), [
        'email' => 'rider@example.com',
        'password' => 'secret-password',
        'device_name' => 'pest',
    ])->assertOk()->assertJsonStructure(['data' => ['token']]);

    $this->postJson(apiV1('auth/login'), [
        'email' => 'rider@example.com',
        'password' => 'wrong-password',
    ])->assertStatus(422)->assertJsonValidationErrors(['email']);
});

it('protects every authenticated endpoint', function (string $method, string $path) {
    $this->json($method, apiV1($path))->assertUnauthorized();
})->with([
    ['GET', 'auth/me'],
    ['GET', 'trips'],
    ['GET', 'fare-quotes'],
    ['GET', 'drivers/nearby'],
    ['GET', 'wallet'],
]);

it('revokes the token on logout', function () {
    $user = User::factory()->create();
    $token = $user->createToken('pest')->plainTextToken;

    $this->withHeader('Authorization', 'Bearer '.$token)
        ->postJson(apiV1('auth/logout'))
        ->assertOk();

    $this->assertDatabaseCount('personal_access_tokens', 0);

    // Drop the authenticated guard cached by this test so the next request is
    // resolved the way a real client's would be: from the token alone.
    $this->app['auth']->forgetGuards();

    $this->withHeader('Authorization', 'Bearer '.$token)
        ->getJson(apiV1('auth/me'))
        ->assertUnauthorized();
});
