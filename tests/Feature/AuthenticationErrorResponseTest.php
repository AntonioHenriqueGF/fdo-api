<?php

use App\Models\User;
use App\Modules\Users\Exceptions\AuthenticationException;
use App\Modules\Users\UseCases\MeUseCase;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Laravel\Sanctum\Sanctum;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->user = User::query()->create([
        'use_name' => 'Authenticated User',
        'use_email' => 'auth@example.com',
        'use_password' => Hash::make('password'),
    ]);
});

describe('authentication error responses', function () {

    it('returns 401 without exposing the stack trace when the password is wrong', function () {
        $this->withHeader('Referer', 'http://localhost')->postJson('/api/login', [
            'email' => 'auth@example.com',
            'password' => 'wrong-password',
        ])
            ->assertUnauthorized()
            ->assertExactJson([
                'status' => 'error',
                'message' => 'Authentication failed. Invalid credentials.',
                'data' => null,
            ]);
    });

    it('returns 401 without exposing the stack trace when the email does not exist', function () {
        $this->withHeader('Referer', 'http://localhost')->postJson('/api/login', [
            'email' => 'unknown@example.com',
            'password' => 'password',
        ])
            ->assertUnauthorized()
            ->assertExactJson([
                'status' => 'error',
                'message' => 'Authentication failed. Invalid credentials.',
                'data' => null,
            ]);
    });

    it('returns 401 without exposing the stack trace when the current user cannot be resolved', function () {
        Sanctum::actingAs($this->user);

        $this->mock(MeUseCase::class)
            ->shouldReceive('execute')
            ->andThrow(new AuthenticationException);

        $this->getJson('/api/me')
            ->assertUnauthorized()
            ->assertExactJson([
                'status' => 'error',
                'message' => 'Authentication failed. Invalid credentials.',
                'data' => null,
            ]);
    });

    it('logs in with valid credentials without exposing the password hash', function () {
        $response = $this->withHeader('Referer', 'http://localhost')
            ->postJson('/api/login', [
                'email' => 'auth@example.com',
                'password' => 'password',
            ]);

        $response->assertSuccessful()
            ->assertJsonPath('status', 'success')
            ->assertJsonPath('data.use_email', 'auth@example.com')
            ->assertJsonMissingPath('data.use_password');
    });
});
