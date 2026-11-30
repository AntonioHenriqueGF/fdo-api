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

    $this->categoryId = DB::table('categories')->insertGetId([
        'cat_user_id' => $this->user->use_id,
        'cat_description' => 'Transport',
    ]);

    $this->ruleId = DB::table('rules')->insertGetId([
        'rul_user_id' => $this->user->use_id,
        'rul_category_id' => $this->categoryId,
        'rul_pattern' => 'UBER',
        'rul_priority' => 1,
    ]);

    Sanctum::actingAs($this->user);
});

describe('rule pattern validation', function () {

    it('rejects an invalid regular expression when creating a rule', function (string $pattern) {
        $this->postJson("/api/categories/{$this->categoryId}/rules", [
            'pattern' => $pattern,
            'priority' => 1,
        ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['pattern']);

        $this->assertDatabaseMissing('rules', ['rul_pattern' => $pattern]);
    })->with([
        'unclosed group' => ['UBER('],
        'unclosed class' => ['[ABC'],
        'dangling quantifier' => ['*UBER'],
    ]);

    it('rejects an invalid regular expression when updating a rule', function () {
        $this->putJson("/api/categories/{$this->categoryId}/rules/{$this->ruleId}", [
            'pattern' => 'UBER(',
            'priority' => 1,
        ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['pattern']);

        $this->assertDatabaseHas('rules', ['rul_id' => $this->ruleId, 'rul_pattern' => 'UBER']);
    });

    it('accepts a pattern containing a forward slash', function () {
        $this->postJson("/api/categories/{$this->categoryId}/rules", [
            'pattern' => 'PIX/TED',
            'priority' => 1,
        ])->assertCreated();

        $this->assertDatabaseHas('rules', ['rul_pattern' => 'PIX/TED']);
    });
});
