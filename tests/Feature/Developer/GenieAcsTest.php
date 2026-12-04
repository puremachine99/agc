<?php

use App\Models\User;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    config(['services.genieacs.url' => 'http://acs.test:7557']);
});

function genieAdmin(): User
{
    return User::factory()->create(['roles' => ['admin']]);
}

test('only admins can open the GenieACS page and its endpoints', function () {
    $sales = User::factory()->create(['roles' => ['sales']]);

    $this->actingAs($sales)->get(route('developer.genieacs.index'))->assertForbidden();
    $this->actingAs($sales)->get(route('developer.genieacs.devices'))->assertForbidden();
    $this->actingAs($sales)->postJson(route('developer.genieacs.tasks.enqueue'), [])->assertForbidden();
    $this->actingAs($sales)->deleteJson(route('developer.genieacs.devices.destroy'), ['device' => 'x'])->assertForbidden();
});

test('admin sees the page with the configured server', function () {
    $this->withoutVite()
        ->actingAs(genieAdmin())
        ->get(route('developer.genieacs.index'))
        ->assertInertia(fn (Assert $page) => $page
            ->component('developer/GenieAcs')
            ->where('baseUrl', 'http://acs.test:7557')
            ->has('tasks', 8));
});

test('devices are searched with a query and projection', function () {
    Http::fake(['acs.test:7557/*' => Http::response([['_id' => '202BC1-BM632w-000000']], 200)]);

    $this->actingAs(genieAdmin())
        ->getJson(route('developer.genieacs.devices', [
            'query' => '{"_tags":"test"}',
            'projection' => '_id,_lastInform',
            'limit' => 10,
        ]))
        ->assertOk()
        ->assertJsonPath('ok', true)
        ->assertJsonPath('status', 200)
        ->assertJsonPath('body.0._id', '202BC1-BM632w-000000');

    Http::assertSent(fn (Request $request) => $request->method() === 'GET'
        && str_starts_with($request->url(), 'http://acs.test:7557/devices/?')
        && str_contains($request->url(), 'query=%7B%22_tags%22%3A%22test%22%7D')
        && str_contains($request->url(), 'projection=_id%2C_lastInform')
        && str_contains($request->url(), 'limit=10'));
});

test('a single device is looked up by its exact id', function () {
    Http::fake(['acs.test:7557/*' => Http::response([], 200)]);

    $this->actingAs(genieAdmin())
        ->getJson(route('developer.genieacs.devices', ['id' => '00236a-96318REF-SR360NA0A4%2D0003196']))
        ->assertOk();

    Http::assertSent(fn (Request $request) => str_contains(
        $request->url(),
        'query='.rawurlencode('{"_id":"00236a-96318REF-SR360NA0A4%2D0003196"}'),
    ));
});

test('a task is queued with a connection request and the device id encoded', function () {
    Http::fake(['acs.test:7557/*' => Http::response(['_id' => 'abc'], 200)]);

    $this->actingAs(genieAdmin())
        ->postJson(route('developer.genieacs.tasks.enqueue'), [
            'device' => '00236a-96318REF-SR360NA0A4%2D0003196',
            'task' => [
                'name' => 'setParameterValues',
                'parameterValues' => [['InternetGatewayDevice.ManagementServer.UpgradesManaged', false, 'xsd:boolean']],
                'ignored' => 'dropped',
            ],
            'connection_request' => true,
            'timeout' => 3000,
        ])
        ->assertOk()
        ->assertJsonPath('status', 200);

    Http::assertSent(function (Request $request) {
        return $request->method() === 'POST'
            && $request->url() === 'http://acs.test:7557/devices/00236a-96318REF-SR360NA0A4%252D0003196/tasks?connection_request&timeout=3000'
            && $request->data() === [
                'name' => 'setParameterValues',
                'parameterValues' => [['InternetGatewayDevice.ManagementServer.UpgradesManaged', false, 'xsd:boolean']],
            ];
    });
});

test('a task without a connection request reports it was queued', function () {
    Http::fake(['acs.test:7557/*' => Http::response(['_id' => 'abc'], 202)]);

    $this->actingAs(genieAdmin())
        ->postJson(route('developer.genieacs.tasks.enqueue'), [
            'device' => 'dev1',
            'task' => ['name' => 'reboot'],
        ])
        ->assertOk()
        ->assertJsonPath('status', 202)
        ->assertJsonPath('ok', true);

    Http::assertSent(fn (Request $request) => $request->url() === 'http://acs.test:7557/devices/dev1/tasks');
});

test('an unknown task name is rejected before reaching GenieACS', function () {
    Http::fake();

    $this->actingAs(genieAdmin())
        ->postJson(route('developer.genieacs.tasks.enqueue'), [
            'device' => 'dev1',
            'task' => ['name' => 'formatDisk'],
        ])
        ->assertUnprocessable();

    Http::assertNothingSent();
});

test('an unreachable GenieACS is reported instead of crashing', function () {
    Http::fake(fn () => throw new ConnectionException('cURL error 7: connection refused'));

    $this->actingAs(genieAdmin())
        ->getJson(route('developer.genieacs.devices'))
        ->assertOk()
        ->assertJsonPath('ok', false)
        ->assertJsonPath('status', 0);
});

test('tags are added and removed with encoded names', function () {
    Http::fake(['acs.test:7557/*' => Http::response('', 200)]);

    $admin = genieAdmin();

    $this->actingAs($admin)->postJson(route('developer.genieacs.tags.add'), ['device' => 'dev 1', 'tag' => 'testing'])->assertOk();
    $this->actingAs($admin)->deleteJson(route('developer.genieacs.tags.remove'), ['device' => 'dev 1', 'tag' => 'testing'])->assertOk();

    Http::assertSent(fn (Request $request) => $request->method() === 'POST' && $request->url() === 'http://acs.test:7557/devices/dev%201/tags/testing');
    Http::assertSent(fn (Request $request) => $request->method() === 'DELETE' && $request->url() === 'http://acs.test:7557/devices/dev%201/tags/testing');
});

