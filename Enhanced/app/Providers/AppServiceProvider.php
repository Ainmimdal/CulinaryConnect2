<?php

namespace App\Providers;

use App\Http\Middleware\GuardSession;
use App\Security\QueryFirewall;
use Illuminate\Auth\Events\Login;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(QueryFirewall::class);
    }

    public function boot(): void
    {
        Event::listen(Login::class, function (Login $event) {
            GuardSession::start($event->user);
        });

        // The reset link always uses APP_URL. Building it from the Host header would let an attacker
        // send a victim a real reset email that points to the attacker's own site.
        ResetPassword::createUrlUsing(fn ($user, string $token) => rtrim(config('app.url'), '/')
            . route('password.reset', ['token' => $token, 'email' => $user->getEmailForPasswordReset()], false));

        // @actionToken('recipe.delete', $recipe->id) inside a form
        Blade::directive('actionToken', fn ($arguments) =>
            '<input type="hidden" name="action_token" value="<?php echo \App\Security\ActionToken::make(' . $arguments . '); ?>">');
        // @permitted('users.manage') ... @endpermitted
        Blade::if('permitted', fn (string $permission) => (bool) auth()->user()?->may($permission));
    }
}
