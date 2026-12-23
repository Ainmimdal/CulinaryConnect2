<?php

namespace App\Rules;

use App\Security\ImageInspector;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Http\UploadedFile;

class RealImage implements ValidationRule
{
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        $problem = $value instanceof UploadedFile ? ImageInspector::problem($value) : 'Please choose an image file.';
        if ($problem) {
            $fail($problem);
        }
    }
}
