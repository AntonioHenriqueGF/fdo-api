<?php

use App\Models\User;
use App\Modules\Categories\UseCases\CreateCategoriesUseCases;
use App\Modules\Categories\UseCases\CreateRulesUseCases;
use App\Modules\Categories\UseCases\DeleteCategoriesUseCases;
use App\Modules\Categories\UseCases\DeleteRulesUseCases;
use App\Modules\Categories\UseCases\ListCategoriesUseCases;
use App\Modules\Categories\UseCases\ListRulesUseCases;
use App\Modules\Categories\UseCases\ReprocessRulesUseCases;
use App\Modules\Categories\UseCases\UpdateCategoriesUseCases;
use App\Modules\Categories\UseCases\UpdateCategoryIncomeUseCases;
use App\Modules\Categories\UseCases\UpdateRulesUseCases;
use App\Modules\Imports\UseCases\DeleteImportUseCase;
use App\Modules\Imports\UseCases\ImportFileUseCase;
use App\Modules\Imports\UseCases\ListImportsUseCase;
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

    $this->otherImportId = DB::table('imports')->insertGetId([
        'imp_user_id' => $this->otherUser->use_id,
        'imp_file_name' => 'other.csv',
        'imp_file_hash' => 'hash-other',
        'imp_imported_at' => now(),
    ]);

    $this->otherCategoryId = DB::table('categories')->insertGetId([
        'cat_user_id' => $this->otherUser->use_id,
        'cat_description' => 'Other category',
    ]);

    $this->otherRuleId = DB::table('rules')->insertGetId([
        'rul_user_id' => $this->otherUser->use_id,
        'rul_category_id' => $this->otherCategoryId,
        'rul_pattern' => 'OTHER',
        'rul_priority' => 1,
    ]);

    Sanctum::actingAs($this->user);
});

describe('not found responses', function () {

    it('returns 404 when deleting an import that does not exist', function () {
        $this->deleteJson('/api/import/999999')
            ->assertNotFound()
            ->assertJsonPath('status', 'error')
            ->assertJsonPath('message', 'Import not found.');
    });

    it('returns 404 when deleting an import of another user and keeps it', function () {
        $this->deleteJson("/api/import/{$this->otherImportId}")
            ->assertNotFound()
            ->assertJsonPath('status', 'error');

        $this->assertDatabaseHas('imports', ['imp_id' => $this->otherImportId]);
    });

    it('returns 404 when deleting a category of another user and keeps it', function () {
        $this->deleteJson("/api/categories/{$this->otherCategoryId}")
            ->assertNotFound()
            ->assertJsonPath('status', 'error')
            ->assertJsonPath('message', 'Category not found or does not belong to the user.');

        $this->assertDatabaseHas('categories', ['cat_id' => $this->otherCategoryId]);
    });

    it('returns 404 when updating a category of another user', function () {
        $this->putJson("/api/categories/{$this->otherCategoryId}", ['description' => 'Hijacked'])
            ->assertNotFound()
            ->assertJsonPath('status', 'error')
            ->assertJsonPath('message', 'Category not found or does not belong to the user.');

        $this->assertDatabaseHas('categories', [
            'cat_id' => $this->otherCategoryId,
            'cat_description' => 'Other category',
        ]);
    });

    it('returns 404 when updating the income flag of a category of another user', function () {
        $this->patchJson("/api/categories/{$this->otherCategoryId}/income", ['cat_is_income' => true])
            ->assertNotFound()
            ->assertJsonPath('status', 'error')
            ->assertJsonPath('message', 'Category not found or does not belong to the user.');
    });

    it('returns 404 when deleting a rule of another user and keeps it', function () {
        $this->deleteJson("/api/categories/{$this->otherCategoryId}/rules/{$this->otherRuleId}")
            ->assertNotFound()
            ->assertJsonPath('status', 'error')
            ->assertJsonPath('message', 'Rule not found or does not belong to the user.');

        $this->assertDatabaseHas('rules', ['rul_id' => $this->otherRuleId]);
    });

    it('returns 404 when updating a rule of another user', function () {
        $this->putJson("/api/categories/{$this->otherCategoryId}/rules/{$this->otherRuleId}", [
            'pattern' => 'HIJACKED',
            'priority' => 5,
        ])
            ->assertNotFound()
            ->assertJsonPath('status', 'error')
            ->assertJsonPath('message', 'Rule not found or does not belong to the user.');

        $this->assertDatabaseHas('rules', [
            'rul_id' => $this->otherRuleId,
            'rul_pattern' => 'OTHER',
        ]);
    });
});

