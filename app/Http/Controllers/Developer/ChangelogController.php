<?php

namespace App\Http\Controllers\Developer;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Renders the monthly changelog files in `dev/` (e.g. `dev/2026nov.md`).
 */
class ChangelogController extends Controller
{
    /**
     * Indonesian and English 3-letter month names, so either spelling sorts correctly.
     *
     * @var array<string, int>
     */
    private const MONTHS = [
        'jan' => 1, 'feb' => 2, 'mar' => 3, 'apr' => 4, 'mei' => 5, 'may' => 5,
        'jun' => 6, 'jul' => 7, 'agu' => 8, 'aug' => 8, 'sep' => 9,
        'okt' => 10, 'oct' => 10, 'nov' => 11, 'des' => 12, 'dec' => 12,
    ];

    private const MONTH_LABELS = [
        1 => 'Januari', 2 => 'Februari', 3 => 'Maret', 4 => 'April', 5 => 'Mei', 6 => 'Juni',
        7 => 'Juli', 8 => 'Agustus', 9 => 'September', 10 => 'Oktober', 11 => 'November', 12 => 'Desember',
    ];

    public function __construct(private ?string $directory = null)
    {
        $this->directory ??= base_path('dev');
    }

    public function index(Request $request): Response
    {
        $entries = $this->entries();
        $selected = $request->string('month')->toString();

        $current = collect($entries)->firstWhere('key', $selected) ?? ($entries[0] ?? null);

        return Inertia::render('developer/Changelog', [
            'months' => collect($entries)->map(fn (array $entry) => [
                'key' => $entry['key'],
                'label' => $entry['label'],
            ])->values(),
            'selected' => $current['key'] ?? null,
            'html' => $current ? $this->render($current['path']) : null,
        ]);
    }

    /**
     * @return list<array{key: string, label: string, path: string, sort: int}>
     */
    private function entries(): array
    {
        if (! File::isDirectory($this->directory)) {
            return [];
        }

        return collect(File::files($this->directory))
            ->map(function (\SplFileInfo $file) {
                if (! preg_match('/^(\d{4})([a-z]{3})\.md$/i', $file->getFilename(), $match)) {
                    return null;
                }

                $month = self::MONTHS[strtolower($match[2])] ?? null;

                if (! $month) {
                    return null;
                }

                return [
                    'key' => strtolower($match[1].$match[2]),
                    'label' => self::MONTH_LABELS[$month].' '.$match[1],
                    'path' => $file->getPathname(),
                    'sort' => (int) $match[1] * 100 + $month,
                ];
            })
            ->filter()
            ->sortByDesc('sort')
            ->values()
            ->all();
    }

    /**
     * Str::markdown already uses GitHub-flavored markdown (tables, strikethrough).
     */
    private function render(string $path): string
    {
        return Str::markdown(File::get($path), [
            'html_input' => 'strip',
            'allow_unsafe_links' => false,
        ]);
    }
}
