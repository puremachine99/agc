<?php

namespace App\Http\Controllers\Developer;

use App\Http\Controllers\Controller;
use App\Services\GenieAcsClient;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Admin-only test bench for the GenieACS NBI API: every endpoint of
 * genieacs_api_reference.md is reachable from the page, and every answer
 * comes back as the raw envelope (status code, URL, body) of GenieACS.
 */
class GenieAcsController extends Controller
{
    /** Task names GenieACS accepts on POST /devices/<id>/tasks. */
    public const TASKS = ['getParameterValues', 'refreshObject', 'setParameterValues', 'addObject', 'deleteObject', 'reboot', 'factoryReset', 'download'];

    /** Collections that can be listed with GET /<collection>/. */
    public const COLLECTIONS = ['tasks', 'faults', 'presets', 'provisions', 'files'];

    public function __construct(private readonly GenieAcsClient $genieAcs) {}

    public function index(): Response
    {
        return Inertia::render('developer/GenieAcs', [
            'baseUrl' => $this->genieAcs->baseUrl(),
            'tasks' => self::TASKS,
        ]);
    }

    /**
     * Devices matching a MongoDB-style filter; `projection` is a
     * comma-separated list of parameters to return instead of everything.
     */
    public function devices(Request $request): JsonResponse
    {
        $data = $request->validate([
            'query' => ['nullable', 'json', 'max:2000'],
            'projection' => ['nullable', 'string', 'max:2000'],
            'limit' => ['nullable', 'integer', 'min:1', 'max:200'],
            'id' => ['nullable', 'string', 'max:255'],
        ]);

        $query = isset($data['id'])
            ? ['_id' => $data['id']]
            : (isset($data['query']) ? json_decode($data['query'], true) : null);

        return response()->json($this->genieAcs->find(
            'devices',
            is_array($query) ? $query : null,
            $data['projection'] ?? null,
            isset($data['limit']) ? (int) $data['limit'] : null,
        ));
    }

    /**
     * Queue a task on a device; with `connection_request` it runs now,
     * otherwise at the device's next inform.
     */
    public function enqueueTask(Request $request): JsonResponse
    {
        $data = $request->validate([
            'device' => ['required', 'string', 'max:255'],
            'task' => ['required', 'array'],
            'task.name' => ['required', Rule::in(self::TASKS)],
            'connection_request' => ['boolean'],
            'timeout' => ['nullable', 'integer', 'min:1000', 'max:120000'],
        ]);

        $task = Arr::only((array) $request->input('task'), [
            'name', 'parameterNames', 'parameterValues', 'objectName', 'file', 'fileType', 'targetFileName',
        ]);

        return response()->json($this->genieAcs->enqueueTask(
            $data['device'],
            $task,
            (bool) ($data['connection_request'] ?? false),
            isset($data['timeout']) ? (int) $data['timeout'] : null,
        ));
    }

    public function destroyDevice(Request $request): JsonResponse
    {
        $data = $request->validate(['device' => ['required', 'string', 'max:255']]);

        return response()->json($this->genieAcs->send('DELETE', '/devices/'.rawurlencode($data['device'])));
    }

    public function addTag(Request $request): JsonResponse
    {
        return $this->tag($request, 'POST');
    }

    public function removeTag(Request $request): JsonResponse
    {
        return $this->tag($request, 'DELETE');
    }

    /**
     * One of tasks / faults / presets / provisions / files, as GenieACS stores it.
     */
    public function collection(Request $request, string $collection): JsonResponse
    {
        $data = $request->validate([
            'query' => ['nullable', 'json', 'max:2000'],
            'limit' => ['nullable', 'integer', 'min:1', 'max:500'],
        ]);

        $query = isset($data['query']) ? json_decode($data['query'], true) : null;

        return response()->json($this->genieAcs->find(
            $collection,
            is_array($query) ? $query : null,
            null,
            isset($data['limit']) ? (int) $data['limit'] : null,
        ));
    }

    /**
     * Create or replace a preset (a JSON body) or a provision (JavaScript).
     */
    public function save(Request $request, string $collection): JsonResponse
    {
        abort_unless(in_array($collection, ['presets', 'provisions'], true), 404);

        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'content' => ['required', 'string', 'max:200000'],
        ]);

        if ($collection === 'presets') {
            $preset = json_decode($data['content'], true);

            if (! is_array($preset)) {
                return response()->json(['message' => 'Isi preset harus JSON yang valid.'], 422);
            }
        }

        return response()->json($this->genieAcs->send(
            'PUT',
            "/{$collection}/".rawurlencode($data['name']),
            body: [
                'content' => $data['content'],
                'type' => $collection === 'presets' ? 'application/json' : 'text/plain',
            ],
        ));
    }

    /**
     * Delete a task, fault, preset, provision or file by its id/name.
     */
    public function destroyItem(Request $request, string $collection): JsonResponse
    {
        $data = $request->validate(['item' => ['required', 'string', 'max:255']]);

        return response()->json($this->genieAcs->send('DELETE', "/{$collection}/".rawurlencode($data['item'])));
    }

    public function retryTask(Request $request): JsonResponse
    {
        $data = $request->validate(['item' => ['required', 'string', 'max:255']]);

        return response()->json($this->genieAcs->send('POST', '/tasks/'.rawurlencode($data['item']).'/retry'));
    }

    /**
     * PUT /files/<name>: the file is the body, its metadata travels as headers.
     */
    public function uploadFile(Request $request): JsonResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'file' => ['required', 'file', 'max:51200'],
            'fileType' => ['nullable', 'string', 'max:100'],
            'oui' => ['nullable', 'string', 'max:50'],
            'productClass' => ['nullable', 'string', 'max:100'],
            'version' => ['nullable', 'string', 'max:100'],
        ]);

        return response()->json($this->genieAcs->upload(
            $data['name'],
            (string) file_get_contents($request->file('file')->getRealPath()),
            Arr::only($data, ['fileType', 'oui', 'productClass', 'version']),
        ));
    }

    private function tag(Request $request, string $method): JsonResponse
    {
        $data = $request->validate([
            'device' => ['required', 'string', 'max:255'],
            'tag' => ['required', 'string', 'max:100'],
        ]);

        return response()->json($this->genieAcs->send(
            $method,
            '/devices/'.rawurlencode($data['device']).'/tags/'.rawurlencode($data['tag']),
        ));
    }
}
