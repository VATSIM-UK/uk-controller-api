<?php

namespace App\Providers\Filament;

use App\Filament\Pages\Login;
use App\Filament\Widgets\ArrivalsBoard;
use App\Filament\Widgets\MyRoles;
use App\Filament\Widgets\MyStatus;
use Filament\Enums\ThemeMode;
use Filament\Http\Middleware\Authenticate;
use Filament\Http\Middleware\DisableBladeIconComponents;
use Filament\Http\Middleware\DispatchServingFilamentEvent;
use Filament\Navigation\NavigationItem;
use Filament\Pages\Dashboard;
use Filament\Panel;
use Filament\PanelProvider;
use Filament\Support\Colors\Color;
use Filament\View\PanelsRenderHook;
use Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse;
use Illuminate\Cookie\Middleware\EncryptCookies;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Illuminate\Session\Middleware\AuthenticateSession;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\View\Middleware\ShareErrorsFromSession;

class AdminPanelProvider extends PanelProvider
{
    private const VATSIM_UK_DARK_BLUE = [
        50 => '#3378cd',
        100 => '#2c6ab6',
        200 => '#265d9f',
        300 => '#215089',
        400 => '#1c4373',
        500 => '#17375E',
        600 => '#022b50',
        700 => '#001f43',
        800 => '#001436',
        900 => '#000000',
    ];

    private const VATSIM_UK_LIGHT_BLUE = [
        50 => '#8dd8f6',
        100 => '#78cdf1',
        200 => '#62c3ec',
        300 => '#006192',
        400 => '#48b8e8',
        500 => '#007aab',
        600 => '#007aab',
        700 => '#005888',
        800 => '#00325e',
        900 => '#000000',
    ];

    public function panel(Panel $panel): Panel
    {
        return $panel
            ->plugins([
                // FilamentLoggerPlugin::make(),
            ])
            ->default()
            ->id('admin')
            ->path('')
            ->login(Login::class)
            ->viteTheme('resources/css/filament/admin/theme.css')
            ->colors([
                'vatuk-darkblue' => self::VATSIM_UK_DARK_BLUE,
                'vatuk-lightblue' => self::VATSIM_UK_LIGHT_BLUE,
                'danger' => Color::Rose,
                'primary' => self::VATSIM_UK_LIGHT_BLUE,
                'success' => Color::Green,
                'warning' => Color::Amber,
            ])
            ->darkModeBrandLogo(asset('images/logo-bright.png'))
            ->brandLogo(asset('images/logo-dark.png'))
            ->defaultThemeMode(ThemeMode::Dark)
            ->favicon(asset('images/favicon.png'))
            ->renderHook(
                PanelsRenderHook::TOPBAR_LOGO_AFTER,
                fn (): string => app()->environment('local')
                ? '<div style="position: absolute; left: 50%; transform: translateX(-50%); color: #ef4444; font-weight: 600; pointer-events: none;">Development environment</div>'
                : '',
            )
            ->discoverResources(in: app_path('Filament/Resources'), for: 'App\\Filament\\Resources')
            ->discoverPages(in: app_path('Filament/Pages'), for: 'App\\Filament\\Pages')
            ->pages([
                Dashboard::class,
            ])
            ->navigationItems([
                NavigationItem::make('API Documentation')
                    ->url('/api/documentation', shouldOpenInNewTab: true)
                    ->icon('heroicon-o-book-open')
                    ->group('Developer')
                    ->sort(10),
                NavigationItem::make('Log Viewer')
                    ->url(fn () => route('log-viewer.index'))
                    ->icon('heroicon-o-document-text')
                    ->group('Developer')
                    ->sort(20)
                    ->visible(fn () => request()->user()?->can('viewLogViewer') ?? false),
            ])
            ->widgets([
                MyRoles::class,
                MyStatus::class,
                ArrivalsBoard::class,
            ])
            ->middleware([
                EncryptCookies::class,
                AddQueuedCookiesToResponse::class,
                StartSession::class,
                AuthenticateSession::class,
                ShareErrorsFromSession::class,
                PreventRequestForgery::class,
                SubstituteBindings::class,
                DisableBladeIconComponents::class,
                DispatchServingFilamentEvent::class,
            ])
            ->authMiddleware([
                Authenticate::class,
            ]);
    }
}
