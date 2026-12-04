<?php

namespace App\Models\Concerns;

use App\Services\SplitterChain;
use Illuminate\Database\Eloquent\Model;

/**
 * Keeps the multi-stage `splitters` chain and the legacy single-field
 * splitter_ratio / splitter_plc columns in sync, and derives the box's
 * capacity from the number of free client outputs in the chain.
 *
 * @mixin Model
 */
trait HasSplitterChain
{
    public static function bootHasSplitterChain(): void
    {
        static::saving(function (Model $model) {
            $legacyChanged = $model->isDirty('splitter_ratio') || $model->isDirty('splitter_plc');

            if ($legacyChanged && ! $model->isDirty('splitters')) {
                $model->splitters = SplitterChain::fromLegacy($model->splitter_ratio, $model->splitter_plc);
            }

            if ($model->isDirty('splitters')) {
                $model->fill(SplitterChain::legacySummary($model->splitters ?? []));
            }

            $clientOutputs = SplitterChain::compute(null, $model->effectiveSplitters())['client_outputs'];

            if ($clientOutputs !== []) {
                $model->capacity_ports = count($clientOutputs);
            }
        });
    }

    /**
     * The chain used for calculation: the stored one, or one rebuilt from
     * the legacy columns for rows that were never converted.
     *
     * @return list<array{key: string, ratio: string, from: string|null}>
     */
    public function effectiveSplitters(): array
    {
        return $this->splitters ?? SplitterChain::fromLegacy($this->splitter_ratio, $this->splitter_plc);
    }
}
