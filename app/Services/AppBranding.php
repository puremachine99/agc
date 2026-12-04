<?php

namespace App\Services;

use App\Models\AppSetting;
use Throwable;

/**
 * The app's name and logo as set by the admin (Website menu), stored in
 * `app_settings`. Once applied at boot the saved name replaces
 * `config('app.name')`, so page titles, the sidebar, the landing page,
 * notifications and mails all show it; without one the `.env` name stays.
 */
class AppBranding
{
    public const SETTING_KEY = 'branding';

    public const LOGO_DISK = 'public';

    public const LOGO_DIRECTORY = 'branding';

    /**
     * @return array{name: string|null, logo: string|null}
     */
    public static function get(): array
    {
        $saved = AppSetting::getValue(self::SETTING_KEY, []);
        $saved = is_array($saved) ? $saved : [];

        return [
            'name' => filled($saved['name'] ?? null) ? (string) $saved['name'] : null,
            'logo' => filled($saved['logo'] ?? null) ? (string) $saved['logo'] : null,
        ];
    }

    /**
     * @param  array{name: string|null, logo: string|null}  $branding
     */
    public static function save(array $branding): void
    {
        AppSetting::setValue(self::SETTING_KEY, [
            'name' => $branding['name'],
            'logo' => $branding['logo'],
        ]);

        self::apply($branding);
    }

    /**
     * Point `config('app.name')` at the saved name, keeping the `.env` one
     * as the fallback. Silently skipped while the database isn't ready
     * (fresh install, before migrations).
     *
     * @param  array{name: string|null, logo: string|null}|null  $branding
     */
    public static function apply(?array $branding = null): void
    {
        if (! config()->has('app.default_name')) {
            config([
                'app.default_name' => config('app.name'),
                // The mail sender follows the app name only when .env
                // didn't give it a name of its own.
                'app.mail_follows_name' => config('mail.from.name') === config('app.name'),
            ]);
        }

        try {
            $branding ??= self::get();
        } catch (Throwable) {
            return;
        }

        $name = $branding['name'] ?? config('app.default_name');

        config(['app.name' => $name]);

        if (config('app.mail_follows_name')) {
            config(['mail.from.name' => $name]);
        }
    }

    /**
     * Root-relative URL of the uploaded logo, or null for the built-in one.
     */
    public static function logoUrl(): ?string
    {
        try {
            $logo = self::get()['logo'];
        } catch (Throwable) {
            return null;
        }

        return $logo ? '/storage/'.ltrim($logo, '/') : null;
    }
}
