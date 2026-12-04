<?php

use App\Http\Middleware\EnsureTwoFactorForRoles;
use App\Http\Middleware\HandleAppearance;
use App\Http\Middleware\HandleInertiaRequests;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Middleware\AddLinkHeadersForPreloadedAssets;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->encryptCookies(except: ['appearance', 'sidebar_state']);

        // The app is reached through an HTTPS tunnel/reverse proxy that talks
        // plain HTTP to Laravel. Trusting its X-Forwarded-* headers keeps
        // redirects on https:// — otherwise the browser blocks every
        // post-save redirect as mixed content and forms look like they
        // never saved. Only the local tunnel agent is trusted (not "*"), so
        // nobody else can spoof X-Forwarded-For to dodge the login throttle.
        $middleware->trustProxies(at: array_filter(array_map(
            'trim',
            explode(',', (string) env('TRUSTED_PROXIES', '127.0.0.1,::1')),
        )));

        $middleware->web(append: [
            HandleAppearance::class,
            HandleInertiaRequests::class,
            AddLinkHeadersForPreloadedAssets::class,
        ]);

        $middleware->alias([
            'two-factor.required' => EnsureTwoFactorForRoles::class,
        ]);

        $middleware->validateCsrfTokens(except: [
            'webhooks/midtrans',
        ]);

        // The default guest-redirect (used by `auth`/`auth:client`) isn't
        // guard-aware — it always targets route('login'). Every client
        // portal route is named "portal.*", so route unauthenticated hits
        // on those to the portal's own login page instead of the admin's.
        $middleware->redirectGuestsTo(
            fn (Request $request) => str_starts_with((string) $request->route()?->getName(), 'portal.')
                ? route('portal.login')
                : route('login'),
        );
    })
    ->withSchedule(function (Schedule $schedule): void {
        // Monthly invoices are created by hand from Billing → Invoice
        // ("Buat Tagihan"), not on a schedule.
        $schedule->command('billing:notify-due-invoices')->dailyAt('08:00');
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        // Extra request details on every logged exception, shown in
        // Developer → Error Log. Input is left out on purpose (passwords,
        // tokens); only its keys are recorded.
        $exceptions->context(function (): array {
            if (app()->runningInConsole() && ! app()->runningUnitTests()) {
                return ['command' => implode(' ', $_SERVER['argv'] ?? [])];
            }

            $request = request();

            return [
                'url' => $request->fullUrl(),
                'method' => $request->method(),
                'route' => $request->route()?->getName(),
                'ip' => $request->ip(),
                'user_agent' => $request->userAgent(),
                'input_keys' => array_keys($request->except(['_token'])),
            ];
        });

        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );

        $exceptions->respond(function (Response $response, Throwable $exception, Request $request) {
            $status = $response->getStatusCode();
            $showDebugPage = app()->hasDebugModeEnabled() && in_array($status, [500, 503], true);

            if (! $showDebugPage && in_array($status, [403, 404, 419, 500, 503], true)) {
                return Inertia::render('Error', ['status' => $status])
                    ->toResponse($request)
                    ->setStatusCode($status);
            }

            return $response;
        });
    })->create();
