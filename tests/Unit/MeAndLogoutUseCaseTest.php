<?php

use App\Models\User;
use App\Modules\Users\Exceptions\AuthenticationException;
use App\Modules\Users\UseCases\LogoutUseCase;
use App\Modules\Users\UseCases\MeUseCase;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Session\ArraySessionHandler;
use Illuminate\Session\Store;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

beforeEach(function () {
    $this->user = User::query()->create([
        'use_name' => 'Session User',
        'use_email' => 'session@example.com',
        'use_password' => Hash::make('password'),
    ]);
});

describe('MeUseCase', function () {

    it('returns the authenticated user', function () {
        Auth::login($this->user);

        $user = (new MeUseCase)->execute();

        expect($user->use_id)->toBe($this->user->use_id);
    });

    it('throws an AuthenticationException when there is no authenticated user', function () {
        expect(fn () => (new MeUseCase)->execute())->toThrow(AuthenticationException::class);
    });
});

describe('LogoutUseCase', function () {

    it('logs the user out, invalidates the session and regenerates the CSRF token', function () {
        $session = new Store('test', new ArraySessionHandler(120));
        $session->start();
        $session->put('user_id', $this->user->use_id);

        $request = Request::create('/api/logout', 'POST');
        $request->setLaravelSession($session);

        Auth::guard('web')->login($this->user);

        $previousSessionId = $session->getId();
        $previousToken = $session->token();

        (new LogoutUseCase)->execute($request);

        expect(Auth::guard('web')->check())->toBeFalse()
            ->and($session->getId())->not->toBe($previousSessionId)
            ->and($session->has('user_id'))->toBeFalse()
            ->and($session->token())->not->toBe($previousToken);
    });
});
