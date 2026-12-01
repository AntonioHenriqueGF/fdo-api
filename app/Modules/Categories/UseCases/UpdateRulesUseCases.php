<?php

namespace App\Modules\Categories\UseCases;

use App\Modules\Categories\Exceptions\DuplicateEntryException;
use App\Modules\Categories\Models\RulesModel;
use Illuminate\Support\Facades\Auth;

class UpdateRulesUseCases
{
    public function __construct(
        private RulesModel $rulesModel
    ) {
        // Constructor can be used for dependency injection if needed
    }

    public function execute(int $id, array $data): array
    {
        $userId = Auth::id();

        $rule = $this->rulesModel->where('rul_user_id', $userId)
            ->where('rul_id', $id)
            ->first();

        if (! $rule) {
            throw new \RuntimeException('Rule not found or does not belong to the user.');
        }

        $ruleData = [
            'rul_pattern' => $data['pattern'] ?? $rule->rul_pattern,
            'rul_priority' => $data['priority'] ?? $rule->rul_priority,
        ];

        $patternUsedByAnotherRule = $this->rulesModel->where('rul_user_id', $userId)
            ->where('rul_category_id', $rule->rul_category_id)
            ->where('rul_pattern', $ruleData['rul_pattern'])
            ->where('rul_id', '!=', $id)
            ->exists();

        if ($patternUsedByAnotherRule) {
            throw new DuplicateEntryException('A rule with the same pattern already exists in this category.');
        }

        $rule->update($ruleData);

        return $rule->toArray();
    }
}
