<?php

namespace App\Models;

use App\Security\PictureStore;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Facades\DB;

class User extends Authenticatable
{
    use HasFactory, Notifiable;

    // role, suspended_at, session_version and two_factor_* are left out on purpose,
    // so they can never be set from a form.
    protected $fillable = [
        'name',
        'email',
        'image_path',
        'password',
    ];

    protected $hidden = [
        'password',
        'remember_token',
        'two_factor_secret',
        'two_factor_recovery',
    ];

    protected $attributes = [
        'role' => 'member',
        'session_version' => 1,
        'two_factor_last_step' => 0,
    ];

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'suspended_at' => 'datetime',
            'password' => 'hashed',
            'two_factor_secret' => 'encrypted',
            'two_factor_recovery' => 'encrypted:array',
        ];
    }

    protected static function booted(): void
    {
        // Remember the hash of every password, so old ones cannot be used again.
        static::saved(function (User $user) {
            if ($user->wasRecentlyCreated || $user->wasChanged('password')) {
                DB::table('password_histories')->insert([
                    'user_id' => $user->id,
                    'password' => $user->getAuthPassword(),
                    'created_at' => now(),
                ]);
            }
        });
    }

    /** Does the role of this user have the permission? Unknown roles and permissions give false. */
    public function may(string $permission): bool
    {
        return in_array($permission, config("security.roles.{$this->role}", []), true);
    }

    /** Saves the user and logs out every browser that is logged in with this account (see GuardSession). */
    public function endAllSessions(): void
    {
        $this->session_version++;
        $this->save();
    }

    public function hasTwoFactor(): bool
    {
        return $this->two_factor_secret !== null;
    }

    public function pictureUrl(): ?string
    {
        return PictureStore::url('profiles', $this->image_path);
    }

    public function favorites()
    {
        return $this->belongsToMany(Recipe::class, 'favorite_recipes', 'user_id', 'recipe_id');
    }

    public function recipes()
    {
        return $this->hasMany(Recipe::class);
    }
}
