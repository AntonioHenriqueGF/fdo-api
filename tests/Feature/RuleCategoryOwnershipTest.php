<?php

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Laravel\Sanctum\Sanctum;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->user = User::query()->create([
        'use_name' => 'Authenticated User',
        'use_email' => 'auth@example.com',
        'use_password' => Hash::make('password'),
    ]);

    $this->otherUser = User::query()->create([
        'use_name' => 'Other User',
        'use_email' => 'other@example.com',
        'use_password' => Hash::make('password'),
    ]);

    $this->categoryId = DB::table('categories')->insertGetId([
        'cat_user_id' => $this->user->use_id,
        'cat_description' => 'Transport',
    ]);

    $this->otherCategoryId = DB::table('categories')->insertGetId([
        'cat_user_id' => $this->otherUser->use_id,
        'cat_description' => 'Other category',
    ]);

    Sanctum::actingAs($this->user);
});

describe('rule category ownership', function () {

    it('creates a rule in a category owned by the user', function () {
        $this->postJson("/api/categories/{$this->categoryId}/rules", [
            'pattern' => 'UBER',
            'priority' => 1,
        ])
            ->assertCreated()
            ->assertJsonPath('data.rul_category_id', $this->categoryId)
            ->assertJsonPath('data.rul_user_id', $this->user->use_id);
    });

    it('returns 404 when creating a rule in a category of another user', function () {
        $this->postJson("/api/categories/{$this->otherCategoryId}/rules", [
            'pattern' => 'UBER',
            'priority' => 1,
        ])
            ->assertNotFound()
            ->assertJsonPath('status', 'error')
            ->assertJsonPath('message', 'Category not found or does not belong to the user.');

        $this->assertDatabaseMissing('rules', ['rul_category_id' => $this->otherCategoryId]);
    });

    it('returns 404 when creating a rule in a category that does not exist', function () {
        $this->postJson('/api/categories/999999/rules', [
            'pattern' => 'UBER',
            'priority' => 1,
        ])
            ->assertNotFound()
            ->assertJsonPath('status', 'error')
            ->assertJsonPath('message', 'Category not found or does not belong to the user.');

        $this->assertDatabaseCount('rules', 0);
    });
});
