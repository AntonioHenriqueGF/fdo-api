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
     * Rules must already be ordered by priority (highest first). Rules with an invalid pattern are skipped.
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
            fn (RulesModel $rule): bool => self::matches($rule->rul_pattern, $normalizedDescription)
        );
    }

    /**
     * Checks whether the pattern compiles as a regular expression.
     */
    public static function isValidPattern(string $pattern): bool
    {
        return @preg_match(self::toRegex($pattern), '') !== false;
    }

    /**
     * Matches the pattern against the subject, treating an invalid pattern as no match.
     *
     * The error suppression prevents Laravel from turning the compilation warning into an exception.
     */
    private static function matches(string $pattern, string $subject): bool
    {
        return @preg_match(self::toRegex($pattern), $subject) === 1;
    }

    /**
     * Wraps the pattern in "/" delimiters, escaping every "/" that is not already escaped.
     *
     * Walking byte by byte is safe for UTF-8 because "/" and "\" never appear inside multibyte characters.
     */
    private static function toRegex(string $pattern): string
    {
        $regex = '';
        $length = strlen($pattern);

        for ($index = 0; $index < $length; $index++) {
            $character = $pattern[$index];

            if ($character === '\\') {
                $regex .= $character.($pattern[$index + 1] ?? '');
                $index++;

                continue;
            }

            $regex .= $character === '/' ? '\/' : $character;
        }

        return "/{$regex}/";
    }
}
