<?php

namespace App\Rules;

use App\Models\Odc;
use App\Models\Odp;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Translation\PotentiallyTranslatedString;

/**
 * Rejects a feeder splitter output that is already patched into another
 * ODC/ODP fed by the same parent box.
 */
class FeedOutputAvailable implements ValidationRule
{
    /**
     * @param  int|null  $feederOdcId  ODC whose splitter feeds the box (when the feeder is an ODC)
     * @param  int|null  $feederOdpId  ODP whose splitter feeds the box (when the feeder is an ODP)
     */
    public function __construct(
        private readonly ?int $feederOdcId,
        private readonly ?int $feederOdpId,
        private readonly ?Odc $ignoreOdc = null,
        private readonly ?Odp $ignoreOdp = null,
    ) {}

    /**
     * Run the validation rule.
     *
     * @param  Closure(string, ?string=): PotentiallyTranslatedString  $fail
     */
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! is_string($value) || $value === '') {
            return;
        }

        $usedBy = $this->usedBy($value);

        if ($usedBy !== null) {
            $fail("Output {$value} sudah dipakai {$usedBy}.");
        }
    }

    private function usedBy(string $output): ?string
    {
        if ($this->feederOdpId !== null) {
            return Odp::query()
                ->where('parent_odp_id', $this->feederOdpId)
                ->where('feed_output', $output)
                ->when($this->ignoreOdp, fn ($query, Odp $odp) => $query->whereKeyNot($odp->getKey()))
                ->value('code');
        }

        if ($this->feederOdcId === null) {
            return null;
        }

        return Odp::query()
            ->where('odc_id', $this->feederOdcId)
            ->whereNull('parent_odp_id')
            ->where('feed_output', $output)
            ->when($this->ignoreOdp, fn ($query, Odp $odp) => $query->whereKeyNot($odp->getKey()))
            ->value('code')
            ?? Odc::query()
                ->where('parent_odc_id', $this->feederOdcId)
                ->where('feed_output', $output)
                ->when($this->ignoreOdc, fn ($query, Odc $odc) => $query->whereKeyNot($odc->getKey()))
                ->value('code');
    }
}
