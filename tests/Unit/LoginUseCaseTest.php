<?php

use App\Models\User;
use App\Modules\Users\Exceptions\AuthenticationException;
use App\Modules\Users\UseCases\LoginUseCase;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Session\ArraySessionHandler;
use Illuminate\Session\Store;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

beforeEach(function () {
    $this->user = User::query()->create([
        'use_name' => 'Login User',
        'use_email' => 'login@example.com',
        'use_password' => Hash::make('password'),
    ]);

    $this->session = new Store('test', new ArraySessionHandler(120));
    $this->session->start();
});

describe('execute', function () {

    it('returns the authenticated user when the credentials are valid', function () {
        $user = (new LoginUseCase)->execute(
            ['email' => 'login@example.com', 'password' => 'password'],
            $this->session,
        );

        expect($user)->toBeInstanceOf(User::class)
            ->and($user->use_id)->toBe($this->user->use_id)
            ->and(Auth::id())->toBe($this->user->use_id);
    });

    it('maps the email credential to the use_email column', function () {
        Auth::shouldReceive('attempt')
            ->once()
            ->with(['use_email' => 'login@example.com', 'password' => 'password'])
            ->andReturnTrue();
        Auth::shouldReceive('user')->once()->andReturn($this->user);

        (new LoginUseCase)->execute(
            ['email' => 'login@example.com', 'password' => 'password'],
            $this->session,
        );
    });

    it('regenerates the session id', function () {
        $previousSessionId = $this->session->getId();

        (new LoginUseCase)->execute(
            ['email' => 'login@example.com', 'password' => 'password'],
            $this->session,
        );

        expect($this->session->getId())->not->toBe($previousSessionId);
    });

    it('stores the user id in the session', function () {
        (new LoginUseCase)->execute(
            ['email' => 'login@example.com', 'password' => 'password'],
            $this->session,
        );

        expect($this->session->get('user_id'))->toBe($this->user->use_id);
    });

    it('throws an AuthenticationException when the credentials are invalid', function () {
        $previousSessionId = $this->session->getId();

        expect(fn () => (new LoginUseCase)->execute(
            ['email' => 'login@example.com', 'password' => 'wrong-password'],
            $this->session,
        ))->toThrow(AuthenticationException::class);

        expect(Auth::check())->toBeFalse()
            ->and($this->session->getId())->toBe($previousSessionId);
    });
});
