<?php

namespace Paymenter\Extensions\Others\PteroAutoStock\Providers;

use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Facades\Route;
use Filament\Facades\Filament;
use Livewire\Livewire;
use Paymenter\Extensions\Others\PteroAutoStock\Filament\Pages\PteroAutoStockDashboard;

class PteroAutoStockServiceProvider extends ServiceProvider
{
    public function register(): void {}

    public function boot(): void
    {
        $base = base_path('extensions/Others/PteroAutoStock');
        $this->loadViewsFrom($base . '/resources/views', 'ptero-auto-stock');
        $this->loadMigrationsFrom($base . '/database/migrations');

        Livewire::component(
            'paymenter.extensions.others.ptero-auto-stock.filament.pages.ptero-auto-stock-dashboard',
            PteroAutoStockDashboard::class
        );

        $panel = null;
        try {
            $panel = Filament::getPanel('admin');
        } catch (\Throwable $e) {
        }

        if ($panel) {
            $panelId   = $panel->getId();
            $panelPath = $panel->getPath();
            $middleware = $panel->getMiddleware();
            $namePrefix = 'filament.' . $panelId . '.';

            Route::middleware($middleware)
                ->prefix($panelPath)
                ->name($namePrefix)
                ->group(function () {
                    Route::get('/ptero-auto-stock', PteroAutoStockDashboard::class)
                        ->name('pages.ptero-auto-stock');
                });
        }

        Filament::serving(function () {
            try {
                $panel = Filament::getPanel('admin');
            } catch (\Throwable $e) {
                return;
            }

            $panelId   = $panel->getId();
            $routeName = 'filament.' . $panelId . '.pages.ptero-auto-stock';

            Filament::registerNavigationItems([
                \Filament\Navigation\NavigationItem::make('Ptero Auto Stock')
                    ->group('System')
                    ->icon('heroicon-o-cpu-chip')
                    ->url(route($routeName))
                    ->sort(90),
            ]);
        });
    }
}
