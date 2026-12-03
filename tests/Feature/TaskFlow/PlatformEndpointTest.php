<?php

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;
use Laravel\Fortify\Fortify;
use PragmaRX\Google2FA\Google2FA;

uses(RefreshDatabase::class);

it('serves the public health and discovery contracts', function (): void {
    $this->get('/')->assertInertia(fn (Assert $page) => $page->component('welcome'))->assertHeader('X-Frame-Options', 'DENY');
    $this->get('/up')->assertOk();
    $this->head('/up')->assertOk()->assertContent('');
    $this->getJson('/.well-known/passkey-endpoints')->assertOk()
        ->assertExactJson(['enroll' => route('security.edit'), 'manage' => route('security.edit')]);
});

it('accepts signed local storage requests and rejects unsigned or expired requests', function (): void {
    $path = 'endpoint-test-'.Str::uuid().'.txt';
    $upload = URL::temporarySignedRoute('storage.local.upload', now()->addMinutes(5), ['path' => $path, 'upload' => true], absolute: false);
    $download = URL::temporarySignedRoute('storage.local', now()->addMinutes(5), ['path' => $path], absolute: false);
    $expired = URL::temporarySignedRoute('storage.local', now()->subMinute(), ['path' => $path], absolute: false);
    try {
        $this->put('/storage/'.$path)->assertForbidden();
        $this->call('PUT', $upload, content: 'TaskFlow storage audit')->assertNoContent();
        $this->get('/storage/'.$path)->assertForbidden();
        $this->get($expired)->assertForbidden();
        $this->get($download)->assertOk()->assertStreamedContent('TaskFlow storage audit');
    } finally {
        Storage::disk('local')->delete($path);
    }
});

it('checks the settings redirect, appearance and password confirmation contracts', function (): void {
    $this->get('/settings')->assertRedirect('/login');
    $this->getJson('/user/confirmed-password-status')->assertUnauthorized();
    $user = User::factory()->create();
    $this->actingAs($user);
    foreach (['GET', 'POST', 'PUT', 'PATCH', 'DELETE', 'OPTIONS', 'QUERY'] as $method) {
        $this->call($method, '/settings')->assertRedirect('/settings/profile');
    }
    $this->get('/settings/appearance')->assertInertia(fn (Assert $page) => $page->component('settings/appearance'));
    $this->getJson('/user/confirmed-password-status')->assertOk()->assertJsonPath('confirmed', false);
    $this->postJson('/user/confirm-password', ['password' => 'incorrect'])->assertUnprocessable()->assertJsonValidationErrors('password');
    $this->postJson('/user/confirm-password', ['password' => 'password'])->assertSuccessful();
    $this->getJson('/user/confirmed-password-status')->assertOk()->assertJsonPath('confirmed', true);
});

it('exercises real one-time-code setup, challenge and recovery lifecycle', function (): void {
    $user = User::factory()->create();
    $this->postJson('/user/two-factor-authentication')->assertUnauthorized();
    $this->actingAs($user)->postJson('/user/two-factor-authentication')->assertStatus(423);
    $this->withSession(['auth.password_confirmed_at' => time()]);
    $this->postJson('/user/two-factor-authentication')->assertSuccessful();
    $this->getJson('/user/two-factor-qr-code')->assertOk()->assertJsonStructure(['svg', 'url']);
    $secret = $this->getJson('/user/two-factor-secret-key')->assertOk()->json('secretKey');
    expect($secret)->toBe(Fortify::currentEncrypter()->decrypt($user->fresh()->two_factor_secret));
    $this->postJson('/user/confirmed-two-factor-authentication', ['code' => 'invalid'])->assertUnprocessable()->assertJsonValidationErrors('code');
    $this->postJson('/user/confirmed-two-factor-authentication', ['code' => (new Google2FA)->getCurrentOtp($secret)])->assertSuccessful();
    expect($user->fresh()->two_factor_confirmed_at)->not->toBeNull();
    $before = $this->getJson('/user/two-factor-recovery-codes')->assertOk()->assertJsonCount(8)->json();
    $this->postJson('/user/two-factor-recovery-codes')->assertSuccessful();
    $codes = $this->getJson('/user/two-factor-recovery-codes')->assertOk()->assertJsonCount(8)->json();
    expect($codes)->not->toBe($before);
    $this->post('/logout')->assertRedirect('/');
    $this->post('/login', ['email' => $user->email, 'password' => 'password'])->assertRedirect('/two-factor-challenge');
    $this->postJson('/two-factor-challenge', ['recovery_code' => 'invalid'])->assertUnprocessable();
    $this->postJson('/two-factor-challenge', ['recovery_code' => $codes[0]])->assertSuccessful();
    $this->assertAuthenticatedAs($user);
    expect($user->fresh()->recoveryCodes())->not->toContain($codes[0]);
    $this->withSession(['auth.password_confirmed_at' => time()]);
    $this->deleteJson('/user/two-factor-authentication')->assertSuccessful();
    expect($user->fresh()->two_factor_secret)->toBeNull();
});

