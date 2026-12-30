<?php

use App\Models\User;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;

uses(RefreshDatabase::class);

it('logs in with valid credentials and returns token and profile', function () {
    $user = makeUser('qa', ['email' => 'qa@sisop.local', 'password' => 'password']);

    $response = $this->postJson('/api/v1/auth/login', [
        'email' => 'QA@sisop.local',
        'password' => 'password',
        'device_name' => 'pest',
    ]);

    $response->assertOk()
        ->assertJsonPath('success', true)
        ->assertJsonPath('data.token_type', 'Bearer')
        ->assertJsonPath('data.user.email', 'qa@sisop.local')
        ->assertJsonPath('data.user.roles', ['qa']);

    expect($response->json('data.token'))->toBeString()->not->toBeEmpty();
    expect($response->json('data.user.permissions'))->toContain('versions.approve');
    expect($user->tokens()->count())->toBe(1);
});

it('rejects invalid credentials with validation error', function () {
    makeUser('viewer', ['email' => 'viewer@sisop.local', 'password' => 'password']);

    $this->postJson('/api/v1/auth/login', [
        'email' => 'viewer@sisop.local',
        'password' => 'salah-password',
    ])->assertStatus(422)
        ->assertJsonPath('success', false)
        ->assertJsonValidationErrors(['email']);
});

it('rejects inactive user login with 403', function () {
    makeUser('viewer', ['email' => 'nonaktif@sisop.local', 'password' => 'password', 'is_active' => false]);

    $this->postJson('/api/v1/auth/login', [
        'email' => 'nonaktif@sisop.local',
        'password' => 'password',
    ])->assertStatus(403)
        ->assertJsonPath('success', false);

    expect(User::where('email', 'nonaktif@sisop.local')->first()->tokens()->count())->toBe(0);
});

it('throttles login attempts after five failures', function () {
    makeUser('viewer', ['email' => 'limit@sisop.local', 'password' => 'password']);

    for ($i = 0; $i < 5; $i++) {
        $this->postJson('/api/v1/auth/login', [
            'email' => 'limit@sisop.local',
            'password' => 'salah',
        ])->assertStatus(422);
    }

    $this->postJson('/api/v1/auth/login', [
        'email' => 'limit@sisop.local',
        'password' => 'salah',
    ])->assertStatus(429)
        ->assertJsonPath('success', false);
});

it('returns 401 for protected endpoints without token', function () {
    $this->getJson('/api/v1/auth/me')->assertUnauthorized();
    $this->getJson('/api/v1/sops')->assertUnauthorized();
});

it('returns current user profile with role and permissions', function () {
    $user = makeUser('author', ['email' => 'author@sisop.local']);
    $token = $user->createToken('pest')->plainTextToken;

    $this->withHeader('Authorization', 'Bearer '.$token)
        ->getJson('/api/v1/auth/me')
        ->assertOk()
        ->assertJsonPath('data.email', 'author@sisop.local')
        ->assertJsonPath('data.roles', ['author']);

    expect($this->withHeader('Authorization', 'Bearer '.$token)->getJson('/api/v1/auth/me')->json('data.permissions'))
        ->toContain('sops.create')
        ->not->toContain('versions.approve');
});

it('revokes current token on logout', function () {
    $user = makeUser('viewer');
    $token = $user->createToken('pest')->plainTextToken;

    $this->withHeader('Authorization', 'Bearer '.$token)
        ->postJson('/api/v1/auth/logout')
        ->assertOk()
        ->assertJsonPath('success', true);

    expect($user->tokens()->count())->toBe(0);

    $this->app['auth']->forgetGuards();

    $this->withHeader('Authorization', 'Bearer '.$token)
        ->getJson('/api/v1/auth/me')
        ->assertUnauthorized();
});

it('updates own password with correct current password', function () {
    $user = makeUser('viewer', ['email' => 'pw@sisop.local', 'password' => 'password']);
    $token = $user->createToken('pest')->plainTextToken;

    $this->withHeader('Authorization', 'Bearer '.$token)
        ->putJson('/api/v1/auth/password', [
            'current_password' => 'password',
            'password' => 'new-password-123',
            'password_confirmation' => 'new-password-123',
        ])->assertOk();

    expect(Hash::check('new-password-123', $user->refresh()->password))->toBeTrue();
});

it('rejects password update with wrong current password', function () {
    $user = makeUser('viewer', ['password' => 'password']);

    $this->actingAs($user, 'sanctum')
        ->putJson('/api/v1/auth/password', [
            'current_password' => 'salah',
            'password' => 'new-password-123',
            'password_confirmation' => 'new-password-123',
        ])->assertStatus(422)
        ->assertJsonValidationErrors(['current_password']);
});

it('sends reset link for existing email and resets password with token', function () {
    Notification::fake();

    $user = makeUser('viewer', ['email' => 'reset@sisop.local', 'password' => 'password']);
    $user->createToken('pest');

    $this->postJson('/api/v1/auth/forgot-password', ['email' => 'reset@sisop.local'])
        ->assertOk()
        ->assertJsonPath('success', true);

    Notification::assertSentTo($user, ResetPassword::class);

    $notification = Notification::sent($user, ResetPassword::class)->first();
    $token = $notification->token;

    $this->postJson('/api/v1/auth/reset-password', [
        'email' => 'reset@sisop.local',
        'token' => $token,
        'password' => 'brand-new-pass',
        'password_confirmation' => 'brand-new-pass',
    ])->assertOk();

    expect(Hash::check('brand-new-pass', $user->refresh()->password))->toBeTrue();
    expect($user->tokens()->count())->toBe(0);
});

it('returns generic success for unknown email on forgot password', function () {
    Notification::fake();

    $this->postJson('/api/v1/auth/forgot-password', ['email' => 'tidak-ada@sisop.local'])
        ->assertOk()
        ->assertJsonPath('success', true);

    Notification::assertNothingSent();
});

it('rejects reset password with invalid token', function () {
    $user = makeUser('viewer', ['email' => 'badreset@sisop.local', 'password' => 'password']);

    $this->postJson('/api/v1/auth/reset-password', [
        'email' => 'badreset@sisop.local',
        'token' => 'token-palsu',
        'password' => 'brand-new-pass',
        'password_confirmation' => 'brand-new-pass',
    ])->assertStatus(422)
        ->assertJsonValidationErrors(['email']);

    expect(Hash::check('password', $user->refresh()->password))->toBeTrue();
});

it('throttles forgot password requests per ip', function () {
    Notification::fake();

    for ($i = 1; $i <= 5; $i++) {
        $this->postJson('/api/v1/auth/forgot-password', ['email' => "throttle-reset-{$i}@sisop.local"])->assertOk();
    }

    $this->postJson('/api/v1/auth/forgot-password', ['email' => 'throttle-reset-6@sisop.local'])
        ->assertStatus(429);
});

it('returns 429 when password broker throttles repeated reset link requests', function () {
    Notification::fake();

    $user = makeUser('viewer', ['email' => 'broker-throttle@sisop.local']);

    $this->postJson('/api/v1/auth/forgot-password', ['email' => $user->email])->assertOk();
    $this->postJson('/api/v1/auth/forgot-password', ['email' => $user->email])->assertStatus(429);
});

it('blocks inactive users on authenticated endpoints via active middleware', function () {
    $user = makeUser('viewer');
    $token = $user->createToken('pest')->plainTextToken;
    $user->update(['is_active' => false]);

    $this->withHeader('Authorization', 'Bearer '.$token)
        ->getJson('/api/v1/auth/me')
        ->assertStatus(403);
});
