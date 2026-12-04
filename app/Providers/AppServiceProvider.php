<?php

namespace App\Providers;

use App\Models\Odc;
use App\Models\Odp;
use App\Models\OdpPort;
use App\Models\User;
use App\Services\AppBranding;
use App\Services\Authorization\PermissionCatalog;
use App\Services\PaymentGateways\MidtransGateway;
use App\Services\PaymentGateways\PaymentGateway;
use Carbon\CarbonImmutable;
use Google\Client as GoogleClient;
use Google\Service\Drive as GoogleServiceDrive;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Filesystem\FilesystemAdapter;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;
use InvalidArgumentException;
use League\Flysystem\Filesystem;
use Masbug\Flysystem\GoogleDriveAdapter;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->bind(PaymentGateway::class, fn ($app) => match (config('services.payment_gateway.driver')) {
            'midtrans' => $app->make(MidtransGateway::class),
            default => throw new InvalidArgumentException('Unknown payment gateway driver: '.config('services.payment_gateway.driver')),
        });
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        $this->configureDefaults();
        $this->configureGoogleDriveDisk();
        $this->configurePermissions();
        $this->configureMorphMap();

        AppBranding::apply();
    }

    /**
     * Short aliases for polymorphic types, so class renames don't break
     * stored rows. Not enforced: existing notifications keep class names.
     */
    protected function configureMorphMap(): void
    {
        Relation::morphMap([
            'odc' => Odc::class,
            'odp' => Odp::class,
            'odp_port' => OdpPort::class,
        ]);
    }

    /**
     * Every catalog permission is a gate ability, so routes can use
     * `->can('clients.view')` and code can use `$user->can(...)`.
     */
    protected function configurePermissions(): void
    {
        Gate::before(function (mixed $user, string $ability): ?bool {
            if (! $user instanceof User || ! PermissionCatalog::exists($ability)) {
                return null;
            }

            return $user->hasPermission($ability);
        });
    }

    /**
     * Register the "google" filesystem disk used for work order photo uploads.
     */
    protected function configureGoogleDriveDisk(): void
    {
        Storage::extend('google', function ($app, array $config) {
            $client = new GoogleClient;
            $client->setClientId($config['clientId']);
            $client->setClientSecret($config['clientSecret']);
            $client->refreshToken($config['refreshToken']);

            $service = new GoogleServiceDrive($client);
            $adapter = new GoogleDriveAdapter($service, $config['folder'] ?? '/');
            $driver = new Filesystem($adapter);

            return new FilesystemAdapter($driver, $adapter, $config);
        });
    }

    /**
     * Configure default behaviors for production-ready applications.
     */
    protected function configureDefaults(): void
    {
        Date::use(CarbonImmutable::class);

        DB::prohibitDestructiveCommands(
            app()->isProduction(),
        );

        Password::defaults(fn (): ?Password => app()->isProduction()
            ? Password::min(12)
                ->mixedCase()
                ->letters()
                ->numbers()
                ->symbols()
                ->uncompromised()
            : null,
        );
    }
}
