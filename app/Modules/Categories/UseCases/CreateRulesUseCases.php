<?php

namespace App\Modules\Categories\UseCases;

use App\Modules\Categories\Models\CategoriesModel;
use App\Modules\Categories\Models\RulesModel;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\Auth;

class CreateRulesUseCases
{
    public function __construct(
        private RulesModel $rulesModel,
        private CategoriesModel $categoriesModel
    ) {
        // Constructor can be used for dependency injection if needed
    }

    /**
     * @param  array{pattern: string, priority: int}  $data
     *
     * @throws ModelNotFoundException When the category does not exist or belongs to another user.
     */
    public function execute(int $categoryId, array $data)
    {
        $userId = Auth::id();

        $categoryBelongsToUser = $this->categoriesModel->where('cat_user_id', $userId)
            ->where('cat_id', $categoryId)
            ->exists();

        if (! $categoryBelongsToUser) {
            throw new ModelNotFoundException('Category not found or does not belong to the user.');
        }

        // Primeiro, verifica se não existe uma regra com a mesma descrição para o usuário
        $existingRule = $this->rulesModel->where('rul_user_id', $userId)
            ->where('rul_category_id', $categoryId)
            ->where('rul_pattern', $data['pattern'])
            ->first();

        if ($existingRule) {
            throw new \Exception('A rule with the same description already exists for this user.');
        }

        $rule = $this->rulesModel->create([
            'rul_user_id' => $userId,
            'rul_category_id' => $categoryId,
            'rul_pattern' => $data['pattern'],
            'rul_priority' => $data['priority'],
        ]);

        return $rule->toArray();
    }
}
