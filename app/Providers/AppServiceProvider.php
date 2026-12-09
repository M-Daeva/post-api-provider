<?php

namespace App\Providers;

use App\Services\GreenApiGateway;
use App\Services\ResendApiTransport;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Foundation\DevCommands;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->singleton(GreenApiGateway::class, function (Application $app) {
            $config = $app['config']['services.whatsapp'];

            return new GreenApiGateway(
                apiUrl: (string) ($config['api_url'] ?? 'https://api.green-api.com'),
                idInstance: (string) ($config['id_instance'] ?? ''),
                apiToken: (string) ($config['api_token'] ?? ''),
            );
        });
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        Mail::extend('resend-api', fn (array $config) => new ResendApiTransport(
            apiKey: (string) ($config['key'] ?? ''),
            apiUrl: (string) ($config['api_url'] ?? 'https://api.resend.com'),
            mailpitUrl: (string) ($config['mailpit_url'] ?? 'http://127.0.0.1:8025'),
        ));

        if (app()->runningInConsole()) {
            DevCommands::register('php artisan schedule:work', 'scheduler');

            if ($this->mailpitIsAvailable()) {
                DevCommands::register('mailpit --smtp 127.0.0.1:2525 --listen 127.0.0.1:8025', 'mail');
            }
        }
    }

    /**
     * Check whether the mailpit binary is installed and available on the PATH.
     */
    private function mailpitIsAvailable(): bool
    {
        static $available = null;

        return $available ??= Process::run('command -v mailpit')->successful();
    }
}
