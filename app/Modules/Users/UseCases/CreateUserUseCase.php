<?php

namespace App\Modules\Users\UseCases;

use App\Modules\Users\Exceptions\AuthenticationException;
use App\Modules\Users\Models\UsersModel;
use Illuminate\Contracts\Session\Session;
use Illuminate\Support\Facades\Auth;

class CreateUserUseCase
{
    public function __construct(
        private UsersModel $userModel
    ) {}

    public function execute(array $data, Session $session): mixed
    {
        try {
            $this->userModel->createUser($data);
        } catch (\Exception $e) {
            throw new \RuntimeException('Failed to create user: '.$e->getMessage());
        }

        $credentials = [
            'use_email' => $data['email'],
            'password' => $data['password'],
        ];

        if (! Auth::attempt($credentials)) {
            throw new AuthenticationException;
        }

        $user = Auth::user();

        try {
            if ($session) {
                $session->regenerate();
                $session->put('user_id', $user->getAuthIdentifier());
            }
        } catch (\Exception $e) {
            throw new \RuntimeException('Failed to regenerate session: '.$e->getMessage());
        }

        return $user;
    }
}
