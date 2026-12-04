<?php

use App\Models\User;
use App\Services\LogReader;
use Illuminate\Support\Facades\File;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    $this->logDirectory = storage_path('framework/testing/logs-'.uniqid());
    File::ensureDirectoryExists($this->logDirectory);

    File::put($this->logDirectory.'/laravel.log', implode("\n", [
        '[2026-11-01 10:00:00] local.INFO: First info message',
        '[2026-11-02 11:00:00] local.ERROR: Something broke {"userId":7,"url":"http://app.test/x","exception":"[object] (RuntimeException(code: 0): Something broke at /app/Foo.php:10)',
        '[stacktrace]',
        '#0 /app/Bar.php(20): Foo->run()',
        '#1 /app/vendor/laravel/framework/Kernel.php(5): Bar->handle()',
        '#2 [internal function]: Closure->__invoke()',
        '#3 {main}',
        '',
        '[previous exception] [object] (LogicException(code: 3): Root cause at /app/Baz.php:4)',
        '[stacktrace]',
        '#0 {main}',
        '"} ',
        '[2026-11-03 12:00:00] production.WARNING: Careful now',
    ]));

    app()->instance(LogReader::class, new LogReader($this->logDirectory));
});

afterEach(function () {
    File::deleteDirectory($this->logDirectory);
});

test('non-admin users cannot access the error log', function (array $roles) {
    $this->actingAs(User::factory()->create(['roles' => $roles]))
        ->get(route('developer.error-logs.index'))
        ->assertForbidden();
})->with([[['sales']], [['teknisi']], [['collector']]]);

test('admin sees parsed log entries newest first', function () {
    $this->actingAs(User::factory()->create(['roles' => ['admin']]))
        ->get(route('developer.error-logs.index'))
        ->assertInertia(fn (Assert $page) => $page
            ->component('developer/ErrorLogs')
            ->where('selectedFile', 'laravel.log')
            ->has('files', 1)
            ->has('entries', 3)
            ->where('entries.0.level', 'warning')
            ->where('entries.0.environment', 'production')
            ->where('entries.1.level', 'error')
            ->where('entries.1.message', 'Something broke')
            ->where('entries.1.exception.class', 'RuntimeException')
            ->where('entries.1.exception.file', '/app/Foo.php')
            ->where('entries.1.exception.line', 10)
            ->where('entries.1.previous.0.class', 'LogicException')
            ->where('entries.1.previous.0.message', 'Root cause')
            ->where('entries.1.context_data', ['userId' => 7, 'url' => 'http://app.test/x'])
            ->has('entries.1.stack', 4)
            ->where('entries.1.stack.0.file', '/app/Bar.php')
            ->where('entries.1.stack.0.line', 20)
            ->where('entries.1.stack.0.is_vendor', false)
            ->where('entries.1.stack.1.is_vendor', true)
            ->where('entries.1.stack.2.call', 'Closure->__invoke()')
            ->where('entries.1.raw', fn (string $raw) => str_contains($raw, '#0 /app/Bar.php(20)'))
            ->where('entries.0.exception', null)
            ->where('entries.2.message', 'First info message')
        );
});

test('admin can filter log entries by level', function () {
    $this->actingAs(User::factory()->create(['roles' => ['admin']]))
        ->get(route('developer.error-logs.index', ['level' => 'error']))
        ->assertInertia(fn (Assert $page) => $page
            ->has('entries', 1)
            ->where('entries.0.level', 'error')
        );
});

test('unknown file names fall back to the newest log and cannot traverse paths', function () {
    $this->actingAs(User::factory()->create(['roles' => ['admin']]))
        ->get(route('developer.error-logs.index', ['file' => '../../.env']))
        ->assertInertia(fn (Assert $page) => $page->where('selectedFile', 'laravel.log'));
});

test('admin can view source lines around a project file', function () {
    $this->actingAs(User::factory()->create(['roles' => ['admin']]))
        ->getJson(route('developer.error-logs.source', ['path' => base_path('app/Models/User.php'), 'line' => 5]))
        ->assertOk()
        ->assertJsonPath('path', 'app/Models/User.php')
        ->assertJsonPath('line', 5)
        ->assertJsonPath('lines.0.number', 1)
        ->assertJsonPath('lines.0.code', '<?php');
});

test('source viewer refuses files outside the project or non-php files', function (string $path) {
    $this->actingAs(User::factory()->create(['roles' => ['admin']]))
        ->getJson(route('developer.error-logs.source', ['path' => $path, 'line' => 1]))
        ->assertNotFound();
})->with([
    '.env' => ['.env'],
    'outside project' => ['../../../Windows/win.ini'],
    'missing file' => ['app/DoesNotExist.php'],
]);

test('non-admin users cannot view source lines', function () {
    $this->actingAs(User::factory()->create(['roles' => ['sales']]))
        ->getJson(route('developer.error-logs.source', ['path' => 'app/Models/User.php', 'line' => 1]))
        ->assertForbidden();
});

test('admin can clear a log file after confirming password', function () {
    $this->actingAs(User::factory()->create(['roles' => ['admin']]))
        ->withSession(['auth.password_confirmed_at' => time()])
        ->delete(route('developer.error-logs.destroy'), ['file' => 'laravel.log'])
        ->assertRedirect(route('developer.error-logs.index', ['file' => 'laravel.log']));

    expect(File::get($this->logDirectory.'/laravel.log'))->toBe('');
});

test('clearing a log file requires password confirmation', function () {
    $this->actingAs(User::factory()->create(['roles' => ['admin']]))
        ->delete(route('developer.error-logs.destroy'), ['file' => 'laravel.log'])
        ->assertRedirect(route('password.confirm'));

    expect(File::get($this->logDirectory.'/laravel.log'))->not->toBe('');
});

test('logged exceptions carry request context for debugging', function () {
    Route::middleware('web')->post('/__error-log-test', fn () => throw new RuntimeException('boom'));
    Log::spy();

    $this->withoutMiddleware(Illuminate\Foundation\Http\Middleware\ValidateCsrfToken::class)
        ->post('/__error-log-test', ['name' => 'x', 'password' => 'secret']);

    Log::shouldHaveReceived('error')->withArgs(fn (string $message, array $context) => $message === 'boom'
        && $context['url'] === url('/__error-log-test')
        && $context['method'] === 'POST'
        && $context['input_keys'] === ['name', 'password']
        && ! str_contains(json_encode($context['input_keys']), 'secret'));
});
