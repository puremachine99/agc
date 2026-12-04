<?php

namespace App\Http\Controllers\Portal;

use App\Http\Controllers\Controller;
use App\Http\Requests\Portal\StoreComplaintRequest;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Auth;
use Inertia\Inertia;
use Inertia\Response;

class ComplaintController extends Controller
{
    public function index(): Response
    {
        $client = Auth::guard('client')->user();

        return Inertia::render('portal/Complaints', [
            'complaints' => $client->complaints()
                ->orderByDesc('created_at')
                ->get(['id', 'subject', 'description', 'status', 'created_at']),
        ]);
    }

    public function store(StoreComplaintRequest $request): RedirectResponse
    {
        Auth::guard('client')->user()->complaints()->create([
            ...$request->validated(),
            'status' => 'open',
        ]);

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Keluhan berhasil dikirim. Tim kami akan segera menindaklanjuti.']);

        return to_route('portal.complaints.index');
    }
}
