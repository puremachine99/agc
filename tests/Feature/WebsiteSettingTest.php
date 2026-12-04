<?php

use App\Models\Package;
use App\Models\User;
use App\Services\AppBranding;
use App\Services\WebsiteContent;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    Storage::fake(WebsiteContent::IMAGE_DISK);
});

/**
 * @return array<string, string>
 */
function websitePayload(array $overrides = []): array
{
    return [
        'whatsapp' => '0812-3456-7890',
        'email' => 'halo@contoh.id',
        'address' => 'Jl. Merdeka 1, Blitar',
        'service_area' => 'Kecamatan Sanankulon',
        'hours_days' => 'Setiap hari',
        'hours_time' => '07.00 – 21.00',
        'hero_title' => 'Internet rumah murah',
        'hero_subtitle' => 'Dipasang teknisi lokal.',
        'about_title' => 'Tentang kami',
        'about_body' => 'Kami ISP lokal.',
        ...$overrides,
    ];
}

test('the landing page uses defaults until the website is configured', function () {
    $this->get(route('landing'))
        ->assertInertia(fn (Assert $page) => $page
            ->where('site.hero_title', WebsiteContent::defaults()['hero_title'])
            ->where('site.hero_image', null));
});

test('admin can update website texts, contact and photos', function () {
    $this->actingAs(User::factory()->create())
        ->post(route('website.update'), websitePayload([
            'hero_image' => UploadedFile::fake()->image('hero.jpg', 1200, 800),
        ]))
        ->assertRedirect(route('website.edit'))
        ->assertSessionHasNoErrors();

    $content = WebsiteContent::get();

    expect($content['whatsapp'])->toBe('6281234567890')
        ->and($content['service_area'])->toBe('Kecamatan Sanankulon')
        ->and($content['hero_image'])->toStartWith('website/');

    Storage::disk(WebsiteContent::IMAGE_DISK)->assertExists($content['hero_image']);

    $this->get(route('landing'))
        ->assertInertia(fn (Assert $page) => $page
            ->where('site.hero_title', 'Internet rumah murah')
            ->where('site.hero_image', '/storage/'.$content['hero_image']));
});

test('replacing or removing a photo deletes the old file', function () {
    $admin = User::factory()->create();

    $this->actingAs($admin)->post(route('website.update'), websitePayload([
        'about_image' => UploadedFile::fake()->image('a.jpg'),
    ]));
    $first = WebsiteContent::get()['about_image'];

    $this->actingAs($admin)->post(route('website.update'), websitePayload([
        'about_image' => UploadedFile::fake()->image('b.jpg'),
    ]));
    $second = WebsiteContent::get()['about_image'];

    Storage::disk(WebsiteContent::IMAGE_DISK)->assertMissing($first);
    Storage::disk(WebsiteContent::IMAGE_DISK)->assertExists($second);

    $this->actingAs($admin)->post(route('website.update'), websitePayload([
        'remove_about_image' => '1',
    ]));

    expect(WebsiteContent::get()['about_image'])->toBeNull();
    Storage::disk(WebsiteContent::IMAGE_DISK)->assertMissing($second);
});

test('invalid whatsapp numbers and non-image files are rejected', function () {
    $this->actingAs(User::factory()->create())
        ->post(route('website.update'), websitePayload([
            'whatsapp' => '123',
            'hero_image' => UploadedFile::fake()->create('virus.pdf', 10, 'application/pdf'),
        ]))
        ->assertSessionHasErrors(['whatsapp', 'hero_image']);
});

test('users without the website permission cannot open or change it', function () {
    $collector = User::factory()->create(['roles' => ['collector']]);

    $this->actingAs($collector)->get(route('website.edit'))->assertForbidden();
    $this->actingAs($collector)->post(route('website.update'), websitePayload())->assertForbidden();
});

test('free packages are hidden from the landing page', function () {
    Package::create(['name' => 'Gratis Staff', 'price' => 0, 'is_active' => true]);
    $paid = Package::create(['name' => 'Rumahan', 'price' => 150000, 'is_active' => true]);

    $this->get(route('landing'))
        ->assertInertia(fn (Assert $page) => $page
            ->has('packages', 1)
            ->where('packages.0.id', $paid->id));
});

