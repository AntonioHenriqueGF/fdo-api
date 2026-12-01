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

    $importId = DB::table('imports')->insertGetId([
        'imp_user_id' => $this->user->use_id,
        'imp_file_name' => 'import.csv',
        'imp_file_hash' => 'hash-1',
        'imp_imported_at' => now(),
    ]);

    $otherImportId = DB::table('imports')->insertGetId([
        'imp_user_id' => $this->otherUser->use_id,
        'imp_file_name' => 'other.csv',
        'imp_file_hash' => 'hash-2',
        'imp_imported_at' => now(),
    ]);

    $this->transactionId = DB::table('transactions')->insertGetId([
        'tra_user_id' => $this->user->use_id,
        'tra_import_id' => $importId,
        'tra_date' => '2026-07-01 00:00:00',
        'tra_description' => 'UBER TRIP',
        'tra_amount' => -10.00,
    ]);

    $this->otherTransactionId = DB::table('transactions')->insertGetId([
        'tra_user_id' => $this->otherUser->use_id,
        'tra_import_id' => $otherImportId,
        'tra_date' => '2026-07-01 00:00:00',
        'tra_description' => 'OTHER',
        'tra_amount' => -99.00,
    ]);

    $this->balanceId = DB::table('daily_balances')->insertGetId([
        'dba_user_id' => $this->user->use_id,
        'dba_import_id' => $importId,
        'dba_date' => '2026-07-01 00:00:00',
        'dba_closing_balance' => 1000.00,
    ]);

    $this->otherBalanceId = DB::table('daily_balances')->insertGetId([
        'dba_user_id' => $this->otherUser->use_id,
        'dba_import_id' => $otherImportId,
        'dba_date' => '2026-07-01 00:00:00',
        'dba_closing_balance' => 5000.00,
    ]);

    Sanctum::actingAs($this->user);
});

describe('transaction update', function () {

    it('returns the transaction when the values are the same as the stored ones', function () {
        $this->putJson("/api/transactions/{$this->transactionId}", [
            'tra_description' => 'UBER TRIP',
            'tra_amount' => -10.00,
            'tra_date' => '2026-07-01 00:00:00',
        ])
            ->assertSuccessful()
            ->assertJsonPath('data.tra_id', $this->transactionId)
            ->assertJsonPath('data.tra_description', 'UBER TRIP');
    });

    it('returns the unchanged transaction when the payload is empty', function () {
        $this->putJson("/api/transactions/{$this->transactionId}", [])
            ->assertSuccessful()
            ->assertJsonPath('data.tra_id', $this->transactionId)
            ->assertJsonPath('data.tra_description', 'UBER TRIP');
    });

    it('updates the transaction when the values change', function () {
        $this->putJson("/api/transactions/{$this->transactionId}", ['tra_description' => 'TAXI RIDE'])
            ->assertSuccessful()
            ->assertJsonPath('data.tra_description', 'TAXI RIDE');

        $this->assertDatabaseHas('transactions', ['tra_id' => $this->transactionId, 'tra_description' => 'TAXI RIDE']);
    });

    it('does not update a transaction of another user', function () {
        $this->putJson("/api/transactions/{$this->otherTransactionId}", ['tra_description' => 'HIJACKED'])
            ->assertBadRequest()
            ->assertJsonPath('status', 'error');

        $this->assertDatabaseHas('transactions', ['tra_id' => $this->otherTransactionId, 'tra_description' => 'OTHER']);
    });
});

describe('daily balance update', function () {

    it('returns the balance when the values are the same as the stored ones', function () {
        $this->putJson("/api/daily-balances/{$this->balanceId}", [
            'dba_date' => '2026-07-01 00:00:00',
            'dba_closing_balance' => 1000.00,
        ])
            ->assertSuccessful()
            ->assertJsonPath('data.dba_id', $this->balanceId)
            ->assertJsonPath('data.dba_closing_balance', '1000.00');
    });

    it('returns the unchanged balance when the payload is empty', function () {
        $this->putJson("/api/daily-balances/{$this->balanceId}", [])
            ->assertSuccessful()
            ->assertJsonPath('data.dba_id', $this->balanceId)
            ->assertJsonPath('data.dba_closing_balance', '1000.00');
    });

    it('updates the balance when the values change', function () {
        $this->putJson("/api/daily-balances/{$this->balanceId}", ['dba_closing_balance' => 1500.00])
            ->assertSuccessful()
            ->assertJsonPath('data.dba_closing_balance', '1500.00');
    });

    it('does not update a balance of another user', function () {
        $this->putJson("/api/daily-balances/{$this->otherBalanceId}", ['dba_closing_balance' => 1.00])
            ->assertBadRequest()
            ->assertJsonPath('status', 'error');

        $this->assertDatabaseHas('daily_balances', ['dba_id' => $this->otherBalanceId, 'dba_closing_balance' => 5000.00]);
    });
});
