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

    $this->transportId = DB::table('categories')->insertGetId([
        'cat_user_id' => $this->user->use_id,
        'cat_description' => 'Transport',
    ]);

    $this->foodId = DB::table('categories')->insertGetId([
        'cat_user_id' => $this->user->use_id,
        'cat_description' => 'Food',
    ]);

    $this->uberRuleId = DB::table('rules')->insertGetId([
        'rul_user_id' => $this->user->use_id,
        'rul_category_id' => $this->transportId,
        'rul_pattern' => 'UBER',
        'rul_priority' => 1,
    ]);

    $this->taxiRuleId = DB::table('rules')->insertGetId([
        'rul_user_id' => $this->user->use_id,
        'rul_category_id' => $this->transportId,
        'rul_pattern' => 'TAXI',
        'rul_priority' => 1,
    ]);

    Sanctum::actingAs($this->user);
});

describe('duplicate categories', function () {

    it('returns 409 when creating a category with an existing description', function () {
        $this->postJson('/api/categories', ['description' => 'Transport'])
            ->assertConflict()
            ->assertJsonPath('status', 'error')
            ->assertJsonPath('message', 'Category already exists for this user.');

        expect(DB::table('categories')->where('cat_description', 'Transport')->count())->toBe(1);
    });

    it('returns 409 when renaming a category to the description of another one', function () {
        $this->putJson("/api/categories/{$this->foodId}", ['description' => 'Transport'])
            ->assertConflict()
            ->assertJsonPath('status', 'error')
            ->assertJsonPath('message', 'A category with the same description already exists for this user.');

        $this->assertDatabaseHas('categories', ['cat_id' => $this->foodId, 'cat_description' => 'Food']);
    });

    it('allows renaming a category to its own description', function () {
        $this->putJson("/api/categories/{$this->foodId}", ['description' => 'Food'])
            ->assertSuccessful();
    });

    it('allows a category with the same description as one of another user', function () {
        DB::table('categories')->insert([
            'cat_user_id' => $this->otherUser->use_id,
            'cat_description' => 'Health',
        ]);

        $this->postJson('/api/categories', ['description' => 'Health'])
            ->assertCreated();
    });
});

describe('duplicate rules', function () {

    it('returns 409 when creating a rule with an existing pattern in the same category', function () {
        $this->postJson("/api/categories/{$this->transportId}/rules", ['pattern' => 'UBER', 'priority' => 2])
            ->assertConflict()
            ->assertJsonPath('status', 'error')
            ->assertJsonPath('message', 'A rule with the same pattern already exists in this category.');

        expect(DB::table('rules')->where('rul_pattern', 'UBER')->count())->toBe(1);
    });

    it('returns 409 when updating a rule to the pattern of another rule in the same category', function () {
        $this->putJson("/api/categories/{$this->transportId}/rules/{$this->taxiRuleId}", ['pattern' => 'UBER', 'priority' => 1])
            ->assertConflict()
            ->assertJsonPath('status', 'error')
            ->assertJsonPath('message', 'A rule with the same pattern already exists in this category.');

        $this->assertDatabaseHas('rules', ['rul_id' => $this->taxiRuleId, 'rul_pattern' => 'TAXI']);
    });

    it('allows updating a rule keeping its own pattern', function () {
        $this->putJson("/api/categories/{$this->transportId}/rules/{$this->uberRuleId}", ['pattern' => 'UBER', 'priority' => 3])
            ->assertSuccessful()
            ->assertJsonPath('data.rul_priority', 3);
    });

    it('allows the same pattern in a different category', function () {
        $this->postJson("/api/categories/{$this->foodId}/rules", ['pattern' => 'UBER', 'priority' => 1])
            ->assertCreated();
    });
});
