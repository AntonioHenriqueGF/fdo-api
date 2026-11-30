<?php

namespace App\Modules\Categories\Services;

use App\Modules\Categories\Models\RulesModel;
use Illuminate\Support\Collection;

/**
 * Single source of truth for matching transaction descriptions against categorization rules,
 * shared by the import flow and the rules reprocessing flow.
 */
class RuleMatcher
{
    /**
     * Returns the first rule whose pattern matches the description, or null when none matches.
     *
     * The description is uppercased before matching, so rule patterns are expected in uppercase.
     * Rules must already be ordered by priority (highest first).
     *
     * @param  Collection<int, RulesModel>  $rules
     */
    public function findMatchingRule(Collection $rules, ?string $description): ?RulesModel
    {
        if ($description === null) {
            return null;
        }

        $normalizedDescription = mb_strtoupper($description);

        return $rules->first(
            fn (RulesModel $rule): bool => (bool) preg_match("/{$rule->rul_pattern}/", $normalizedDescription)
        );
    }
}
