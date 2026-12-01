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

    $this->importId = DB::table('imports')->insertGetId([
        'imp_user_id' => $this->user->use_id,
        'imp_file_name' => 'import.csv',
        'imp_file_hash' => 'hash-1',
        'imp_imported_at' => now(),
    ]);

    $this->categoryId = DB::table('categories')->insertGetId([
        'cat_user_id' => $this->user->use_id,
        'cat_description' => 'Transport',
    ]);

    $this->uberRuleId = DB::table('rules')->insertGetId([
        'rul_user_id' => $this->user->use_id,
        'rul_category_id' => $this->categoryId,
        'rul_pattern' => 'UBER',
        'rul_priority' => 1,
    ]);

    $this->taxiRuleId = DB::table('rules')->insertGetId([
        'rul_user_id' => $this->user->use_id,
        'rul_category_id' => $this->categoryId,
        'rul_pattern' => 'TAXI',
        'rul_priority' => 1,
    ]);

    /**
     * Inserts a transaction for the authenticated user.
     */
    $this->insertTransaction = fn (string $description, ?int $ruleId, ?int $categoryId): int => DB::table('transactions')->insertGetId([
        'tra_user_id' => $this->user->use_id,
        'tra_import_id' => $this->importId,
        'tra_date' => '2026-07-01',
        'tra_description' => $description,
        'tra_amount' => -10.00,
        'tra_matched_rule_id' => $ruleId,
        'tra_category_id' => $categoryId,
    ]);

    Sanctum::actingAs($this->user);
});

describe('transactions list filters', function () {

    it('filters transactions by the matched rule', function () {
        $uberTransactionId = ($this->insertTransaction)('UBER TRIP', $this->uberRuleId, $this->categoryId);
        ($this->insertTransaction)('TAXI RIDE', $this->taxiRuleId, $this->categoryId);
        ($this->insertTransaction)('PADARIA', null, null);

        $response = $this->getJson("/api/transactions?rule_id={$this->uberRuleId}");

        $response->assertSuccessful()
            ->assertJsonPath('data.total', 1)
            ->assertJsonCount(1, 'data.rows')
            ->assertJsonPath('data.rows.0.tra_id', $uberTransactionId);
    });

    it('filters transactions by category', function () {
        $otherCategoryId = DB::table('categories')->insertGetId([
            'cat_user_id' => $this->user->use_id,
            'cat_description' => 'Food',
        ]);

        $transportTransactionId = ($this->insertTransaction)('UBER TRIP', $this->uberRuleId, $this->categoryId);
        ($this->insertTransaction)('RESTAURANTE', null, $otherCategoryId);

        $response = $this->getJson("/api/transactions?category_id={$this->categoryId}");

        $response->assertSuccessful()
            ->assertJsonPath('data.total', 1)
            ->assertJsonPath('data.rows.0.tra_id', $transportTransactionId);
    });

    it('rejects a rule that does not exist', function () {
        $this->getJson('/api/transactions?rule_id=999999')
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['rule_id']);
    });
});
