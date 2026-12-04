<?php

namespace App\Services;

use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;

/**
 * Reads and parses Laravel's plain-text log files (storage/logs/*.log)
 * for the Developer → Error Log page.
 */
class LogReader
{
    /**
     * Only the tail of a log file is parsed so a multi-hundred-MB log
     * can't exhaust memory or stall the request.
     */
    public const MAX_BYTES = 2 * 1024 * 1024;

    public const LEVELS = ['emergency', 'alert', 'critical', 'error', 'warning', 'notice', 'info', 'debug'];

    private const ENTRY_PATTERN = '/^\[(\d{4}-\d{2}-\d{2}[ T]\d{2}:\d{2}:\d{2}[^\]]*)\] ([^\s.]+)\.([A-Za-z]+): ?(.*)$/';

    private string $directory;

    public function __construct(?string $directory = null)
    {
        $this->directory = $directory ?? storage_path('logs');
    }

    /**
     * @return list<array{name: string, size: int, modified_at: string}>
     */
    public function files(): array
    {
        if (! File::isDirectory($this->directory)) {
            return [];
        }

        return collect(File::files($this->directory))
            ->filter(fn (\SplFileInfo $file) => $file->getExtension() === 'log')
            ->sortByDesc(fn (\SplFileInfo $file) => $file->getMTime())
            ->map(fn (\SplFileInfo $file) => [
                'name' => $file->getFilename(),
                'size' => $file->getSize(),
                'modified_at' => date(DATE_ATOM, $file->getMTime()),
            ])
            ->values()
            ->all();
    }

    /**
     * Whether the given name is one of the log files in the directory —
     * guards against path traversal since the name comes from the query string.
     */
    public function exists(string $fileName): bool
    {
        return collect($this->files())->contains('name', $fileName);
    }

    /**
     * Parsed entries, newest first.
     *
     * @return array{entries: list<array<string, mixed>>, truncated: bool}
     */
    public function entries(string $fileName, ?string $level = null, int $limit = 500): array
    {
        if (! $this->exists($fileName)) {
            return ['entries' => [], 'truncated' => false];
        }

        [$content, $truncated] = $this->readTail($this->path($fileName));

        $entries = [];
        $current = null;

        foreach (preg_split('/\R/', $content) ?: [] as $line) {
            if (preg_match(self::ENTRY_PATTERN, $line, $matches)) {
                if ($current !== null) {
                    $entries[] = $current;
                }

                $current = [
                    'datetime' => $matches[1],
                    'environment' => $matches[2],
                    'level' => strtolower($matches[3]),
                    'message' => $matches[4],
                    'context' => [],
                ];

                continue;
            }

            // Lines before the first header belong to an entry cut off by readTail().
            if ($current !== null) {
                $current['context'][] = $line;
            }
        }

        if ($current !== null) {
            $entries[] = $current;
        }

        $result = collect(array_reverse($entries))
            ->when($level, fn ($collection) => $collection->where('level', $level))
            ->take($limit)
            ->values()
            ->map(fn (array $entry, int $index) => $this->formatEntry($entry, $index))
            ->all();

        return ['entries' => $result, 'truncated' => $truncated];
    }

    /**
     * A few lines of source around $line, for PHP files inside the project
     * only (the path comes from the log/query string, so it is untrusted).
     *
     * @return array{path: string, line: int, lines: list<array{number: int, code: string}>}|null
     */
    public function sourceSnippet(string $path, int $line, int $radius = 10): ?array
    {
        $basePath = realpath(base_path());
        $realPath = realpath($path) ?: realpath(base_path(ltrim($path, '/\\')));

        if (! $basePath || ! $realPath || ! is_file($realPath)
            || ! str_starts_with($realPath, $basePath.DIRECTORY_SEPARATOR)
            || ! str_ends_with($realPath, '.php')) {
            return null;
        }

        $lines = file($realPath, FILE_IGNORE_NEW_LINES) ?: [];
        $start = max(1, $line - $radius);
        $end = min(count($lines), $line + $radius);

        $snippet = [];

        for ($number = $start; $number <= $end; $number++) {
            $snippet[] = ['number' => $number, 'code' => $lines[$number - 1]];
        }

        return [
            'path' => $this->relativePath($realPath),
            'line' => $line,
            'lines' => $snippet,
        ];
    }

    public function clear(string $fileName): bool
    {
        if (! $this->exists($fileName)) {
            return false;
        }

        File::put($this->path($fileName), '');

        return true;
    }

