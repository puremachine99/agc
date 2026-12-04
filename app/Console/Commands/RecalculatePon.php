<?php

namespace App\Console\Commands;

use App\Models\Olt;
use App\Services\PonCascadeService;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('pon:recalculate')]
#[Description('Recalculate the optical budget (input/output/next dB) of every ODC, ODP and client port')]
class RecalculatePon extends Command
{
    public function handle(PonCascadeService $ponCascade): int
    {
        Olt::query()->pluck('id')->each(fn (int $oltId) => $ponCascade->recalculateOlt($oltId));

        $this->info('Optical budget recalculated.');

        return self::SUCCESS;
    }
}
