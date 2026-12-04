<?php

namespace App\Http\Controllers\Billing;

use App\Http\Controllers\Controller;
use App\Http\Requests\ChangeClientPackageRequest;
use App\Models\Client;
use App\Models\Package;
use App\Services\BillingService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;

class ClientPackageController extends Controller
{
    public function __construct(private readonly BillingService $billingService) {}

    public function update(ChangeClientPackageRequest $request, Client $client): RedirectResponse|JsonResponse
    {
        $newPackage = Package::findOrFail((int) $request->validated('package_id'));

        $change = $this->billingService->changePackage(
            $client,
            $newPackage,
            $request->user(),
            $request->validated('note'),
        );

        if ($request->wantsJson()) {
            return response()->json(['success' => true, 'change' => $change]);
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Paket client berhasil diubah.']);

        return back();
    }
}
