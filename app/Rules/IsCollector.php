<?php

namespace App\Rules;

use App\Models\User;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Translation\PotentiallyTranslatedString;

/**
 * The user must hold the "collector" role. A list's current collector is
 * always allowed, so an old list can still be saved after its collector's
 * role was changed.
 */
class IsCollector implements ValidationRule
{
    public function __construct(private readonly ?int $currentCollectorId = null) {}

    /**
     * Run the validation rule.
     *
     * @param  Closure(string, ?string=): PotentiallyTranslatedString  $fail
     */
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if ($this->currentCollectorId !== null && (int) $value === $this->currentCollectorId) {
            return;
        }

        if (! User::query()->collectors()->whereKey($value)->exists()) {
            $fail('User yang dipilih bukan collector. Centang peran Collector di Data User dulu.');
        }
    }
}
