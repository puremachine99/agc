<?php

namespace App\Http\Controllers;

use App\Http\Requests\ImportClientsRequest;
use App\Services\ClientImportService;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ClientImportController extends Controller
{
    public function __construct(private readonly ClientImportService $importer) {}

    /**
     * Download the sample CSV used as the import template.
     */
    public function template(): StreamedResponse
    {
        $csv = $this->importer->templateCsv();

        return response()->streamDownload(function () use ($csv): void {
            echo $csv;
        }, 'contoh-import-client.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /**
     * Import clients from an uploaded CSV file.
     */
    public function store(ImportClientsRequest $request): RedirectResponse
    {
        $imported = $this->importer->import($request->file('file')->getRealPath());

        Inertia::flash('toast', ['type' => 'success', 'message' => "{$imported} client berhasil diimport."]);

        return to_route('clients.index');
    }
}
