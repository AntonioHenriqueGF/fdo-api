<?php

use App\Models\User;
use App\Modules\Categories\Models\RulesModel;
use App\Modules\Categories\Services\ReprocessRulesService;
use App\Modules\Categories\Services\RuleMatcher;
use App\Modules\Transactions\Models\TransactionsModel;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

/**
 * Builds an in-memory rule with the given ID and pattern.
 */
function makeMatcherRule(int $ruleId, string $pattern): RulesModel
{
    return (new RulesModel)->forceFill([
        'rul_id' => $ruleId,
        'rul_category_id' => 1,
        'rul_pattern' => $pattern,
    ]);
}

describe('rule matcher patterns', function () {

    it('matches a pattern containing a forward slash literally', function () {
        $rule = makeMatcherRule(1, 'PIX/TED');

        expect((new RuleMatcher)->findMatchingRule(collect([$rule]), 'Pix/Ted recebido'))->toBe($rule);
    });

    it('matches a pattern whose forward slash is already escaped', function () {
        $rule = makeMatcherRule(1, 'PIX\/TED');

        expect((new RuleMatcher)->findMatchingRule(collect([$rule]), 'PIX/TED RECEBIDO'))->toBe($rule);
    });

    it('does not match a slash pattern against a different description', function () {
        $rule = makeMatcherRule(1, 'PIX/TED');

        expect((new RuleMatcher)->findMatchingRule(collect([$rule]), 'PIX TED'))->toBeNull();
    });

    it('skips an invalid pattern and keeps evaluating the next rules', function () {
        $invalidRule = makeMatcherRule(1, 'UBER(');
        $validRule = makeMatcherRule(2, 'UBER');

        expect((new RuleMatcher)->findMatchingRule(collect([$invalidRule, $validRule]), 'UBER TRIP'))->toBe($validRule);
    });

    it('reports whether a pattern is a valid regular expression', function (string $pattern, bool $isValid) {
        expect(RuleMatcher::isValidPattern($pattern))->toBe($isValid);
    })->with([
        'plain text' => ['UBER', true],
        'regex' => ['^(IFOOD|RAPPI)', true],
        'forward slash' => ['PIX/TED', true],
        'escaped forward slash' => ['PIX\/TED', true],
        'unclosed group' => ['UBER(', false],
        'unclosed class' => ['[ABC', false],
        'dangling quantifier' => ['*UBER', false],
        'trailing backslash' => ['UBER\\', false],
    ]);
});

describe('rule matching flows with problematic patterns', function () {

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

        $this->insertRule = fn (string $pattern, int $priority): int => DB::table('rules')->insertGetId([
            'rul_user_id' => $this->userId,
            'rul_category_id' => $this->categoryId,
            'rul_pattern' => $pattern,
            'rul_priority' => $priority,
        ]);
    });

    it('imports transactions when a rule pattern contains a forward slash', function () {
        $ruleId = ($this->insertRule)('PIX/TED', 1);

        (new TransactionsModel)->saveTransactions($this->userId, $this->importId, [
            ['date_yyyymmdd' => '2026-07-01', 'amount' => 100.00, 'description' => 'PIX/TED RECEBIDO'],
        ]);

        expect(DB::table('transactions')->value('tra_matched_rule_id'))->toBe($ruleId);
    });

    it('reprocesses transactions when an invalid rule is stored', function () {
        ($this->insertRule)('UBER(', 5);
        $validRuleId = ($this->insertRule)('UBER', 1);

        $transactionId = DB::table('transactions')->insertGetId([
            'tra_user_id' => $this->userId,
            'tra_import_id' => $this->importId,
            'tra_date' => '2026-07-01',
            'tra_description' => 'UBER TRIP',
            'tra_amount' => -10.00,
        ]);

        (new ReprocessRulesService)->reprocessRulesForUser((string) $this->userId);

        expect(DB::table('transactions')->where('tra_id', $transactionId)->value('tra_matched_rule_id'))->toBe($validRuleId);
    });
});
