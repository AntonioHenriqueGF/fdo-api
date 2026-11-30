<?php

namespace App\Modules\Categories\Http\Requests;

use App\Modules\Categories\Services\RuleMatcher;
use Closure;
use Illuminate\Foundation\Http\FormRequest;

class CreateRulesRequest extends FormRequest
{
    /**
     * @return array<string, array<int, mixed>|string>
     */
    public function rules(): array
    {
        return [
            'pattern' => [
                'required',
                'string',
                'max:255',
                function (string $attribute, mixed $value, Closure $fail): void {
                    if (is_string($value) && ! RuleMatcher::isValidPattern($value)) {
                        $fail('The :attribute must be a valid regular expression.');
                    }
                },
            ],
            'priority' => 'required|integer|min:1|max:5',
        ];
    }
}
