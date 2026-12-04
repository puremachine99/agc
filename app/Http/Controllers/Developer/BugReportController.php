<?php

namespace App\Http\Controllers\Developer;

use App\Http\Controllers\Controller;
use App\Models\BugReport;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Developer > Laporan Error: the errors users reported from inside the app.
 */
class BugReportController extends Controller
{
    private const LIMIT = 200;

    public function index(Request $request): Response
    {
        $validated = $request->validate([
            'status' => ['nullable', Rule::in([BugReport::OPEN, BugReport::RESOLVED, 'all'])],
            'report' => ['nullable', 'integer'],
        ]);

        $status = $validated['status'] ?? BugReport::OPEN;

        $reports = BugReport::query()
            ->with(['user:id,name,email', 'impersonator:id,name', 'resolver:id,name'])
            ->when($status !== 'all', fn ($query) => $query->where('status', $status))
            ->latest()
            ->latest('id')
            ->limit(self::LIMIT)
            ->get();

        // A notification links to one report, which may sit outside the filter.
        $selectedId = isset($validated['report']) ? (int) $validated['report'] : null;

        if ($selectedId !== null && ! $reports->contains('id', $selectedId)) {
            $selected = BugReport::query()
                ->with(['user:id,name,email', 'impersonator:id,name', 'resolver:id,name'])
                ->find($selectedId);

            if ($selected) {
                $reports->prepend($selected);
            }
        }

        return Inertia::render('developer/BugReports', [
            'reports' => $reports->map(fn (BugReport $report): array => $this->present($report))->values(),
            'status' => $status,
            'openCount' => BugReport::query()->where('status', BugReport::OPEN)->count(),
            'selectedId' => $selectedId,
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function present(BugReport $report): array
    {
        return [
            'id' => $report->id,
            'note' => $report->note,
            'url' => $report->url,
            'page_component' => $report->page_component,
            'user_agent' => $report->user_agent,
            'ip_address' => $report->ip_address,
            'context' => $report->context ?? [],
            'status' => $report->status,
            'screenshot_url' => route('developer.bug-reports.screenshot', $report),
            // Where the file sits on the server, for the "copy for Claude" prompt:
            // Claude Code runs on this machine and can open it directly.
            'screenshot_file' => Storage::disk(BugReport::SCREENSHOT_DISK)->path($report->screenshot_path),
            'user' => $report->user?->only(['id', 'name', 'email']),
            'impersonator' => $report->impersonator?->only(['id', 'name']),
            'resolver' => $report->resolver?->only(['id', 'name']),
            'resolved_at' => $report->resolved_at?->toIso8601String(),
            'created_at' => $report->created_at->toIso8601String(),
        ];
    }

    public function screenshot(BugReport $bugReport): StreamedResponse
    {
        abort_unless(Storage::disk(BugReport::SCREENSHOT_DISK)->exists($bugReport->screenshot_path), 404);

        return Storage::disk(BugReport::SCREENSHOT_DISK)->response($bugReport->screenshot_path);
    }

    /**
     * Mark a report as fixed, or reopen it.
     */
    public function update(Request $request, BugReport $bugReport): RedirectResponse
    {
        $validated = $request->validate([
            'status' => ['required', Rule::in([BugReport::OPEN, BugReport::RESOLVED])],
        ]);

        $isResolved = $validated['status'] === BugReport::RESOLVED;

        $bugReport->update([
            'status' => $validated['status'],
            'resolved_by' => $isResolved ? $request->user()->id : null,
            'resolved_at' => $isResolved ? now() : null,
        ]);

        Inertia::flash('toast', ['type' => 'success', 'message' => $isResolved
            ? 'Laporan ditandai selesai.'
            : 'Laporan dibuka kembali.']);

        return back();
    }

    public function destroy(BugReport $bugReport): RedirectResponse
    {
        Storage::disk(BugReport::SCREENSHOT_DISK)->delete($bugReport->screenshot_path);

        $bugReport->delete();

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Laporan dihapus.']);

        return back();
    }
}
