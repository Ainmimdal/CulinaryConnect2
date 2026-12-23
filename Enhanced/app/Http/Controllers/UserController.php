<?php

namespace App\Http\Controllers;

use App\Http\Requests\ProfileRequest;
use App\Models\User;
use App\Rules\StrongPassword;
use App\Security\AuditLog;
use App\Security\PasswordCheck;
use App\Security\PictureStore;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

class UserController extends Controller
{
    /**
     * Display a listing of the resource.
     */
    public function index()
    {
        //
        $userHimSelf = User::find(auth()->id());
        
        return view('profile', compact('userHimSelf'));
    }

    /**
     * Show the form for creating a new resource.
     */
    public function create()
    {
        //
    }

    /**
     * Store a newly created resource in storage.
     */
    public function store(Request $request)
    {
        //
    }

    /**
     * Display the specified resource.
     */
    public function show(string $id)
    {
        //
        $user = User::findOrFail($id);
        $userHimSelf = $user;
        return view('profile' , compact('userHimSelf'));
    }

    /**
     * Show the form for editing the specified resource.
     */
    public function edit(string $id)
    {
        $user = User::findOrFail($id);
        // Users may only open their own edit form (UserPolicy::update).
        Gate::authorize('update', $user);
        return view('edit_profile' , compact('user'));
    }

    /**
     * Update the specified resource in storage.
     */

    public function update(ProfileRequest $request, string $id)
    {
        $user = User::findOrFail($id);
        // Only the account owner may update the profile (UserPolicy::update).
        Gate::authorize('update', $user);

        // Whoever controls the email can reset the password, so changing it needs the password.
        if ($request->validated('email') !== mb_strtolower($user->email)) {
            PasswordCheck::orFail($user, $request->validated('current_password'), 'current_password');
            AuditLog::record('email.changed');
        }
        $user->name = trim($request->validated('name'));
        $user->email = $request->validated('email');
        $oldPicture = null;
        if ($request->hasFile('image')) {
            $oldPicture = $user->image_path;
            $user->image_path = PictureStore::save($request->file('image'), 'profiles');
        }
        $user->save();
        PictureStore::delete('profiles', $oldPicture);

        return redirect()->back()->with('success', 'Profile updated successfully');
    }

    public function updateprofilePrivacy(Request $request, string $id)
    {
        $user = User::findOrFail($id);
        // A user may only change their own password (UserPolicy::update).
        Gate::authorize('update', $user);

        $request->validate([
            'old' => ['required', 'string', 'max:200'],
            'new' => ['required', 'confirmed', new StrongPassword([$user->name, $user->email])],
        ]);
        PasswordCheck::orFail($user, $request->input('old'), 'old');
        if (StrongPassword::wasUsedBefore($user, $request->input('new'))) {
            throw ValidationException::withMessages(['new' => 'You used this password before. Choose a new one.']);
        }

        $user->password = Hash::make($request->input('new'));
        $user->endAllSessions();
        // Every other browser is logged out now. This one stays, with a new session ID.
        $request->session()->regenerate();
        session(['guard.version' => $user->session_version]);
        AuditLog::record('password.changed');

        return redirect()->back()->with('successPassword', 'Password updated. All other devices were logged out.');
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(string $id)
    {
        //
    }
}