test('the app name and logo set under Website apply across the app', function () {
    $this->actingAs($admin = User::factory()->create())
        ->post(route('website.update'), websitePayload([
            'app_name' => '  NetDesa  ',
            'app_logo' => UploadedFile::fake()->image('logo.png', 256, 256),
        ]))
        ->assertRedirect(route('website.edit'))
        ->assertSessionHasNoErrors();

    $branding = AppBranding::get();

    expect($branding['name'])->toBe('NetDesa')
        ->and($branding['logo'])->toStartWith('branding/')
        ->and(config('app.name'))->toBe('NetDesa');

    Storage::disk(AppBranding::LOGO_DISK)->assertExists($branding['logo']);

    $logoUrl = '/storage/'.$branding['logo'];

    $this->get(route('landing'))
        ->assertSee('<link rel="icon" href="'.$logoUrl.'">', false)
        ->assertInertia(fn (Assert $page) => $page
            ->where('name', 'NetDesa')
            ->where('logo', $logoUrl));

    $this->actingAs($admin)
        ->get(route('dashboard'))
        ->assertInertia(fn (Assert $page) => $page
            ->where('name', 'NetDesa')
            ->where('logo', $logoUrl));
});

test('clearing the app name and removing the logo fall back to the defaults', function () {
    $defaultName = config('app.name');
    $admin = User::factory()->create();

    $this->actingAs($admin)->post(route('website.update'), websitePayload([
        'app_name' => 'NetDesa',
        'app_logo' => UploadedFile::fake()->image('logo.png', 256, 256),
    ]));

    $oldLogo = AppBranding::get()['logo'];

    $this->actingAs($admin)
        ->post(route('website.update'), websitePayload([
            'app_name' => '',
            'remove_app_logo' => '1',
        ]))
        ->assertSessionHasNoErrors();

    expect(AppBranding::get())->toBe(['name' => null, 'logo' => null])
        ->and(config('app.name'))->toBe($defaultName)
        ->and(AppBranding::logoUrl())->toBeNull();

    Storage::disk(AppBranding::LOGO_DISK)->assertMissing($oldLogo);
});

test('saving the website without app name fields keeps the current branding', function () {
    $admin = User::factory()->create();

    $this->actingAs($admin)->post(route('website.update'), websitePayload(['app_name' => 'NetDesa']));
    $this->actingAs($admin)->post(route('website.update'), websitePayload());

    expect(AppBranding::get()['name'])->toBe('NetDesa');
});

test('the app logo must be a raster image', function () {
    $this->actingAs(User::factory()->create())
        ->post(route('website.update'), websitePayload([
            'app_logo' => UploadedFile::fake()->create('logo.svg', 10, 'image/svg+xml'),
        ]))
        ->assertSessionHasErrors('app_logo');

    expect(AppBranding::get()['logo'])->toBeNull();
});

test('admin picks which packages show on the landing page', function () {
    $admin = User::factory()->create();
    $a = Package::create(['name' => 'A', 'price' => 100000, 'is_active' => true]);
    $b = Package::create(['name' => 'B', 'price' => 150000, 'is_active' => true]);
    $c = Package::create(['name' => 'C', 'price' => 200000, 'is_active' => true]);

    $this->actingAs($admin)
        ->get(route('website.edit'))
        ->assertInertia(fn (Assert $page) => $page
            ->has('packages', 3)
            ->where('packages.0.visible', true));

    $this->actingAs($admin)
        ->post(route('website.update'), websitePayload([
            'landing_packages_submitted' => '1',
            'landing_package_ids' => [$a->id, $c->id],
        ]))
        ->assertSessionHasNoErrors();

    $this->get(route('landing'))
        ->assertInertia(fn (Assert $page) => $page
            ->has('packages', 2)
            ->where('packages.0.id', $a->id)
            ->where('packages.1.id', $c->id));

    $this->actingAs($admin)
        ->get(route('website.edit'))
        ->assertInertia(fn (Assert $page) => $page->where('packages.1.visible', false));

    // A package added later is shown by default; unchecking all hides all.
    Package::create(['name' => 'D', 'price' => 300000, 'is_active' => true]);
    $this->get(route('landing'))->assertInertia(fn (Assert $page) => $page->has('packages', 3));

    $this->actingAs($admin)->post(route('website.update'), websitePayload(['landing_packages_submitted' => '1']));
    $this->get(route('landing'))->assertInertia(fn (Assert $page) => $page->has('packages', 0));

    // Saving without the checklist leaves the selection alone.
    $this->actingAs($admin)->post(route('website.update'), websitePayload());
    $this->get(route('landing'))->assertInertia(fn (Assert $page) => $page->has('packages', 0));
});
