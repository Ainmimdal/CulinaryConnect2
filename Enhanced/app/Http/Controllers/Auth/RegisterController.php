<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Rules\PersonName;
use App\Rules\StrongPassword;
use App\Security\AuditLog;
use Illuminate\Foundation\Auth\RegistersUsers;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Validator;

class RegisterController extends Controller
{
    use RegistersUsers;

    protected $redirectTo = '/';

    public function __construct()
    {
        $this->middleware('guest');
    }

    protected function validator(array $data)
    {
        $personal = array_filter([$data['name'] ?? null, $data['email'] ?? null], 'is_string');
        $data['email'] = is_string($data['email'] ?? null) ? mb_strtolower(trim($data['email'])) : null;

        return Validator::make($data, [
            'name' => ['required', new PersonName],
            'email' => ['required', 'string', 'email:rfc', 'max:150', 'unique:users'],
            'password' => ['required', 'confirmed', new StrongPassword($personal)],
        ]);
    }

    protected function create(array $data)
    {
        // Only these three fields are used. A role sent by the browser is ignored, new users are always "member".
        $user = User::create([
            'name' => trim($data['name']),
            'email' => mb_strtolower(trim($data['email'])),
            'password' => Hash::make($data['password']),
        ]);
        AuditLog::record('account.created', [], $user->id);
        return $user;
    }
}
