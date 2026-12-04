<?php

namespace App\Http\Controllers;

use App\Models\District;
use App\Models\Province;
use App\Models\Regency;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Str;

/**
 * Cascading wilayah options (provinsi → kabupaten/kota → kecamatan →
 * desa/kelurahan) for the client address pickers.
 */
class RegionController extends Controller
{
    public function provinces(): JsonResponse
    {
        return $this->options(Province::query());
    }

    public function regencies(Province $province): JsonResponse
    {
        return $this->options($province->regencies());
    }

    public function districts(Regency $regency): JsonResponse
    {
        return $this->options($regency->districts());
    }

    public function villages(District $district): JsonResponse
    {
        return $this->options($district->villages());
    }

    /**
     * @param  Builder<covariant \Illuminate\Database\Eloquent\Model>|HasMany<covariant \Illuminate\Database\Eloquent\Model, covariant \Illuminate\Database\Eloquent\Model>  $query
     *
     * The browser may keep the list but must revalidate it every time (ETag →
     * 304), so a list cached while the region tables were still empty or
     * outdated never sticks around.
     */
    private function options(Builder|HasMany $query): JsonResponse
    {
        $options = $query->orderBy('name')->get(['id', 'name'])
            ->map(fn ($region) => ['id' => $region->id, 'name' => self::displayName($region->name)]);

        $response = response()->json($options);
        $response->setEtag(md5((string) $response->getContent()))
            ->setPrivate()
            ->headers->addCacheControlDirective('no-cache');
        $response->isNotModified(request());

        return $response;
    }

    /**
     * The dump stores names in upper case ("KABUPATEN BLITAR"); show and save
     * them the way the rest of the app writes addresses ("Kabupaten Blitar"),
     * keeping the DKI/DI province abbreviations intact.
     */
    public static function displayName(string $name): string
    {
        return (string) preg_replace_callback(
            '/^(Dki|Di) /',
            fn (array $match) => strtoupper($match[1]).' ',
            Str::title($name),
        );
    }
}
