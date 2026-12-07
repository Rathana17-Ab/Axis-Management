<?php

namespace App\Providers;

use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        Schema::defaultStringLength(191);

        // One password rule for every place a password is chosen: 8+ characters, upper and lower case, a number and a symbol.
        Password::defaults(fn (): Password => Password::min(8)->mixedCase()->numbers()->symbols());

        // migrate:fresh, migrate:refresh, migrate:reset and db:wipe erase every record, so they are blocked
        // everywhere except the test suite, which runs on a throwaway in-memory database.
        DB::prohibitDestructiveCommands(! $this->app->runningUnitTests());

        // This helper is not available on every installed Laravel version.
        if (method_exists(Schema::getFacadeRoot(), 'useNativeSchemaOperationsIfPossible')) {
            Schema::useNativeSchemaOperationsIfPossible();
        }

        RateLimiter::for('login', function (Request $request): array {
            $email = $request->input('email');
            $normalizedEmail = Str::transliterate(Str::lower(is_string($email) ? trim($email) : ''));

            return [
                Limit::perMinute(6)->by('email:'.$normalizedEmail.'|'.$request->ip()),
                Limit::perMinute(30)->by('ip:'.$request->ip()),
            ];
        });

        RateLimiter::for('invitation', fn (Request $request): Limit => Limit::perMinute(10)->by('invitation:'.$request->ip()));

        // One resend per person per minute, so an invite email cannot be used to spam an inbox.
        RateLimiter::for('invitation-resend', fn (Request $request): Limit => Limit::perMinute(1)->by('invitation-resend:'.($request->route('user')?->id ?? $request->ip())));

        RateLimiter::for('password-reset', function (Request $request): array {
            $email = $request->input('email');
            $normalizedEmail = Str::transliterate(Str::lower(is_string($email) ? trim($email) : ''));

            return [
                Limit::perMinute(5)->by('password-reset:'.$normalizedEmail.'|'.$request->ip()),
                Limit::perMinute(20)->by('password-reset-ip:'.$request->ip()),
            ];
        });
    }
}