it('checks passkey option contracts and rejects missing credentials and access', function (): void {
    $this->getJson('/passkeys/login/options')->assertOk()->assertJsonStructure(['options' => ['challenge', 'rpId']]);
    $this->postJson('/passkeys/login')->assertUnprocessable()->assertJsonValidationErrors('credential');
    $this->getJson('/passkeys/confirm/options')->assertUnauthorized();
    $this->postJson('/passkeys/confirm')->assertUnauthorized();
    $this->getJson('/user/passkeys/options')->assertUnauthorized();
    $this->postJson('/user/passkeys')->assertUnauthorized();
    $this->deleteJson('/user/passkeys/1')->assertUnauthorized();
    $this->actingAs(User::factory()->create());
    $this->getJson('/user/passkeys/options')->assertStatus(423);
    $this->postJson('/user/passkeys')->assertStatus(423);
    $this->withSession(['auth.password_confirmed_at' => time()]);
    $this->getJson('/user/passkeys/options')->assertOk()->assertJsonStructure(['options' => ['challenge', 'rp', 'user']]);
    $this->postJson('/user/passkeys', ['name' => str_repeat('X', 256)])->assertUnprocessable()->assertJsonValidationErrors(['name', 'credential']);
    $this->getJson('/passkeys/confirm/options')->assertOk()->assertJsonStructure(['options' => ['challenge', 'rpId']]);
    $this->postJson('/passkeys/confirm')->assertUnprocessable()->assertJsonValidationErrors('credential');
    $this->deleteJson('/user/passkeys/999999')->assertNotFound();
});

it('denies signed-in but unverified access to workspace operations', function (): void {
    $this->actingAs(User::factory()->unverified()->create());
    $this->get('/workspaces')->assertRedirect(route('verification.notice'));
    $this->postJson('/workspaces', ['name' => 'Waiting for verification'])->assertForbidden();
    $this->get('/notifications')->assertRedirect(route('verification.notice'));
    $this->postJson('/invite/accept')->assertForbidden();
});

it('requires sign-in on every registered authenticated route before any write', function (): void {
    $tested = 0;
    foreach (app('router')->getRoutes() as $route) {
        $auth = collect($route->gatherMiddleware())->contains(fn ($name) => is_string($name) && ($name === 'auth' || str_starts_with($name, 'auth:')));
        if (! $auth) {
            continue;
        }
        $path = preg_replace_callback('/\{([^}]+)\}/', fn ($p) => match ($p[1]) {
            'notification' => '00000000-0000-4000-a000-000000000001',
            'hash' => str_repeat('a', 40),
            default => '1',
        }, $route->uri());
        foreach ($route->methods() as $method) {
            if ($method === 'HEAD') {
                continue;
            }
            $result = $this->call($method, '/'.$path, server: ['HTTP_ACCEPT' => 'application/json']);
            $this->assertSame(401, $result->getStatusCode(), "$method /$path must require sign-in.");
            $tested++;
        }
    }
    expect($tested)->toBeGreaterThan(50);
});
