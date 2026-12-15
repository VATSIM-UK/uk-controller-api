<?php

namespace App\Providers;

use App\Http\Livewire\CurrentStandRequest;
use App\Http\Livewire\DepartureStandFinderForm;
use App\Http\Livewire\RequestAStandForm;
use App\Http\Livewire\StandPredictorForm;
use App\Models\User\RoleKeys;
use App\Models\User\User;
use App\Services\SectorfileService;
use App\SocialiteProviders\CoreProvider;
use Bugsnag\BugsnagLaravel\Facades\Bugsnag;
use Filament\Facades\Filament;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rule;
use Laravel\Passport\Passport;
use Laravel\Socialite\Contracts\Factory;
use Livewire\Livewire;
use Opcodes\LogViewer\Facades\LogViewer;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Bootstrap any application services.
     *
     * @return void
     */
    public function boot()
    {
        // Passport 13 defaults to UUID client IDs; this app uses integer IDs.
        Passport::$clientUuids = false;

        // Passport 13 validates the OAuth key file permissions (600 private / 660 public)
        // and refuses to start the OAuth servers otherwise. The deployed key files are
        // not guaranteed to be that strict, so don't enforce the check here.
        Passport::$validateKeyPermissions = false;

        Bugsnag::registerCallback(function ($report) {
            if (Auth::check()) {
                $user = Auth::user();

                $report->setUser([
                    'id' => $user->id,
                    'name' => $user->name,
                ]);
            }
        });

        Rule::macro('latitudeString', function () {
            return 'regex:'.SectorfileService::SECTORFILE_LATITUDE_REGEX;
        });

        Rule::macro('longitudeString', function () {
            return 'regex:'.SectorfileService::SECTORFILE_LONGITUDE_REGEX;
        });

        // Register our custom VATSIM UK Core SSO Socialite Provider
        $socialite = $this->app->make(Factory::class);
        $socialite->extend(
            'vatsimuk',
            function ($app) use ($socialite) {
                $config = $app['config']['services.vatsim_uk_core'];
                $config['redirect'] = route('auth.login.callback');

                return $socialite->buildProvider(CoreProvider::class, $config);
            }
        );

        // Filament styling
        Filament::serving(function () {
            Filament::registerNavigationGroups(
                [
                    'Preferences',
                    'Airline',
                    'Airfield',
                    'Controller',
                    'Enroute',
                    'Intention Codes',
                    'Squawk Ranges',
                    'Plugin',
                    'Administration',
                    'Documentation',
                ]
            );
        });

        // Livewire
        Livewire::component('request-a-stand-form', RequestAStandForm::class);
        Livewire::component('current-stand-request', CurrentStandRequest::class);
        Livewire::component('stand-predictor-form', StandPredictorForm::class);
        Livewire::component('departure-stand-finder-form', DepartureStandFinderForm::class);

        // Hoppie ACARS must limit requests to 1 every 10+ seconds
        RateLimiter::for('hoppie', fn () => Limit::perMinute(5));

        RateLimiter::for('hoppie-stations', fn () => Limit::perMinute(60));

        // Log Viewer is restricted to the web team, matching Horizon access.
        Gate::define('viewLogViewer', function (User $user) {
            return $user->hasRole(RoleKeys::WEB_TEAM);
        });

        LogViewer::auth(function ($request) {
            return $request->user()?->hasRole(RoleKeys::WEB_TEAM) ?? false;
        });
    }
}
