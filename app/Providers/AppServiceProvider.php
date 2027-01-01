<?php

namespace App\Providers;

use App\Support\CurrentIndustry;
use App\Support\Terminology;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Str;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->scoped(CurrentIndustry::class);
        $this->app->scoped(Terminology::class);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        Model::preventLazyLoading(! $this->app->isProduction());

        // Text in the words of the current industry: @term('Work order').
        Blade::directive('term', fn (string $text): string => "<?php echo e(app(\App\Support\Terminology::class)->translate({$text})); ?>");

        RateLimiter::for('login', fn (Request $request): Limit => Limit::perMinute(5)->by(
            Str::lower($request->string('email')->toString()).'|'.$request->ip()
        ));

        RateLimiter::for('register', fn (Request $request): Limit => Limit::perMinute(10)->by($request->ip()));
    }
}