describe('unexpected error responses', function () {

    it('returns 500 when listing categories fails unexpectedly', function () {
        $this->mock(ListCategoriesUseCases::class)
            ->shouldReceive('execute')
            ->andThrow(new Exception('Database is down'));

        $this->getJson('/api/categories')
            ->assertInternalServerError()
            ->assertJsonPath('status', 'error');
    });

    it('returns 500 when a category action fails unexpectedly', function (string $useCase, string $method, string $uri, array $payload) {
        $this->mock($useCase)
            ->shouldReceive('execute')
            ->andThrow(new Exception('Database is down'));

        $this->json($method, $uri, $payload)
            ->assertInternalServerError()
            ->assertJsonPath('status', 'error');
    })->with([
        'delete' => [DeleteCategoriesUseCases::class, 'DELETE', '/api/categories/1', []],
        'update' => [UpdateCategoriesUseCases::class, 'PUT', '/api/categories/1', ['description' => 'New']],
        'update income' => [UpdateCategoryIncomeUseCases::class, 'PATCH', '/api/categories/1/income', ['cat_is_income' => true]],
    ]);

    it('returns 500 when a rule or import action fails unexpectedly', function (string $useCase, string $method, string $uri, array $payload) {
        $this->mock($useCase)
            ->shouldReceive('execute')
            ->andThrow(new Exception('Database is down'));

        $this->json($method, $uri, $payload)
            ->assertInternalServerError()
            ->assertJsonPath('status', 'error');
    })->with([
        'create category' => [CreateCategoriesUseCases::class, 'POST', '/api/categories', ['description' => 'New']],
        'list rules' => [ListRulesUseCases::class, 'GET', '/api/categories/1/rules', []],
        'create rule' => [CreateRulesUseCases::class, 'POST', '/api/categories/1/rules', ['pattern' => 'UBER', 'priority' => 1]],
        'delete rule' => [DeleteRulesUseCases::class, 'DELETE', '/api/categories/1/rules/1', []],
        'update rule' => [UpdateRulesUseCases::class, 'PUT', '/api/categories/1/rules/1', ['pattern' => 'UBER', 'priority' => 1]],
        'reprocess rules' => [ReprocessRulesUseCases::class, 'POST', '/api/reprocess-rules', []],
        'import file' => [ImportFileUseCase::class, 'POST', '/api/import', [
            'fileName' => 'file.csv',
            'fileHash' => 'abc123',
            'normalized' => [['amount' => 10, 'date_yyyymmdd' => '2026-07-01', 'description' => 'Item']],
        ]],
        'list imports' => [ListImportsUseCase::class, 'GET', '/api/import', []],
        'delete import' => [DeleteImportUseCase::class, 'DELETE', '/api/import/1', []],
    ]);

    it('returns 400 without leaking the status code as data when the import has invalid arguments', function () {
        $this->mock(ImportFileUseCase::class)
            ->shouldReceive('execute')
            ->andThrow(new InvalidArgumentException('Invalid file'));

        $this->postJson('/api/import', [
            'fileName' => 'file.csv',
            'fileHash' => 'abc123',
            'normalized' => [
                ['amount' => 10, 'date_yyyymmdd' => '2026-07-01', 'description' => 'Item'],
            ],
        ])
            ->assertBadRequest()
            ->assertJsonPath('status', 'error')
            ->assertJsonPath('message', 'Invalid argument: Invalid file')
            ->assertJsonPath('data', null);
    });
});
