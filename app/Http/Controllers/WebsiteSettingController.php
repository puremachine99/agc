<?php

namespace App\Http\Controllers;

use App\Models\Package;
use App\Http\Requests\UpdateWebsiteSettingRequest;
use App\Services\AppBranding;
use App\Services\WebsiteContent;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Storage;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Admin page for the app's name and logo, and the public website's
 * contact details, texts and photos.
 */
class WebsiteSettingController extends Controller
{
    public function edit(): Response
    {
        return Inertia::render('website/Edit', [
            'content' => WebsiteContent::forDisplay(),
            'packages' => $this->landingPackages(),
            'imageFields' => WebsiteContent::IMAGE_FIELDS,
            'branding' => [
                'name' => AppBranding::get()['name'],
                'defaultName' => config('app.default_name', config('app.name')),
                'logo' => AppBranding::logoUrl(),
            ],
        ]);
    }

    public function update(UpdateWebsiteSettingRequest $request): RedirectResponse
    {
        $content = WebsiteContent::get();
        $disk = Storage::disk(WebsiteContent::IMAGE_DISK);

        foreach ($content as $key => $value) {
            if (! array_key_exists($key, WebsiteContent::IMAGE_FIELDS) && $request->has($key)) {
                $content[$key] = $request->validated($key) ?? '';
            }
        }

        foreach (array_keys(WebsiteContent::IMAGE_FIELDS) as $field) {
            $oldPath = $content[$field];

            if ($request->hasFile($field)) {
                $content[$field] = $request->file($field)->store(WebsiteContent::IMAGE_DIRECTORY, WebsiteContent::IMAGE_DISK);
            } elseif ($request->boolean("remove_{$field}")) {
                $content[$field] = null;
            }

            if ($oldPath && $oldPath !== $content[$field]) {
                $disk->delete($oldPath);
            }
        }

        WebsiteContent::save($content);

        $this->updateBranding($request);
        $this->updateLandingPackages($request);

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Konten website berhasil disimpan.']);

        return to_route('website.edit');
    }

    /**
     * Packages that can appear on the landing page (active and not free),
     * with whether each is currently shown.
     *
     * @return list<array{id: int, name: string, speed_mbps: int|null, price: float, sales: list<string>, visible: bool}>
     */
    private function landingPackages(): array
    {
        $hidden = WebsiteContent::hiddenPackageIds();

        return Package::query()
            ->with('sales:id,name')
            ->where('is_active', true)
            ->where('price', '>', 0)
            ->orderBy('price')
            ->orderBy('name')
            ->get()
            ->map(fn (Package $package): array => [
                'id' => $package->id,
                'name' => $package->name,
                'speed_mbps' => $package->speed_mbps,
                'price' => $package->price,
                'sales' => $package->sales->pluck('name')->all(),
                'visible' => ! in_array($package->id, $hidden, true),
            ])
            ->all();
    }

    /**
     * The checklist sends the packages to show; every other listed package
     * becomes hidden. Skipped when the form didn't include the checklist.
     */
    private function updateLandingPackages(UpdateWebsiteSettingRequest $request): void
    {
        if (! $request->boolean('landing_packages_submitted')) {
            return;
        }

        $shown = array_map('intval', $request->validated('landing_package_ids') ?? []);
        $listed = collect($this->landingPackages())->pluck('id')->all();
        $stillHidden = array_diff(WebsiteContent::hiddenPackageIds(), $listed);

        WebsiteContent::saveHiddenPackageIds([...$stillHidden, ...array_diff($listed, $shown)]);
    }

    /**
     * App name and logo, used across the whole app (sidebar, login, portal,
     * landing page, browser tab). An empty name falls back to the `.env` one.
     */
    private function updateBranding(UpdateWebsiteSettingRequest $request): void
    {
        $branding = AppBranding::get();
        $oldLogo = $branding['logo'];

        if ($request->has('app_name')) {
            $branding['name'] = filled($request->validated('app_name')) ? trim($request->validated('app_name')) : null;
        }

        if ($request->hasFile('app_logo')) {
            $branding['logo'] = $request->file('app_logo')->store(AppBranding::LOGO_DIRECTORY, AppBranding::LOGO_DISK);
        } elseif ($request->boolean('remove_app_logo')) {
            $branding['logo'] = null;
        }

        if ($oldLogo && $oldLogo !== $branding['logo']) {
            Storage::disk(AppBranding::LOGO_DISK)->delete($oldLogo);
        }

        AppBranding::save($branding);
    }
}
