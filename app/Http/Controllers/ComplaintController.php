<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreComplaintRequest;
use App\Http\Requests\UpdateComplaintStatusRequest;
use App\Models\Client;
use App\Models\Complaint;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class ComplaintController extends Controller
{
    public function index(Request $request): Response
    {
        $canCreate = $request->user()->can('complaints.create');

        return Inertia::render('complaints/Index', [
            'complaints' => Complaint::query()
                ->with('client:id,name')
                ->orderByDesc('created_at')
                ->get(),
            'canCreate' => $canCreate,
            'canUpdateStatus' => $request->user()->can('complaints.update_status'),
            'clientOptions' => $canCreate
                ? Client::query()->orderBy('name')->get(['id', 'name'])
                : [],
        ]);
    }

    public function store(StoreComplaintRequest $request): RedirectResponse
    {
        Complaint::create([...$request->validated(), 'status' => 'open']);

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Komplain berhasil dicatat.']);

        return to_route('complaints.index');
    }

    public function updateStatus(UpdateComplaintStatusRequest $request, Complaint $complaint): RedirectResponse
    {
        $complaint->update($request->validated());

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Status komplain berhasil diperbarui.']);

        return to_route('complaints.index');
    }
}
