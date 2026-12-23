<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Security\AuditLog;
use App\Security\PasswordCheck;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/** Every route here has a permission middleware, see routes/web.php. */
class AdminController extends Controller
{
    public function users()
    {
        return view('admin.users', ['users' => User::orderBy('id')->paginate(25), 'roles' => array_keys(config('security.roles'))]);
    }

    public function updateUser(Request $request, string $id)
    {
        $data = $request->validate([
            'role' => ['required', 'string', Rule::in(array_keys(config('security.roles')))],
            'suspended' => ['nullable', 'in:1'],
            'current_password' => ['required', 'string', 'max:200'],
        ]);
        $target = User::findOrFail($id);
        // An admin cannot change their own role, so there is always at least one admin left.
        abort_if($target->id === auth()->id(), 403);
        // The admin types the password again, so an unlocked computer or a stolen session is not enough.
        PasswordCheck::orFail($request->user(), $data['current_password'], 'current_password');

        $before = $target->role;
        $target->role = $data['role'];
        $target->suspended_at = isset($data['suspended']) ? ($target->suspended_at ?? now()) : null;
        $target->endAllSessions();
        AuditLog::record('role.changed', [
            'user' => $target->id, 'from' => $before, 'to' => $target->role, 'suspended' => $target->suspended_at !== null,
        ]);
        return redirect()->route('admin.users')->with('notice', "$target->name was updated.");
    }

    public function log()
    {
        return view('admin.log', [
            'rows' => DB::table('security_logs')->orderByDesc('id')->paginate(30),
            'broken' => AuditLog::firstBrokenRow(),
        ]);
    }
}
