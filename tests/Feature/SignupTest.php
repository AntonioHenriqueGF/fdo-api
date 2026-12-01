<?php

use App\Models\User;
use App\Modules\Users\Exceptions\AuthenticationException;
use App\Modules\Users\UseCases\CreateUserUseCase;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->withHeader('Referer', 'http://localhost');
});

/**
 * @return array{name: string, email: string, password: string, password_confirmation: string}
 */
function validSignupPayload(array $overrides = []): array
{
    return array_merge([
        'name' => 'New User',
        'email' => 'new@example.com',
        'password' => 'secret123',
        'password_confirmation' => 'secret123',
    ], $overrides);
}

describe('POST /api/signup', function () {

    it('creates the user and authenticates them', function () {
        $this->postJson('/api/signup', validSignupPayload())
            ->assertOk()
            ->assertJsonPath('status', 'success')
            ->assertJsonPath('data.use_name', 'New User')
            ->assertJsonPath('data.use_email', 'new@example.com');

        $this->assertDatabaseHas('users', [
            'use_name' => 'New User',
            'use_email' => 'new@example.com',
        ]);

        $user = User::query()->where('use_email', 'new@example.com')->firstOrFail();

        $this->assertAuthenticatedAs($user);
    });

    it('returns the user in the same format as the login response', function () {
        $response = $this->postJson('/api/signup', validSignupPayload())->assertOk();

        $user = User::query()->where('use_email', 'new@example.com')->firstOrFail();

        $response->assertJsonPath('data.use_id', $user->use_id)
            ->assertJsonMissingPath('data.id');
    });

    it('stores the password hashed', function () {
        $this->postJson('/api/signup', validSignupPayload())->assertOk();

        $storedPassword = User::query()->where('use_email', 'new@example.com')->value('use_password');

        expect($storedPassword)->not->toBe('secret123')
            ->and(Hash::check('secret123', $storedPassword))->toBeTrue();
    });

    it('does not expose the password hash nor the remember token', function () {
        $this->postJson('/api/signup', validSignupPayload())
            ->assertOk()
            ->assertJsonMissingPath('data.use_password')
            ->assertJsonMissingPath('data.use_remember_token');
    });

    it('returns 422 and creates nothing when the payload is invalid', function (array $overrides, string $invalidField) {
        $this->postJson('/api/signup', validSignupPayload($overrides))
            ->assertUnprocessable()
            ->assertJsonValidationErrors([$invalidField]);

        $this->assertDatabaseCount('users', 0);
        $this->assertGuest();
    })->with([
        'missing name' => [['name' => null], 'name'],
        'name longer than 255 characters' => [['name' => Str::repeat('a', 256)], 'name'],
        'missing email' => [['email' => null], 'email'],
        'invalid email format' => [['email' => 'not-an-email'], 'email'],
        'missing password' => [['password' => null], 'password'],
        'password shorter than 6 characters' => [['password' => '12345', 'password_confirmation' => '12345'], 'password'],
        'missing password confirmation' => [['password_confirmation' => null], 'password'],
        'password confirmation mismatch' => [['password_confirmation' => 'different123'], 'password'],
    ]);

    it('returns 401 when the new user cannot be authenticated', function () {
        $this->mock(CreateUserUseCase::class)
            ->shouldReceive('execute')
            ->andThrow(new AuthenticationException);

        $this->postJson('/api/signup', validSignupPayload())
            ->assertUnauthorized()
            ->assertExactJson([
                'status' => 'error',
                'message' => 'Authentication failed. Invalid credentials.',
                'data' => null,
            ]);
    });

    it('returns 422 when the email is already registered', function (string $email) {
        User::query()->create([
            'use_name' => 'Existing User',
            'use_email' => 'existing@example.com',
            'use_password' => Hash::make('password'),
        ]);

        $this->postJson('/api/signup', validSignupPayload(['email' => $email]))
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['email']);

        $this->assertDatabaseCount('users', 1);
        $this->assertGuest();
    })->with([
        'same case' => ['existing@example.com'],
        'different case' => ['EXISTING@Example.com'],
    ]);
});
