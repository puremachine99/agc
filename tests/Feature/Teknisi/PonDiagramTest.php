<?php

use App\Models\Client;
use App\Models\Odc;
use App\Models\Odp;
use App\Models\Olt;
use App\Models\Sales;
use App\Models\Teknisi;
use App\Models\User;
use App\Models\WorkOrder;

function diagramClient(string $name, ?Odp $odp): Client
{
    return Client::create([
        'sales_id' => Sales::factory()->create()->id,
        'odp_id' => $odp?->id,
        'name' => $name,
        'status' => Client::STATUS_ACTIVE,
        'joined_at' => now(),
    ]);
}

/**
 * @return array{0: User, 1: WorkOrder}
 */
function diagramJob(Client $client): array
{
    $user = User::factory()->create(['roles' => ['teknisi']]);
    $teknisi = Teknisi::create(['user_id' => $user->id, 'name' => 'Teknisi', 'type' => 'maintenance']);

    return [$user, WorkOrder::create([
        'client_id' => $client->id,
        'teknisi_id' => $teknisi->id,
        'type' => 'maintenance',
        'status' => 'pending',
    ])];
}

test('the diagram shows only the PON of the broken client, down to every client, with its path marked', function () {
    $olt = Olt::factory()->create(['code' => 'OLT-1']);
    $odcPon1 = Odc::factory()->create(['olt_id' => $olt->id, 'pon_port' => 1, 'code' => 'ODC-A']);
    $cascadedOdc = Odc::factory()->create(['olt_id' => $olt->id, 'parent_odc_id' => $odcPon1->id, 'code' => 'ODC-A2']);
    $otherPonOdc = Odc::factory()->create(['olt_id' => $olt->id, 'pon_port' => 2, 'code' => 'ODC-B']);

    $odpYanti = Odp::factory()->create(['odc_id' => $cascadedOdc->id, 'code' => 'ODP-1']);
    $odpOther = Odp::factory()->create(['odc_id' => $odcPon1->id, 'code' => 'ODP-2']);
    $odpOtherPon = Odp::factory()->create(['odc_id' => $otherPonOdc->id, 'code' => 'ODP-9']);

    $yanti = diagramClient('Yanti', $odpYanti);
    diagramClient('Tetangga Yanti', $odpYanti);
    diagramClient('Client ODP-2', $odpOther);
    diagramClient('Client PON lain', $odpOtherPon);

    [$user, $workOrder] = diagramJob($yanti);

    $response = $this->actingAs($user)
        ->getJson(route('teknisi.work-orders.pon-diagram', $workOrder))
        ->assertOk();

    $diagram = $response->json('diagram');

    expect($diagram['olt']['code'])->toBe('OLT-1')
        ->and($diagram['pon_port'])->toBe(1)
        ->and($diagram['client_id'])->toBe($yanti->id)
        ->and($diagram['odcs'])->toHaveCount(1)
        ->and($diagram['odcs'][0]['code'])->toBe('ODC-A')
        ->and($diagram['odcs'][0]['on_path'])->toBeTrue()
        ->and($diagram['odcs'][0]['odps'][0]['code'])->toBe('ODP-2')
        ->and($diagram['odcs'][0]['odps'][0]['on_path'])->toBeFalse()
        ->and($diagram['odcs'][0]['children'][0]['code'])->toBe('ODC-A2')
        ->and($diagram['odcs'][0]['children'][0]['odps'][0]['on_path'])->toBeTrue()
        ->and(collect($diagram['odcs'][0]['children'][0]['odps'][0]['clients'])->pluck('name')->all())->toBe(['Tetangga Yanti', 'Yanti']);

    expect(json_encode($diagram))->not->toContain('PON lain');
});

test('a client not yet connected to the network gets no diagram instead of an error', function () {
    [$user, $workOrder] = diagramJob(diagramClient('Belum terdaftar', null));

    $this->actingAs($user)
        ->getJson(route('teknisi.work-orders.pon-diagram', $workOrder))
        ->assertOk()
        ->assertJson(['diagram' => null]);
});

test('a teknisi not on the job cannot open its diagram', function () {
    $odp = Odp::factory()->create();
    [, $workOrder] = diagramJob(diagramClient('Yanti', $odp));
    $other = User::factory()->create(['roles' => ['teknisi']]);
    Teknisi::create(['user_id' => $other->id, 'name' => 'Lain', 'type' => 'maintenance']);

    $this->actingAs($other)
        ->getJson(route('teknisi.work-orders.pon-diagram', $workOrder))
        ->assertForbidden();
});
