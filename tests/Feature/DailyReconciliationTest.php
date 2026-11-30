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

    $this->importId = DB::table('imports')->insertGetId([
        'imp_user_id' => $this->user->use_id,
        'imp_file_name' => 'import.csv',
        'imp_file_hash' => 'hash-1',
        'imp_imported_at' => now(),
    ]);

    $this->otherImportId = DB::table('imports')->insertGetId([
        'imp_user_id' => $this->otherUser->use_id,
        'imp_file_name' => 'other.csv',
        'imp_file_hash' => 'hash-2',
        'imp_imported_at' => now(),
    ]);

    /**
     * Inserts a transaction for the given user/import.
     */
    $this->insertTransaction = function (int $userId, int $importId, string $date, float $amount): void {
        DB::table('transactions')->insert([
            'tra_user_id' => $userId,
            'tra_import_id' => $importId,
            'tra_date' => $date,
            'tra_description' => 'Transaction',
            'tra_amount' => $amount,
        ]);
    };

    /**
     * Inserts a daily closing balance for the given user/import.
     */
    $this->insertBalance = function (int $userId, int $importId, string $date, float $closingBalance): void {
        DB::table('daily_balances')->insert([
            'dba_user_id' => $userId,
            'dba_import_id' => $importId,
            'dba_date' => $date,
            'dba_closing_balance' => $closingBalance,
        ]);
    };
});

describe('daily reconciliation', function () {

    it('returns only the authenticated user closing balance when another user has a balance on the same date', function () {
        ($this->insertTransaction)($this->user->use_id, $this->importId, '2026-07-01 00:00:00', 60.00);
        ($this->insertTransaction)($this->user->use_id, $this->importId, '2026-07-01 00:00:00', 40.00);
        ($this->insertBalance)($this->user->use_id, $this->importId, '2026-07-01 00:00:00', 1000.00);

        ($this->insertTransaction)($this->otherUser->use_id, $this->otherImportId, '2026-07-01 00:00:00', 999.00);
        ($this->insertBalance)($this->otherUser->use_id, $this->otherImportId, '2026-07-01 00:00:00', 5000.00);

        Sanctum::actingAs($this->user);

        $response = $this->postJson('/api/transactions/reconciliation/daily');

        $response->assertSuccessful();

        expect($response->json('data'))->toBe([
            [
                'tra_date' => '2026-07-01 00:00:00',
                'total_amount' => '100.00',
                'dba_closing_balance' => '1000.00',
            ],
        ]);
    });

    it('does not inflate the daily total when another user has the same closing balance on the same date', function () {
        ($this->insertTransaction)($this->user->use_id, $this->importId, '2026-07-01 00:00:00', 100.00);
        ($this->insertBalance)($this->user->use_id, $this->importId, '2026-07-01 00:00:00', 1000.00);

        ($this->insertBalance)($this->otherUser->use_id, $this->otherImportId, '2026-07-01 00:00:00', 1000.00);

        Sanctum::actingAs($this->user);

        $response = $this->postJson('/api/transactions/reconciliation/daily');

        $response->assertSuccessful();

        expect($response->json('data'))->toBe([
            [
                'tra_date' => '2026-07-01 00:00:00',
                'total_amount' => '100.00',
                'dba_closing_balance' => '1000.00',
            ],
        ]);
    });

    it('ignores dates where only another user has a closing balance', function () {
        ($this->insertTransaction)($this->user->use_id, $this->importId, '2026-07-02 00:00:00', 50.00);

        ($this->insertBalance)($this->otherUser->use_id, $this->otherImportId, '2026-07-02 00:00:00', 5000.00);

        Sanctum::actingAs($this->user);

        $response = $this->postJson('/api/transactions/reconciliation/daily');

        $response->assertSuccessful();

        expect($response->json('data'))->toBe([]);
    });

    it('filters the reconciliation by the given date interval', function () {
        foreach (['2026-07-01', '2026-07-02', '2026-07-03'] as $index => $date) {
            ($this->insertTransaction)($this->user->use_id, $this->importId, "{$date} 00:00:00", 10.00 * ($index + 1));
            ($this->insertBalance)($this->user->use_id, $this->importId, "{$date} 00:00:00", 100.00 * ($index + 1));
        }

        Sanctum::actingAs($this->user);

        $response = $this->postJson('/api/transactions/reconciliation/daily', [
            'date_start' => '2026-07-02',
            'date_end' => '2026-07-02 23:59:59',
        ]);

        $response->assertSuccessful();

        expect($response->json('data'))->toBe([
            [
                'tra_date' => '2026-07-02 00:00:00',
                'total_amount' => '20.00',
                'dba_closing_balance' => '200.00',
            ],
        ]);
    });

    it('rejects an interval where the end date is before the start date', function () {
        Sanctum::actingAs($this->user);

        $this->postJson('/api/transactions/reconciliation/daily', [
            'date_start' => '2026-07-10',
            'date_end' => '2026-07-01',
        ])->assertUnprocessable()->assertJsonValidationErrors(['date_end']);
    });

    it('requires authentication', function () {
        $this->postJson('/api/transactions/reconciliation/daily')->assertUnauthorized();
    });
});
