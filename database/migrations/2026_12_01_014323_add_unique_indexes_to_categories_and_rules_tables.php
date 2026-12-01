<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     *
     * Aborts before touching the schema when duplicates already exist, listing them so they can be
     * merged manually (they may be referenced by transactions and rules, so they are not deleted here).
     */
    public function up(): void
    {
        $this->ensureNoDuplicates(
            'categories',
            ['cat_user_id', 'cat_description'],
        );

        $this->ensureNoDuplicates(
            'rules',
            ['rul_user_id', 'rul_category_id', 'rul_pattern'],
        );

        Schema::table('categories', function (Blueprint $table) {
            $table->unique(['cat_user_id', 'cat_description'], 'categories_user_description_unique');
        });

        Schema::table('rules', function (Blueprint $table) {
            $table->unique(['rul_user_id', 'rul_category_id', 'rul_pattern'], 'rules_user_category_pattern_unique');
        });
    }

    /**
     * Reverse the migrations.
     *
     * MySQL drops the implicit index of a foreign key once another index starts with the same column,
     * so the unique index ends up backing the user foreign key. A plain index is recreated first
     * (unless a previous rollback already left it there), otherwise dropping the unique index fails with error 1553.
     */
    public function down(): void
    {
        $rulesHasUserIndex = Schema::hasIndex('rules', 'rules_rul_user_id_index');

        Schema::table('rules', function (Blueprint $table) use ($rulesHasUserIndex) {
            if (! $rulesHasUserIndex) {
                $table->index('rul_user_id', 'rules_rul_user_id_index');
            }

            $table->dropUnique('rules_user_category_pattern_unique');
        });

        $categoriesHasUserIndex = Schema::hasIndex('categories', 'categories_cat_user_id_index');

        Schema::table('categories', function (Blueprint $table) use ($categoriesHasUserIndex) {
            if (! $categoriesHasUserIndex) {
                $table->index('cat_user_id', 'categories_cat_user_id_index');
            }

            $table->dropUnique('categories_user_description_unique');
        });
    }

    /**
     * Throws when the table has rows sharing the same values for the given columns.
     *
     * @param  array<int, string>  $columns
     */
    private function ensureNoDuplicates(string $table, array $columns): void
    {
        $duplicates = DB::table($table)
            ->select($columns)
            ->selectRaw('COUNT(*) as occurrences')
            ->groupBy($columns)
            ->havingRaw('COUNT(*) > 1')
            ->get();

        if ($duplicates->isEmpty()) {
            return;
        }

        throw new RuntimeException(sprintf(
            'Não é possível criar o índice único em "%s" (%s): existem %d grupo(s) duplicado(s). Unifique-os antes de rodar a migration: %s',
            $table,
            implode(', ', $columns),
            $duplicates->count(),
            $duplicates->toJson(),
        ));
    }
};
