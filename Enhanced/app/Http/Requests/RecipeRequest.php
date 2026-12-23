<?php

namespace App\Http\Requests;

use App\Rules\RealImage;
use App\Rules\SafeText;
use Illuminate\Validation\Rule;

/** Used for both adding and editing a recipe. */
class RecipeRequest extends StrictRequest
{
    protected function prepareForValidation(): void
    {
        if (is_string($this->difficulty)) {
            $this->merge(['difficulty' => ucfirst(strtolower($this->difficulty))]);
        }
    }

    public function rules(): array
    {
        return [
            'name' => ['required', new SafeText(3, 100)],
            'ingredients' => ['required', new SafeText(3, 2000, true)],
            'instructions' => ['required', new SafeText(10, 5000, true)],
            'cooking_time' => ['required', 'integer', 'between:1,1440'],
            'cuisine_type' => ['required', 'string', Rule::in(config('security.cuisines'))],
            'difficulty' => ['required', 'string', 'in:Easy,Medium,Hard'],
            'categories' => ['required', 'array', 'min:1', 'max:10'],
            'categories.*' => ['integer', 'distinct', 'exists:categories,id'],
            'image' => [$this->isMethod('post') ? 'required' : 'nullable', new RealImage],
        ];
    }
}
