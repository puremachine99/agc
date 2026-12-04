<?php

namespace App\Http\Middleware;

use App\Http\Controllers\Developer\ImpersonationController;
use App\Models\PaymentAccount;
use App\Models\User;
use App\Services\AppBranding;
use Illuminate\Http\Request;
use Inertia\Middleware;

class HandleInertiaRequests extends Middleware
{
    protected $rootView = 'app';

    public function version(Request $request): ?string
    {
        if (app()->environment('local')) {
            return null;
        }

        return parent::version($request);
    }

    public function share(Request $request): array
    {
        $user = $request->user('web');

        return [
            ...parent::share($request),
            'name' => config('app.name'),
            'logo' => AppBranding::logoUrl(),
            'auth' => [
                'user' => $user,
                'client' => $request->user('client'),
                // Effective permissions for hiding UI the user can't use; the
                // server re-checks every action, so this is never trusted.
                'permissions' => $user?->permissions() ?? [],
                'isSuperAdmin' => $user?->isSuperAdmin() ?? false,
                'profiles' => [
                    'sales' => $user !== null && $user->sales()->exists(),
                    'teknisi' => $user !== null && $user->teknisi()->exists(),
                ],
                'impersonating' => $user !== null && $request->hasSession()
                    && $request->session()->has(ImpersonationController::SESSION_KEY),
            ],
            // Saved bank accounts a payment can be transferred into, with the one to preselect.
            'paymentAccounts' => fn () => $user?->can('collector.collect_cash') ? $this->paymentAccounts($user) : null,
            'sidebarOpen' => ! $request->hasCookie('sidebar_state') || $request->cookie('sidebar_state') === 'true',
            'notifications' => $user ? [
                'unreadCount' => $user->unreadNotifications()->count(),
                'items' => $user->notifications()
                    ->latest()
                    ->limit(10)
                    ->get()
                    ->map(fn ($notification) => [
                        'id' => $notification->id,
                        'title' => $notification->data['title'] ?? '',
                        'message' => $notification->data['message'] ?? '',
                        'url' => $notification->data['url'] ?? null,
                        'read_at' => $notification->read_at,
                        'created_at' => $notification->created_at,
                    ]),
            ] : null,
        ];
    }

    /**
     * @return array{items: list<array{id: int, owner_type: string, bank: string, account_number: string, account_name: string}>, default_id: int|null}
     */
    private function paymentAccounts(User $user): array
    {
        $items = PaymentAccount::query()
            ->usableBy($user)
            ->orderBy('owner_type')
            ->orderBy('bank')
            ->get(['id', 'owner_type', 'bank', 'account_number', 'account_name']);

        // The account this user used last, else the first office account for
        // someone who is flagged as receiving transfers there.
        $lastUsed = $user->collectedPayments()
            ->whereNotNull('payment_account_id')
            ->latest('id')
            ->value('payment_account_id');

        $default = $items->firstWhere('id', $lastUsed)
            ?? ($user->uses_admin_account ? $items->firstWhere('owner_type', PaymentAccount::OWNER_ADMIN) : null);

        return ['items' => $items->all(), 'default_id' => $default?->id];
    }
}
