<?php

namespace App\Http\Requests;

use App\Rules\PersonName;
use App\Rules\RealImage;

class ProfileRequest extends StrictRequest
{
    protected function prepareForValidation(): void
    {
        if (is_string($this->email)) {
            $this->merge(['email' => mb_strtolower(trim($this->email))]);
        }
    }

    public function rules(): array
    {
        return [
            'name' => ['required', new PersonName],
            'email' => ['required', 'string', 'email:rfc', 'max:150', 'unique:users,email,' . (int) $this->route('id')],
            'image' => ['nullable', new RealImage],
            'current_password' => ['nullable', 'string', 'max:200'],
        ];
    }
}
