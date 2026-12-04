<?php

namespace App\Http\Controllers\Teknisi;

use App\Http\Controllers\Controller;
use App\Http\Requests\Teknisi\UpdateTeknisiRequest;
use App\Models\Teknisi;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class TeknisiController extends Controller
{
    public function index(Request $request): Response
    {
        return Inertia::render('teknisi/Index', [
            'teknisi' => Teknisi::query()
                ->with('user:id,email')
                ->withCount([
                    'workOrders as pending_count' => fn ($query) => $query->where('status', 'pending'),
                    'workOrders as in_progress_count' => fn ($query) => $query->where('status', 'in_progress'),
                    'workOrders as completed_count' => fn ($query) => $query->where('status', 'completed'),
                ])
                ->orderBy('name')
                ->get(['id', 'user_id', 'name', 'phone', 'type', 'employment']),
            'canManage' => $request->user()->can('teknisi.update'),
        ]);
    }

    public function update(UpdateTeknisiRequest $request, Teknisi $teknisi): RedirectResponse
    {
        $teknisi->update($request->validated());

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Data teknisi berhasil diperbarui.']);

        return to_route('teknisi.index');
    }
}
