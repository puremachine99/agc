<?php

namespace App\Models;

use Database\Factories\BudgetItemFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/**
 * One line of the monthly budget template, compared with the real expenses of
 * its category. `max` is a ceiling (the less spent the better), `min` is a
 * target (the more spent the better, e.g. savings or maintenance).
 *
 * @property string $category
 * @property float $amount
 * @property 'max'|'min' $direction
 * @property string|null $note
 * @property bool $is_mandatory
 */
#[Fillable(['category', 'amount', 'direction', 'is_mandatory', 'note'])]
class BudgetItem extends Model
{
    /** @use HasFactory<BudgetItemFactory> */
    use HasFactory;

    public const DIRECTION_MAX = 'max';

    public const DIRECTION_MIN = 'min';

    protected function casts(): array
    {
        return ['amount' => 'float', 'is_mandatory' => 'boolean'];
    }

    /**
     * `unpaid`: a mandatory line with nothing spent yet. `over` / `under`: past
     * the ceiling, or short of the target. Otherwise `ok`.
     *
     * @return 'ok'|'unpaid'|'over'|'under'
     */
    public function statusFor(float $actual): string
    {
        if ($this->is_mandatory && $actual <= 0) {
            return 'unpaid';
        }

        if ($this->isHealthy($actual)) {
            return 'ok';
        }

        return $this->direction === self::DIRECTION_MIN ? 'under' : 'over';
    }

    private function isHealthy(float $actual): bool
    {
        return $this->direction === self::DIRECTION_MIN
            ? $actual >= $this->amount
            : $actual <= $this->amount;
    }
}
