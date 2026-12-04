<?php

use App\Http\Controllers\Developer\ImpersonationController;
use App\Models\BugReport;
use App\Models\Role;
use App\Models\User;
use App\Notifications\NewBugReport;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    Storage::fake(BugReport::SCREENSHOT_DISK);
    // The new page is not in the production Vite manifest until the next build.
    $this->withoutVite();
});

function bugReportPayload(array $overrides = []): array
{
    return [
        'screenshot' => UploadedFile::fake()->image('error.png'),
        'note' => 'Klik simpan invoice muncul error 500',
        'url' => route('dashboard'),
        'page_component' => 'Dashboard',
        'client_context' => json_encode([
            'viewport' => '1280x720',
            'timezone' => 'Asia/Jakarta',
            'recent_errors' => [['type' => 'console', 'message' => 'boom', 'at' => now()->toIso8601String()]],
        ]),
        ...$overrides,
    ];
}

test('any staff user can report an error with a screenshot and note', function () {
    Notification::fake();

    $developer = User::factory()->create(['roles' => ['admin']]);
    $sales = User::factory()->create(['roles' => ['sales'], 'name' => 'Budi Sales']);

    $this->actingAs($sales)
        ->post(route('bug-reports.store'), bugReportPayload())
        ->assertRedirect()
        ->assertSessionHasNoErrors();

    $report = BugReport::sole();

    expect($report->user_id)->toBe($sales->id)
        ->and($report->note)->toBe('Klik simpan invoice muncul error 500')
        ->and($report->url)->toBe(route('dashboard'))
        ->and($report->page_component)->toBe('Dashboard')
        ->and($report->status)->toBe(BugReport::OPEN)
        ->and($report->context['account']['name'])->toBe('Budi Sales')
        ->and($report->context['account']['roles'])->toBe(['sales'])
        ->and($report->context['route']['name'])->toBe('dashboard')
        ->and($report->context['client']['viewport'])->toBe('1280x720')
        ->and($report->context['client']['recent_errors'][0]['message'])->toBe('boom')
        ->and($report->context['app'])->toHaveKeys(['environment', 'laravel', 'php', 'server_time']);

    Storage::disk(BugReport::SCREENSHOT_DISK)->assertExists($report->screenshot_path);

    Notification::assertSentTo($developer, NewBugReport::class);
    Notification::assertNotSentTo($sales, NewBugReport::class);
});

test('screenshot and note are required', function () {
    $user = User::factory()->create(['roles' => ['sales']]);

    $this->actingAs($user)
        ->post(route('bug-reports.store'), bugReportPayload(['screenshot' => null, 'note' => '']))
        ->assertSessionHasErrors(['screenshot', 'note']);

    $this->actingAs($user)
        ->post(route('bug-reports.store'), bugReportPayload([
            'screenshot' => UploadedFile::fake()->create('log.txt', 10, 'text/plain'),
        ]))
        ->assertSessionHasErrors('screenshot');

    expect(BugReport::count())->toBe(0);
});

test('the report records who is impersonating', function () {
    $admin = User::factory()->create(['roles' => ['admin'], 'name' => 'Dev']);
    $user = User::factory()->create(['roles' => ['sales']]);

    $this->actingAs($user)
        ->withSession([ImpersonationController::SESSION_KEY => $admin->id])
        ->post(route('bug-reports.store'), bugReportPayload())
        ->assertSessionHasNoErrors();

    $report = BugReport::sole();

    expect($report->impersonator_id)->toBe($admin->id)
        ->and($report->context['account']['impersonated_by']['name'])->toBe('Dev');
});

test('guests cannot report errors', function () {
    $this->post(route('bug-reports.store'), bugReportPayload())
        ->assertRedirect(route('login'));

    expect(BugReport::count())->toBe(0);
});

