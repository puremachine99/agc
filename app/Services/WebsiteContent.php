<?php

namespace App\Services;

use App\Models\AppSetting;

/**
 * Editable content of the public landing page (contact details, texts and
 * photos), stored as one JSON value in `app_settings` and falling back to
 * sensible defaults for anything the admin hasn't filled in yet.
 */
class WebsiteContent
{
    public const SETTING_KEY = 'website';

    /** Setting holding the ids of packages the admin hid from the landing page. */
    public const HIDDEN_PACKAGES_KEY = 'website_hidden_packages';

    public const IMAGE_DISK = 'public';

    public const IMAGE_DIRECTORY = 'website';

    /** Photo slots on the landing page, keyed by field name. */
    public const IMAGE_FIELDS = [
        'hero_image' => 'Foto utama (atas halaman)',
        'about_image' => 'Foto bagian "Tentang Kami"',
        'steps_image' => 'Foto bagian "Cara Daftar"',
    ];

    /**
     * @return array<string, string|null>
     */
    public static function defaults(): array
    {
        return [
            'whatsapp' => '6281200000000',
            'email' => 'cs@example.com',
            'address' => '',
            'service_area' => 'Kabupaten Blitar dan sekitarnya',
            'hours_days' => 'Senin – Sabtu',
            'hours_time' => '08.00 – 20.00',
            'hero_title' => 'Internet rumah yang bisa diandalkan',
            'hero_subtitle' => 'Jaringan fiber optik milik sendiri, dipasang dan dirawat oleh teknisi yang tinggal di sekitar Anda. Tagihan bisa dicek dan dibayar dari HP.',
            'about_title' => 'Dikelola orang lokal, untuk warga sekitar',
            'about_body' => 'Kami membangun jaringan sendiri dari kantor sampai ke rumah pelanggan. Karena tim lapangan ada di dekat Anda, pemasangan baru dan perbaikan gangguan bisa ditangani tanpa menunggu lama.',
            'hero_image' => null,
            'about_image' => null,
            'steps_image' => null,
        ];
    }

    /**
     * Saved values merged over the defaults; unknown keys are ignored.
     *
     * @return array<string, string|null>
     */
    public static function get(): array
    {
        $saved = AppSetting::getValue(self::SETTING_KEY, []);
        $saved = is_array($saved) ? $saved : [];

        $content = self::defaults();

        foreach ($content as $key => $default) {
            if (array_key_exists($key, $saved) && ($saved[$key] !== '' || array_key_exists($key, self::IMAGE_FIELDS))) {
                $content[$key] = $saved[$key];
            }
        }

        return $content;
    }

    /**
     * @param  array<string, string|null>  $content
     */
    public static function save(array $content): void
    {
        AppSetting::setValue(self::SETTING_KEY, array_intersect_key($content, self::defaults()));
    }

    /**
     * Content for the pages, with image paths turned into URLs. URLs are
     * root-relative so they work on every domain the app is served from.
     *
     * @return array<string, string|null>
     */
    public static function forDisplay(): array
    {
        $content = self::get();

        foreach (array_keys(self::IMAGE_FIELDS) as $field) {
            $content[$field] = self::imageUrl($content[$field]);
        }

        return $content;
    }

    public static function imageUrl(?string $path): ?string
    {
        return $path ? '/storage/'.ltrim($path, '/') : null;
    }

    /**
     * Packages hidden from the landing page. New packages are shown by default.
     *
     * @return list<int>
     */
    public static function hiddenPackageIds(): array
    {
        $saved = AppSetting::getValue(self::HIDDEN_PACKAGES_KEY, []);

        return is_array($saved) ? array_values(array_map('intval', $saved)) : [];
    }

    /**
     * @param  list<int>  $ids
     */
    public static function saveHiddenPackageIds(array $ids): void
    {
        AppSetting::setValue(self::HIDDEN_PACKAGES_KEY, array_values(array_unique($ids)));
    }
}
