<?php

namespace App\Http\Requests;

use App\Security\AuditLog;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

/**
 * Base for our form requests. It refuses any field the form does not have, so somebody who adds
 * role=admin or user_id=1 to a request gets an error and a line in the security log.
 */
abstract class StrictRequest extends FormRequest
{
    private const ALWAYS_ALLOWED = ['_token', '_method', 'action_token'];

    abstract public function rules(): array;

    public function authorize(): bool
    {
        return true; // who may do what is decided by the policies and the permission middleware
    }

    public function after(): array
    {
        return [function (Validator $validator) {
            $known = array_map(fn ($key) => explode('.', $key)[0], array_keys($this->rules()));
            $extra = array_diff(array_keys($this->all()), $known, self::ALWAYS_ALLOWED);
            if ($extra) {
                AuditLog::record('input.unexpected_field', ['path' => $this->path(), 'fields' => array_values($extra)]);
                $validator->errors()->add('form', 'The form contains fields that are not allowed.');
            }
        }];
    }
}
