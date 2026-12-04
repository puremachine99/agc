<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Developer\ImpersonationController;
use App\Http\Requests\StoreBugReportRequest;
use App\Models\BugReport;
use App\Models\User;
use App\Services\LogReader;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Throwable;

/**
 * "Laporkan Error" from any page: the user sends a screenshot and a note,
 * everything else a developer needs is captured here and in the browser.
 */
class BugReportController extends Controller
{
    /** How far back server errors are attached to a report. */
    private const SERVER_ERROR_WINDOW_MINUTES = 30;

    private const SERVER_ERROR_LIMIT = 5;

    private const SERVER_ERROR_LEVELS = ['emergency', 'alert', 'critical', 'error'];

    public function __construct(private LogReader $logReader) {}

    public function store(StoreBugReportRequest $request): RedirectResponse
    {
        $user = $request->user();
        abort_unless($user instanceof User, 403);

        $validated = $request->validated();
        $impersonatorId = $request->session()->get(ImpersonationController::SESSION_KEY);

        $path = Storage::disk(BugReport::SCREENSHOT_DISK)->putFile('bug-reports', $request->file('screenshot'));

        BugReport::create([
            'user_id' => $user->id,
            'impersonator_id' => $impersonatorId,
            'note' => $validated['note'],
            'screenshot_path' => $path,
            'url' => $validated['url'],
            'page_component' => $validated['page_component'] ?? null,
            'user_agent' => Str::limit((string) $request->userAgent(), 1000, ''),
            'ip_address' => $request->ip(),
            'context' => [
                'account' => $this->accountSnapshot($user, $impersonatorId),
                'route' => $this->routeFor($validated['url']),
                'app' => [
                    'environment' => app()->environment(),
                    'laravel' => app()->version(),
                    'php' => PHP_VERSION,
                    'timezone' => config('app.timezone'),
                    'server_time' => now()->toIso8601String(),
                ],
                'client' => json_decode($validated['client_context'] ?? 'null', true),
                'server_errors' => $this->recentServerErrors(),
            ],
            'status' => BugReport::OPEN,
        ]);

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Terima kasih! Laporan error sudah dikirim ke developer.']);

        return back();
    }

    /**
     * Who the user was at the time of the report; the account itself may
     * change or be deleted later.
     *
     * @return array<string, mixed>
     */
    private function accountSnapshot(User $user, mixed $impersonatorId): array
    {
        $impersonator = $impersonatorId ? User::query()->find($impersonatorId, ['id', 'name', 'email']) : null;

        return [
            'id' => $user->id,
            'name' => $user->name,
            'email' => $user->email,
            'phone' => $user->phone,
            'roles' => $user->roles ?? [],
            'is_super_admin' => $user->isSuperAdmin(),
            'permissions_count' => count($user->permissions()),
            'has_sales_profile' => $user->sales()->exists(),
            'has_teknisi_profile' => $user->teknisi()->exists(),
            'two_factor_enabled' => $user->two_factor_confirmed_at !== null,
            'impersonated_by' => $impersonator?->only(['id', 'name', 'email']),
        ];
    }

    /**
     * The named route and controller action the reported URL points to.
     *
     * @return array{name: string|null, action: string|null, method: string}|null
     */
    private function routeFor(string $url): ?array
    {
        try {
            $route = Route::getRoutes()->match(Request::create($url));
        } catch (Throwable) {
            return null;
        }

        return [
            'name' => $route->getName(),
            'action' => $route->getActionName(),
            'method' => 'GET',
        ];
    }

    /**
     * Errors the server logged shortly before the report — often the cause
     * of what the user saw.
     *
     * @return array<int, array<string, mixed>>
     */
    private function recentServerErrors(): array
    {
        try {
            $file = $this->logReader->files()[0]['name'] ?? null;

            if (! $file) {
                return [];
            }

            $since = now()->subMinutes(self::SERVER_ERROR_WINDOW_MINUTES);

            return collect($this->logReader->entries($file, null, 200)['entries'])
                ->filter(fn (array $entry): bool => in_array($entry['level'], self::SERVER_ERROR_LEVELS, true))
                ->filter(fn (array $entry): bool => rescue(fn () => Carbon::parse($entry['datetime'])->gte($since), false, false))
                ->take(self::SERVER_ERROR_LIMIT)
                ->map(fn (array $entry): array => [
                    'datetime' => $entry['datetime'],
                    'level' => $entry['level'],
                    'message' => Str::limit($entry['message'], 500),
                    'exception' => $entry['exception']['class'] ?? null,
                    'location' => isset($entry['exception']['file'])
                        ? Str::after($entry['exception']['file'], base_path().DIRECTORY_SEPARATOR).':'.$entry['exception']['line']
                        : null,
                ])
                ->values()
                ->all();
        } catch (Throwable) {
            return [];
        }
    }
}