test('only users with the permission can see bug reports and screenshots', function () {
    $report = BugReport::factory()->create();
    $sales = User::factory()->create(['roles' => ['sales']]);

    $this->actingAs($sales)->get(route('developer.bug-reports.index'))->assertForbidden();
    $this->actingAs($sales)->get(route('developer.bug-reports.screenshot', $report))->assertForbidden();
    $this->actingAs($sales)->patch(route('developer.bug-reports.update', $report), ['status' => 'resolved'])->assertForbidden();
    $this->actingAs($sales)->delete(route('developer.bug-reports.destroy', $report))->assertForbidden();
});

test('developer sees open reports by default and can filter', function () {
    $admin = User::factory()->create(['roles' => ['admin']]);
    $open = BugReport::factory()->create(['note' => 'Masih error']);
    $resolved = BugReport::factory()->resolved($admin)->create();

    $this->actingAs($admin)
        ->get(route('developer.bug-reports.index'))
        ->assertInertia(fn (Assert $page) => $page
            ->component('developer/BugReports')
            ->where('status', 'open')
            ->where('openCount', 1)
            ->has('reports', 1)
            ->where('reports.0.id', $open->id)
            ->where('reports.0.note', 'Masih error')
            ->where('reports.0.screenshot_url', route('developer.bug-reports.screenshot', $open))
            ->where('reports.0.screenshot_file', Storage::disk(BugReport::SCREENSHOT_DISK)->path($open->screenshot_path))
        );

    $this->actingAs($admin)
        ->get(route('developer.bug-reports.index', ['status' => 'all']))
        ->assertInertia(fn (Assert $page) => $page->has('reports', 2));

    // A notification link opens a report even when it is outside the filter.
    $this->actingAs($admin)
        ->get(route('developer.bug-reports.index', ['report' => $resolved->id]))
        ->assertInertia(fn (Assert $page) => $page
            ->where('selectedId', $resolved->id)
            ->has('reports', 2)
            ->where('reports.0.id', $resolved->id)
        );
});

test('developer can view the screenshot', function () {
    $admin = User::factory()->create(['roles' => ['admin']]);
    $report = BugReport::factory()->create(['screenshot_path' => 'bug-reports/shot.png']);
    Storage::disk(BugReport::SCREENSHOT_DISK)->put('bug-reports/shot.png', 'image-bytes');

    $this->actingAs($admin)
        ->get(route('developer.bug-reports.screenshot', $report))
        ->assertOk();
});

test('view-only permission cannot resolve or delete reports', function () {
    Role::factory()->withPermissions(['developer.bug_reports'])->create(['slug' => 'bug_viewer']);
    $viewer = User::factory()->create(['roles' => ['bug_viewer']]);
    $report = BugReport::factory()->create();

    $this->actingAs($viewer)->get(route('developer.bug-reports.index'))->assertOk();
    $this->actingAs($viewer)->patch(route('developer.bug-reports.update', $report), ['status' => 'resolved'])->assertForbidden();
    $this->actingAs($viewer)->delete(route('developer.bug-reports.destroy', $report))->assertForbidden();
});

test('developer can resolve, reopen and delete a report', function () {
    $admin = User::factory()->create(['roles' => ['admin']]);
    $report = BugReport::factory()->create(['screenshot_path' => 'bug-reports/shot.png']);
    Storage::disk(BugReport::SCREENSHOT_DISK)->put('bug-reports/shot.png', 'image-bytes');

    $this->actingAs($admin)
        ->patch(route('developer.bug-reports.update', $report), ['status' => 'resolved'])
        ->assertRedirect();

    expect($report->fresh())
        ->status->toBe(BugReport::RESOLVED)
        ->resolved_by->toBe($admin->id)
        ->resolved_at->not->toBeNull();

    $this->actingAs($admin)
        ->patch(route('developer.bug-reports.update', $report), ['status' => 'open'])
        ->assertRedirect();

    expect($report->fresh())
        ->status->toBe(BugReport::OPEN)
        ->resolved_by->toBeNull();

    $this->actingAs($admin)
        ->delete(route('developer.bug-reports.destroy', $report))
        ->assertRedirect();

    expect(BugReport::count())->toBe(0);
    Storage::disk(BugReport::SCREENSHOT_DISK)->assertMissing('bug-reports/shot.png');
});