    /**
     * @param  array{datetime: string, environment: string, level: string, message: string, context: list<string>}  $entry
     * @return array<string, mixed>
     */
    private function formatEntry(array $entry, int $index): array
    {
        $raw = rtrim($entry['message']."\n".implode("\n", $entry['context']));
        $exceptions = $this->parseExceptions($raw);

        $message = rtrim($entry['message']);
        $contextJson = null;
        $jsonStart = strpos($message, ' {"');

        if ($jsonStart !== false) {
            $contextJson = substr($message, $jsonStart + 1);
            $message = substr($message, 0, $jsonStart);
        } elseif (str_ends_with($message, ' [] []')) {
            $message = substr($message, 0, -6);
        } elseif (str_ends_with($message, ' []')) {
            $message = substr($message, 0, -3);
        }

        return [
            'id' => $index,
            'datetime' => $entry['datetime'],
            'environment' => $entry['environment'],
            'level' => $entry['level'],
            'message' => Str::limit(rtrim($message), 2000),
            'exception' => $exceptions[0] ?? null,
            'previous' => array_slice($exceptions, 1),
            'context_data' => $this->parseContextData($contextJson),
            'stack' => $this->parseStack($raw),
            'raw' => Str::limit($raw, 50000),
        ];
    }

    /**
     * Laravel writes exceptions as `[object] (Class(code: X): message at file:line)`
     * followed by `[stacktrace]`, plus a `[previous exception]` block per chained cause.
     *
     * @return list<array{class: string, code: string, message: string, file: string, line: int}>
     */
    private function parseExceptions(string $raw): array
    {
        preg_match_all(
            '/\[object\] \(([\w\\\\]+)\(code: ([^)]*)\): (.*?) at (\S[^\n]*?):(\d+)\)\s*\n\[stacktrace\]/s',
            $raw,
            $matches,
            PREG_SET_ORDER,
        );

        return array_map(fn (array $match) => [
            'class' => $match[1],
            'code' => $match[2],
            'message' => Str::limit($match[3], 2000),
            'file' => $this->relativePath($match[4]),
            'line' => (int) $match[5],
        ], $matches);
    }

    /**
     * The JSON context Laravel appends to the message (userId, url, …),
     * minus the exception string, which is parsed separately.
     *
     * @return array<string, mixed>
     */
    private function parseContextData(?string $json): array
    {
        if ($json === null || str_starts_with($json, '{"exception":')) {
            return [];
        }

        $exceptionAt = strpos($json, ',"exception":');

        if ($exceptionAt !== false) {
            $json = substr($json, 0, $exceptionAt).'}';
        }

        $json = preg_replace('/(\s*\[\])+\s*$/', '', $json) ?? $json;
        $decoded = json_decode($json, true);

        return is_array($decoded) ? $decoded : [];
    }

    /**
     * Stack frames of the outermost exception.
     *
     * @return list<array{index: int, file: string|null, line: int|null, call: string, is_vendor: bool}>
     */
    private function parseStack(string $raw): array
    {
        $start = strpos($raw, '[stacktrace]');

        if ($start === false) {
            return [];
        }

        $frames = [];

        foreach (array_slice(preg_split('/\R/', substr($raw, $start)) ?: [], 1) as $line) {
            if (! preg_match('/^#(\d+) (.*)$/', $line, $match)) {
                break;
            }

            $file = null;
            $lineNumber = null;
            $call = $match[2];

            if (preg_match('/^(.+?)\((\d+)\): (.*)$/', $match[2], $location)) {
                $file = $this->relativePath($location[1]);
                $lineNumber = (int) $location[2];
                $call = $location[3];
            } elseif (str_starts_with($call, '[internal function]: ')) {
                $call = substr($call, strlen('[internal function]: '));
            }

            $frames[] = [
                'index' => (int) $match[1],
                'file' => $file,
                'line' => $lineNumber,
                'call' => $call,
                'is_vendor' => $file === null || preg_match('#(^|/)vendor/#', $file) === 1,
            ];

            if (count($frames) >= 200) {
                break;
            }
        }

        return $frames;
    }

    private function relativePath(string $path): string
    {
        $normalized = str_replace('\\', '/', $path);
        $base = rtrim(str_replace('\\', '/', base_path()), '/').'/';

        return str_starts_with(strtolower($normalized), strtolower($base))
            ? substr($normalized, strlen($base))
            : $normalized;
    }

    private function path(string $fileName): string
    {
        return $this->directory.DIRECTORY_SEPARATOR.basename($fileName);
    }

    /**
     * @return array{0: string, 1: bool}
     */
    private function readTail(string $path): array
    {
        $size = (int) filesize($path);

        if ($size <= self::MAX_BYTES) {
            return [(string) file_get_contents($path), false];
        }

        $handle = fopen($path, 'rb');
        fseek($handle, -self::MAX_BYTES, SEEK_END);
        $content = (string) stream_get_contents($handle);
        fclose($handle);

        return [$content, true];
    }
}
