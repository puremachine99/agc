<?php

namespace App\Services;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Http;

/**
 * Thin wrapper over the GenieACS NBI REST API (see genieacs_api_reference.md).
 * Every call returns the same envelope, whatever GenieACS answered, so the
 * test page can show the exact status code and body of each request.
 */
class GenieAcsClient
{
    public function baseUrl(): string
    {
        // The default also covers a config cache built before this key existed.
        return rtrim((string) config('services.genieacs.url', 'http://localhost:7557'), '/');
    }

    /**
     * @param  array<string, scalar|null>  $query
     * @param  array{content: string, type: string}|null  $body  Sent as is.
     * @return array{ok: bool, status: int, method: string, url: string, body: mixed}
     */
    public function send(string $method, string $path, array $query = [], ?array $body = null): array
    {
        $method = strtoupper($method);
        $query = array_filter($query, fn (mixed $value): bool => $value !== null && $value !== '');
        $url = $this->baseUrl().$path.($query === [] ? '' : (str_contains($path, '?') ? '&' : '?').http_build_query($query, '', '&', PHP_QUERY_RFC3986));

        try {
            $request = $this->pending();

            if ($body !== null) {
                $request = $request->withBody($body['content'], $body['type']);
            }

            $response = $request->send($method, $url);
        } catch (ConnectionException $exception) {
            return [
                'ok' => false,
                'status' => 0,
                'method' => $method,
                'url' => $url,
                'body' => 'Tidak bisa terhubung ke GenieACS: '.$exception->getMessage(),
            ];
        }

        $raw = $response->body();
        $decoded = json_decode($raw, true);

        return [
            'ok' => $response->successful(),
            'status' => $response->status(),
            'method' => $method,
            'url' => $url,
            'body' => json_last_error() === JSON_ERROR_NONE && $raw !== '' ? $decoded : $raw,
        ];
    }

    /**
     * GET /<collection>/?query=…&projection=…&limit=…
     *
     * @param  array<string, mixed>|null  $query  MongoDB-style filter.
     * @return array{ok: bool, status: int, method: string, url: string, body: mixed}
     */
    public function find(string $collection, ?array $query = null, ?string $projection = null, ?int $limit = null): array
    {
        return $this->send('GET', "/{$collection}/", [
            'query' => $query ? json_encode($query) : null,
            'projection' => $projection,
            'limit' => $limit,
        ]);
    }

    /**
     * POST /devices/<id>/tasks, optionally with a connection request so the
     * task runs now instead of at the next inform.
     *
     * @param  array<string, mixed>  $task
     * @return array{ok: bool, status: int, method: string, url: string, body: mixed}
     */
    public function enqueueTask(string $deviceId, array $task, bool $connectionRequest, ?int $timeoutMs): array
    {
        $flags = collect([
            $connectionRequest ? 'connection_request' : null,
            $timeoutMs ? 'timeout='.$timeoutMs : null,
        ])->filter()->implode('&');

        return $this->send(
            'POST',
            '/devices/'.rawurlencode($deviceId).'/tasks'.($flags === '' ? '' : '?'.$flags),
            body: ['content' => (string) json_encode($task), 'type' => 'application/json'],
        );
    }

    /**
     * PUT /files/<name>: the raw file as body, its metadata as headers.
     *
     * @param  array<string, string>  $metadata  fileType, oui, productClass, version.
     * @return array{ok: bool, status: int, method: string, url: string, body: mixed}
     */
    public function upload(string $name, string $content, array $metadata): array
    {
        $url = $this->baseUrl().'/files/'.rawurlencode($name);

        try {
            $response = $this->pending()
                ->withHeaders($metadata)
                ->withBody($content, 'application/octet-stream')
                ->put($url);
        } catch (ConnectionException $exception) {
            return [
                'ok' => false,
                'status' => 0,
                'method' => 'PUT',
                'url' => $url,
                'body' => 'Tidak bisa terhubung ke GenieACS: '.$exception->getMessage(),
            ];
        }

        return [
            'ok' => $response->successful(),
            'status' => $response->status(),
            'method' => 'PUT',
            'url' => $url,
            'body' => $response->body(),
        ];
    }

    private function pending(): PendingRequest
    {
        $request = Http::timeout((int) config('services.genieacs.timeout', 30))->acceptJson();

        if (filled(config('services.genieacs.username'))) {
            $request = $request->withBasicAuth(
                (string) config('services.genieacs.username'),
                (string) config('services.genieacs.password'),
            );
        }

        return $request;
    }
}
