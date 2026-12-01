<?php

use App\Models\User;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->userId = User::query()->create([
        'use_name' => 'Owner',
        'use_email' => 'owner@example.com',
        'use_password' => Hash::make('password'),
    ])->use_id;

    $this->otherUserId = User::query()->create([
        'use_name' => 'Other User',
        'use_email' => 'other@example.com',
        'use_password' => Hash::make('password'),
    ])->use_id;

    $this->categoryId = DB::table('categories')->insertGetId([
        'cat_user_id' => $this->userId,
        'cat_description' => 'Transport',
    ]);

    DB::table('rules')->insert([
        'rul_user_id' => $this->userId,
        'rul_category_id' => $this->categoryId,
        'rul_pattern' => 'UBER',
        'rul_priority' => 1,
    ]);
});

describe('categories unique constraint', function () {

    it('rejects a duplicate description for the same user', function (string $description) {
        expect(fn () => DB::table('categories')->insert([
            'cat_user_id' => $this->userId,
            'cat_description' => $description,
        ]))->toThrow(UniqueConstraintViolationException::class);
    })->with([
        'same case' => ['Transport'],
        'different case' => ['transport'],
    ]);

    it('allows the same description for another user', function () {
        DB::table('categories')->insert([
            'cat_user_id' => $this->otherUserId,
            'cat_description' => 'Transport',
        ]);

        expect(DB::table('categories')->where('cat_description', 'Transport')->count())->toBe(2);
    });
});

describe('rules unique constraint', function () {

    it('rejects a duplicate pattern in the same category', function () {
        expect(fn () => DB::table('rules')->insert([
            'rul_user_id' => $this->userId,
            'rul_category_id' => $this->categoryId,
            'rul_pattern' => 'UBER',
            'rul_priority' => 5,
        ]))->toThrow(UniqueConstraintViolationException::class);
    });

    it('allows the same pattern in another category', function () {
        $foodId = DB::table('categories')->insertGetId([
            'cat_user_id' => $this->userId,
            'cat_description' => 'Food',
        ]);

        DB::table('rules')->insert([
            'rul_user_id' => $this->userId,
            'rul_category_id' => $foodId,
            'rul_pattern' => 'UBER',
            'rul_priority' => 1,
        ]);

        expect(DB::table('rules')->where('rul_pattern', 'UBER')->count())->toBe(2);
    });
});
