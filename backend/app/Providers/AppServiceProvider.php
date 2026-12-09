<?php

namespace App\Providers;

use App\Models\Setting;
use Illuminate\Queue\Events\Looping;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Facades\Schema;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->singleton(\Illuminate\Foundation\Vite::class, function () {
            return new class extends \Illuminate\Foundation\Vite {
                public function devServerUrl()
                {
                    $url = parent::devServerUrl();
                    if (! $url) {
                        return null;
                    }

                    $host = request()->getHost();
                    if ($host && !in_array($host, ['0.0.0.0', ''])) {
                        $parsed = parse_url($url);
                        $scheme = $parsed['scheme'] ?? 'http';
                        $port = isset($parsed['port']) ? ':' . $parsed['port'] : ':5173';
                        return "{$scheme}://{$host}{$port}";
                    }

                    return str_replace('0.0.0.0', 'localhost', $url);
                }
            };
        });
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        if (config('app.env') === 'production' || str_starts_with(config('app.url', ''), 'https://') || request()->header('X-Forwarded-Proto') === 'https') {
            \Illuminate\Support\Facades\URL::forceScheme('https');
        }

        Schema::defaultStringLength(191);

        try {
            if (in_array(config('database.default'), ['mysql', 'mariadb'])) {
                \Illuminate\Support\Facades\DB::connection()->getPdo();
            }
        } catch (\Throwable $e) {
            config(['database.default' => 'sqlite']);
        }

        // Pastikan static cache Setting::getAll() dibersihkan setiap request di worker FrankenPHP Octane
        if (class_exists(\Laravel\Octane\Events\RequestReceived::class)) {
            Event::listen(\Laravel\Octane\Events\RequestReceived::class, function () {
                Setting::flushMemoryCache(false);
            });
        }

        // Heartbeat ringan Redis untuk mendeteksi ketersediaan container semarak_queue_worker
        Queue::looping(function (Looping $event) {
            static $lastHeartbeatAt = 0;
            $now = time();
            if (($now - $lastHeartbeatAt) >= 10) {
                $lastHeartbeatAt = $now;
                try {
                    Cache::put('semarak_queue_worker_heartbeat', date('c', $now), now()->addSeconds(30));
                } catch (\Throwable $e) {
                    // Ignore transient cache issue in queue loop
                }
            }
        });
    }
}
