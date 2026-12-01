<?php

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->user = User::query()->create([
        'use_name' => 'Login User',
        'use_email' => 'login@example.com',
        'use_password' => Hash::make('password'),
    ]);

    $this->withHeader('Referer', 'http://localhost');
});

describe('POST /api/login', function () {

    it('logs in with valid credentials and returns the user', function () {
        $this->postJson('/api/login', [
            'email' => 'login@example.com',
            'password' => 'password',
        ])
            ->assertOk()
            ->assertJsonPath('status', 'success')
            ->assertJsonPath('data.use_id', $this->user->use_id)
            ->assertJsonPath('data.use_name', 'Login User')
            ->assertJsonPath('data.use_email', 'login@example.com');
    });

    it('does not expose the password hash nor the remember token', function () {
        $this->postJson('/api/login', [
            'email' => 'login@example.com',
            'password' => 'password',
        ])
            ->assertOk()
            ->assertJsonMissingPath('data.use_password')
            ->assertJsonMissingPath('data.use_remember_token');
    });

    it('authenticates the user so that /api/me returns them', function () {
        $this->postJson('/api/login', [
            'email' => 'login@example.com',
            'password' => 'password',
        ])->assertOk();

        $this->assertAuthenticatedAs($this->user);

        $this->getJson('/api/me')
            ->assertOk()
            ->assertJsonPath('status', 'success')
            ->assertJsonPath('data.use_id', $this->user->use_id)
            ->assertJsonPath('data.use_email', 'login@example.com');
    });

    it('returns 401 when the password is wrong', function () {
        $this->postJson('/api/login', [
            'email' => 'login@example.com',
            'password' => 'wrong-password',
        ])
            ->assertUnauthorized()
            ->assertJsonPath('message', 'Authentication failed. Invalid credentials.');

        $this->assertGuest();
    });

    it('returns 401 when the email does not exist', function () {
        $this->postJson('/api/login', [
            'email' => 'unknown@example.com',
            'password' => 'password',
        ])->assertUnauthorized();

        $this->assertGuest();
    });

    it('treats the email as case insensitive', function () {
        $this->postJson('/api/login', [
            'email' => 'LOGIN@Example.com',
            'password' => 'password',
        ])
            ->assertOk()
            ->assertJsonPath('data.use_id', $this->user->use_id);
    });

    it('returns 422 when the payload is invalid', function (array $payload, string $invalidField) {
        $this->postJson('/api/login', $payload)
            ->assertUnprocessable()
            ->assertJsonValidationErrors([$invalidField]);

        $this->assertGuest();
    })->with([
        'missing email' => [['password' => 'password'], 'email'],
        'invalid email format' => [['email' => 'not-an-email', 'password' => 'password'], 'email'],
        'missing password' => [['email' => 'login@example.com'], 'password'],
        'password shorter than 6 characters' => [['email' => 'login@example.com', 'password' => '12345'], 'password'],
    ]);
});

describe('GET /api/me', function () {

    it('returns 401 when the user is not authenticated', function () {
        $this->getJson('/api/me')->assertUnauthorized();
    });
});

describe('POST /api/logout', function () {

    it('logs the user out', function () {
        $this->postJson('/api/login', [
            'email' => 'login@example.com',
            'password' => 'password',
        ])->assertOk();

        $this->postJson('/api/logout')
            ->assertOk()
            ->assertJsonPath('status', 'success')
            ->assertJsonPath('message', 'Logout successful!');

        $this->assertGuest('web');
    });

    it('returns 401 when the user is not authenticated', function () {
        $this->postJson('/api/logout')->assertUnauthorized();
    });
});
