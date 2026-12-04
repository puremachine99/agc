<?php

namespace App\Http\Controllers\Developer;

use App\Http\Controllers\Controller;
use App\Services\LogReader;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class ErrorLogController extends Controller
{
    public function __construct(private LogReader $logReader) {}

    public function index(Request $request): Response
    {
        $validated = $request->validate([
            'file' => ['nullable', 'string', 'max:255'],
            'level' => ['nullable', Rule::in(LogReader::LEVELS)],
        ]);

        $files = $this->logReader->files();
        $selectedFile = $validated['file'] ?? null;

        if (! $selectedFile || ! $this->logReader->exists($selectedFile)) {
            $selectedFile = $files[0]['name'] ?? null;
        }

        $result = $selectedFile
            ? $this->logReader->entries($selectedFile, $validated['level'] ?? null)
            : ['entries' => [], 'truncated' => false];

        return Inertia::render('developer/ErrorLogs', [
            'files' => $files,
            'selectedFile' => $selectedFile,
            'level' => $validated['level'] ?? null,
            'levels' => LogReader::LEVELS,
            'entries' => $result['entries'],
            'truncated' => $result['truncated'],
        ]);
    }

    /**
     * Source lines around a stack frame, loaded on demand by the detail dialog.
     */
    public function source(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'path' => ['required', 'string', 'max:1000'],
            'line' => ['required', 'integer', 'min:1'],
        ]);

        $snippet = $this->logReader->sourceSnippet($validated['path'], (int) $validated['line']);

        abort_if($snippet === null, 404, 'File sumber tidak ditemukan.');

        return response()->json($snippet);
    }

    public function destroy(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'file' => ['required', 'string', 'max:255'],
        ]);

        $cleared = $this->logReader->clear($validated['file']);

        Inertia::flash('toast', $cleared
            ? ['type' => 'success', 'message' => "Log {$validated['file']} berhasil dikosongkan."]
            : ['type' => 'error', 'message' => 'File log tidak ditemukan.']);

        return to_route('developer.error-logs.index', ['file' => $validated['file']]);
    }
}
