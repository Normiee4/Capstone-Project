<?php

namespace App\Providers;

use App\Models\User;
use App\Modules\OrderTracking\Services\DealSource;
use App\Modules\OrderTracking\Services\RegistryDealSource;
use App\Support\Action;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->bind(DealSource::class, RegistryDealSource::class);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        RateLimiter::for('api', function (Request $request) {
            return Limit::perMinute(60)->by($request->user()?->id ?: $request->ip());
        });

        RateLimiter::for('login', function (Request $request) {
            return Limit::perMinute(5)->by($request->input('email').'|'.$request->ip());
        });

        // The API has no web route named password.reset; link to the frontend page instead.
        ResetPassword::createUrlUsing(fn (User $user, string $token) => config('app.frontend_url').'/reset-password?'.http_build_query([
            'token' => $token,
            'email' => $user->getEmailForPasswordReset(),
        ]));

        RateLimiter::for('bitrix24', fn (Request $request) => Limit::perMinute(60)->by($request->ip()));

        foreach (Action::all() as $action) {
            Gate::define($action, function (User $user, ?Model $target = null) use ($action) {

                // Pass the action name and the optional target model to your RBAC system
                return $user->hasAction($action, $target);

            });
        }
    }
}
