<?php

namespace App\Http\Requests;

use App\Rules\SafeText;
use Illuminate\Validation\Rule;

class SearchRequest extends StrictRequest
{
    protected function prepareForValidation(): void
    {
        if (is_string($this->level)) {
            $this->merge(['level' => ucfirst(strtolower($this->level))]);
        }
    }

    public function rules(): array
    {
        return [
            'category' => ['nullable', 'integer', 'min:1'],
            'cuisine_type' => ['nullable', 'string', Rule::in(config('security.cuisines'))],
            'ingredients' => ['nullable', new SafeText(1, 100)],
            'cooking_time' => ['nullable', 'string', 'in:30,30_to_60,60'],
            'level' => ['nullable', 'string', 'in:Easy,Medium,Hard'],
        ];
    }
}
