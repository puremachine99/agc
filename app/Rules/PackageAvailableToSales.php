<?php

namespace App\Rules;

use App\Models\Client;
use App\Models\Package;
use App\Models\Sales;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/**
 * The chosen package must be on the sales' pricelist: a general package or
 * one belonging to that sales (or their upline). A client that keeps the same
 * sales and package passes, even if the package was later taken off that
 * sales' pricelist.
 */
class PackageAvailableToSales implements ValidationRule
{
    public function __construct(
        private readonly ?Sales $sales,
        private readonly ?Client $client = null,
    ) {}

    /**
     * Run the validation rule.
     *
     * @param  Closure(string, ?string=): \Illuminate\Translation\PotentiallyTranslatedString  $fail
     */
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if ($this->keepsCurrentPackage($value)) {
            return;
        }

        $package = Package::find($value);

        if ($package && ! $package->isAvailableTo($this->sales)) {
            $fail('Paket ini bukan bagian dari pricelist sales yang dipilih.');
        }
    }

    private function keepsCurrentPackage(mixed $value): bool
    {
        return $this->client !== null
            && $this->client->package_id !== null
            && (int) $value === (int) $this->client->package_id
            && (int) $this->client->sales_id === (int) $this->sales?->id;
    }
}
