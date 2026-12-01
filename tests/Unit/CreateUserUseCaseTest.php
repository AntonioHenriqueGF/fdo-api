<?php

use App\Models\User;
use App\Modules\Users\Exceptions\AuthenticationException;
use App\Modules\Users\UseCases\CreateUserUseCase;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Session\ArraySessionHandler;
use Illuminate\Session\Store;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

beforeEach(function () {
    $this->session = new Store('test', new ArraySessionHandler(120));
    $this->session->start();

    $this->data = [
        'name' => 'New User',
        'email' => 'new@example.com',
        'password' => 'secret123',
    ];
});

describe('execute', function () {

    it('creates the user with the use_* columns and a hashed password', function () {
        app(CreateUserUseCase::class)->execute($this->data, $this->session);

        $user = User::query()->where('use_email', 'new@example.com')->firstOrFail();

        expect($user->use_name)->toBe('New User')
            ->and($user->use_password)->not->toBe('secret123')
            ->and(Hash::check('secret123', $user->use_password))->toBeTrue();
    });

    it('authenticates the new user and regenerates the session', function () {
        $previousSessionId = $this->session->getId();

        app(CreateUserUseCase::class)->execute($this->data, $this->session);

        $user = User::query()->where('use_email', 'new@example.com')->firstOrFail();

        expect(Auth::id())->toBe($user->use_id)
            ->and($this->session->getId())->not->toBe($previousSessionId);
    });

    it('stores the user id in the session', function () {
        app(CreateUserUseCase::class)->execute($this->data, $this->session);

        $user = User::query()->where('use_email', 'new@example.com')->firstOrFail();

        expect($this->session->get('user_id'))->toBe($user->use_id);
    });

    it('returns the same model that the login flow returns', function () {
        $user = app(CreateUserUseCase::class)->execute($this->data, $this->session);

        expect($user)->toBeInstanceOf(User::class);
    });

    it('throws a RuntimeException when the user cannot be persisted', function () {
        User::query()->create([
            'use_name' => 'Existing User',
            'use_email' => 'new@example.com',
            'use_password' => Hash::make('password'),
        ]);

        expect(fn () => app(CreateUserUseCase::class)->execute($this->data, $this->session))
            ->toThrow(RuntimeException::class, 'Failed to create user:');

        expect(User::query()->count())->toBe(1)
            ->and(Auth::check())->toBeFalse();
    });

    it('propagates an AuthenticationException when the new user cannot be authenticated', function () {
        Auth::shouldReceive('attempt')->once()->andReturnFalse();

        expect(fn () => app(CreateUserUseCase::class)->execute($this->data, $this->session))
            ->toThrow(AuthenticationException::class);
    });
});
