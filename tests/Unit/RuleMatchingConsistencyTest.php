<?php

use App\Models\User;
use App\Modules\Categories\Services\ReprocessRulesService;
use App\Modules\Transactions\Models\TransactionsModel;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

beforeEach(function () {
    $user = User::query()->create([
        'use_name' => 'Owner',
        'use_email' => 'owner@example.com',
        'use_password' => Hash::make('password'),
    ]);

    $this->userId = $user->use_id;

    $this->importId = DB::table('imports')->insertGetId([
        'imp_user_id' => $this->userId,
        'imp_file_name' => 'import.csv',
        'imp_file_hash' => 'hash-owner',
        'imp_imported_at' => now(),
    ]);

    $this->categoryId = DB::table('categories')->insertGetId([
        'cat_user_id' => $this->userId,
        'cat_description' => 'Category',
    ]);

    /**
     * Creates a rule for the owner and returns its ID.
     */
    $this->createRule = fn (string $pattern): int => DB::table('rules')->insertGetId([
        'rul_user_id' => $this->userId,
        'rul_category_id' => $this->categoryId,
        'rul_pattern' => $pattern,
        'rul_priority' => 1,
    ]);

    /**
     * Saves a transaction through the import flow and returns the matched rule ID.
     */
    $this->matchOnImport = function (string $description): ?int {
        (new TransactionsModel)->saveTransactions($this->userId, $this->importId, [
            ['date_yyyymmdd' => '2026-07-01', 'amount' => -10.00, 'description' => $description],
        ]);

        return DB::table('transactions')->orderByDesc('tra_id')->value('tra_matched_rule_id');
    };

    /**
     * Inserts an uncategorized transaction, reprocesses the rules and returns the matched rule ID.
     */
    $this->matchOnReprocess = function (string $description): ?int {
        $transactionId = DB::table('transactions')->insertGetId([
            'tra_user_id' => $this->userId,
            'tra_import_id' => $this->importId,
            'tra_date' => '2026-07-01',
            'tra_description' => $description,
            'tra_amount' => -10.00,
        ]);

        (new ReprocessRulesService)->reprocessRulesForUser((string) $this->userId);

        return DB::table('transactions')->where('tra_id', $transactionId)->value('tra_matched_rule_id');
    };
});

describe('rule matching consistency between import and reprocess', function () {

    it('matches the same rule in both flows', function (string $pattern, string $description) {
        ($this->createRule)($pattern);

        $importMatch = ($this->matchOnImport)($description);

        DB::table('transactions')->delete();

        $reprocessMatch = ($this->matchOnReprocess)($description);

        expect($reprocessMatch)->toBe($importMatch);
    })->with([
        'uppercase description' => ['UBER', 'UBER TRIP 123'],
        'mixed case description' => ['UBER', 'Uber Trip 123'],
        'lowercase description' => ['UBER', 'uber trip 123'],
        'accented description' => ['SÃO JOÃO', 'Padaria São João'],
        'lowercase pattern and description' => ['uber', 'uber trip 123'],
        'no match' => ['NETFLIX', 'Uber Trip 123'],
    ]);

    it('matches an uppercase pattern against a mixed case description when reprocessing', function () {
        $ruleId = ($this->createRule)('UBER');

        expect(($this->matchOnReprocess)('Uber Trip 123'))->toBe($ruleId);
    });
});