test('a device can be deleted', function () {
    Http::fake(['acs.test:7557/*' => Http::response('', 200)]);

    $this->actingAs(genieAdmin())
        ->deleteJson(route('developer.genieacs.devices.destroy'), ['device' => '202BC1-BM632w-000001'])
        ->assertOk();

    Http::assertSent(fn (Request $request) => $request->method() === 'DELETE' && $request->url() === 'http://acs.test:7557/devices/202BC1-BM632w-000001');
});

test('collections can be listed, but only the known ones', function () {
    Http::fake(['acs.test:7557/*' => Http::response([['_id' => 'inform']], 200)]);

    $admin = genieAdmin();

    $this->actingAs($admin)
        ->getJson(route('developer.genieacs.collection', ['collection' => 'presets']))
        ->assertOk()
        ->assertJsonPath('body.0._id', 'inform');

    $this->actingAs($admin)
        ->getJson('/adminstb/developer/genieacs/collections/users')
        ->assertNotFound();

    Http::assertSent(fn (Request $request) => str_starts_with($request->url(), 'http://acs.test:7557/presets/'));
});

test('a preset is saved as JSON and a provision as plain JavaScript', function () {
    Http::fake(['acs.test:7557/*' => Http::response('', 200)]);

    $admin = genieAdmin();
    $preset = '{"weight":0,"precondition":"{\"_tags\": \"test\"}","configurations":[]}';

    $this->actingAs($admin)
        ->putJson(route('developer.genieacs.collection.save', ['collection' => 'presets']), ['name' => 'inform', 'content' => $preset])
        ->assertOk();

    $this->actingAs($admin)
        ->putJson(route('developer.genieacs.collection.save', ['collection' => 'provisions']), ['name' => 'mine', 'content' => 'log("hi");'])
        ->assertOk();

    Http::assertSent(fn (Request $request) => $request->method() === 'PUT'
        && $request->url() === 'http://acs.test:7557/presets/inform'
        && $request->body() === $preset
        && $request->hasHeader('Content-Type', 'application/json'));
    Http::assertSent(fn (Request $request) => $request->method() === 'PUT'
        && $request->url() === 'http://acs.test:7557/provisions/mine'
        && $request->body() === 'log("hi");'
        && $request->hasHeader('Content-Type', 'text/plain'));
});

test('a preset that is not valid JSON is rejected', function () {
    Http::fake();

    $this->actingAs(genieAdmin())
        ->putJson(route('developer.genieacs.collection.save', ['collection' => 'presets']), ['name' => 'bad', 'content' => '{not json'])
        ->assertUnprocessable();

    Http::assertNothingSent();
});

test('tasks, faults and files can be deleted and a task retried', function () {
    Http::fake(['acs.test:7557/*' => Http::response('', 200)]);

    $admin = genieAdmin();

    $this->actingAs($admin)->deleteJson(route('developer.genieacs.collection.destroy', ['collection' => 'faults']), ['item' => '202BC1-BM632w-000000:default'])->assertOk();
    $this->actingAs($admin)->deleteJson(route('developer.genieacs.collection.destroy', ['collection' => 'files']), ['item' => 'fw 1.0.bin'])->assertOk();
    $this->actingAs($admin)->postJson(route('developer.genieacs.tasks.retry'), ['item' => '5403908ef28ea3a25c138adc'])->assertOk();

    Http::assertSent(fn (Request $request) => $request->method() === 'DELETE' && $request->url() === 'http://acs.test:7557/faults/202BC1-BM632w-000000%3Adefault');
    Http::assertSent(fn (Request $request) => $request->method() === 'DELETE' && $request->url() === 'http://acs.test:7557/files/fw%201.0.bin');
    Http::assertSent(fn (Request $request) => $request->method() === 'POST' && $request->url() === 'http://acs.test:7557/tasks/5403908ef28ea3a25c138adc/retry');
});

test('a file is uploaded as the raw body with its metadata as headers', function () {
    Http::fake(['acs.test:7557/*' => Http::response('', 200)]);

    $this->actingAs(genieAdmin())
        ->post(route('developer.genieacs.files.upload'), [
            'name' => 'new_firmware_v1.0.bin',
            'file' => UploadedFile::fake()->createWithContent('fw.bin', 'BINARY'),
            'fileType' => '1 Firmware Upgrade Image',
            'oui' => '123456',
            'productClass' => 'ABC',
            'version' => '1.0',
        ], ['Accept' => 'application/json'])
        ->assertOk()
        ->assertJsonPath('status', 200);

    Http::assertSent(fn (Request $request) => $request->method() === 'PUT'
        && $request->url() === 'http://acs.test:7557/files/new_firmware_v1.0.bin'
        && $request->body() === 'BINARY'
        && $request->hasHeader('fileType', '1 Firmware Upgrade Image')
        && $request->hasHeader('oui', '123456')
        && $request->hasHeader('productClass', 'ABC')
        && $request->hasHeader('version', '1.0'));
});

test('basic auth is sent only when a username is configured', function () {
    config(['services.genieacs.username' => 'nbi', 'services.genieacs.password' => 'secret']);
    Http::fake(['acs.test:7557/*' => Http::response([], 200)]);

    $this->actingAs(genieAdmin())->getJson(route('developer.genieacs.devices'))->assertOk();

    Http::assertSent(fn (Request $request) => $request->hasHeader('Authorization', 'Basic '.base64_encode('nbi:secret')));
});
