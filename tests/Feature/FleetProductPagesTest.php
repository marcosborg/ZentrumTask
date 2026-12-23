<?php

use App\Models\Board;
use App\Models\Stage;
use App\Models\Task;
use App\Models\Vehicle;
use App\Models\VehicleWebsitePhoto;
use App\Services\AndroidPushNotificationService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->withoutVite();
});

function fleetProductSchemas(string $html): array
{
    preg_match_all('~<script\b[^>]*type=["\']application/ld\+json["\'][^>]*>(.*?)</script>~is', $html, $scripts);
    $products = [];

    foreach ($scripts[1] as $json) {
        $schema = json_decode($json, true, 512, JSON_THROW_ON_ERROR);
        foreach ($schema['@graph'] ?? [$schema] as $node) {
            if (in_array('Product', (array) ($node['@type'] ?? []), true)) {
                $products[] = $node;
            }
        }
    }

    return $products;
}

function createWebsiteLeadStage(): Stage
{
    Board::query()->create([
        'name' => 'Arquivo',
        'slug' => 'arquivo',
        'is_active' => false,
        'position' => 0,
    ]);

    $board = Board::query()->create([
        'name' => 'Website',
        'slug' => 'website',
        'is_active' => true,
        'position' => 1,
    ]);

    return Stage::query()->create([
        'board_id' => $board->id,
        'name' => 'Novos contactos',
        'slug' => 'novos-contactos',
        'position' => 1,
        'is_initial' => true,
        'is_final' => false,
        'freeze_sla' => false,
    ]);
}

it('shows tvde vehicles on the homepage and links to the product page', function () {
    $vehicle = Vehicle::query()->create([
        'license_plate' => 'AA-11-BB',
        'vin' => '5YJ3E1EA7JF000001',
        'make' => 'Tesla',
        'model' => 'Model 3',
        'trim' => 'Long Range',
        'source' => 'tvde',
        'status' => 'available',
        'weekly_rental_price' => 325.50,
        'notes' => 'Autonomia alargada e conforto para TVDE.',
    ]);

    Vehicle::query()->create([
        'license_plate' => '55-EE-66',
        'vin' => '5YJ3E1EA7JF000011',
        'make' => 'BMW',
        'model' => 'i4',
        'source' => 'private',
        'status' => 'maintenance',
    ]);

    $home = $this->get('/')
        ->assertSuccessful()
        ->assertDontSee('schema.org/Product', false)
        ->assertSee('Tesla Model 3 Long Range')
        ->assertSee('Tesla')
        ->assertSee('Disponivel')
        ->assertSee('Aluguer semanal')
        ->assertSee('325,50&euro;', false)
        ->assertSee(route('vehicle.index'), false)
        ->assertDontSee('BMW i4')
        ->assertSee(route('vehicle.show', ['vehicle' => $vehicle, 'slug' => $vehicle->publicSlug()]), false);

    expect(fleetProductSchemas($home->getContent()))->toBeEmpty();

    $this->get(route('vehicle.show', ['vehicle' => $vehicle, 'slug' => $vehicle->publicSlug()]))
        ->assertSuccessful()
        ->assertSee('Pedir contacto')
        ->assertSee('Aluguer semanal')
        ->assertSee('325,50&euro;', false)
        ->assertDontSee('Caução')
        ->assertDontSee('Reserva imediata')
        ->assertDontSee('Iniciar reserva')
        ->assertDontSee('Autonomia alargada e conforto para TVDE.')
        ->assertDontSee('Descricao da viatura')
        ->assertDontSee('Ficha publica da viatura TVDE')
        ->assertSee('Conheça esta viatura da frota TVDE da Zentrum e peça informações sobre disponibilidade e aluguer.')
        ->assertSee('application/ld+json', false);
});

it('marks up only the public weekly rental offer on the vehicle page', function (string $status, string $availability) {
    $vehicle = Vehicle::factory()->create([
        'source' => 'tvde',
        'operation' => 'rental',
        'status' => $status,
        'trim' => 'Plus & Comfort',
        'weekly_rental_price' => 325.50,
        'vin' => '5YJ3E1EA7JF000001',
        'notes' => 'Internal fleet information',
    ]);
    $imagePath = 'vehicle-website-photos/public-rental.jpg';
    VehicleWebsitePhoto::query()->create([
        'vehicle_id' => $vehicle->id,
        'photo_path' => $imagePath,
        'sort_order' => 1,
    ]);

    $response = $this->get($vehicle->publicUrl().'?utm_source=test')
        ->assertSuccessful()
        ->assertSee('325,50&euro;', false);
    $products = fleetProductSchemas($response->getContent());

    expect($products)->toHaveCount(1)
        ->and($products[0]['name'])->toBe($vehicle->displayName())
        ->and($products[0]['image'])->toBe([Storage::disk('public')->url($imagePath)])
        ->and($products[0]['offers'])->toMatchArray([
            '@type' => 'Offer',
            'url' => 'https://zentrum-tvde.com'.parse_url($vehicle->publicUrl(), PHP_URL_PATH),
            'businessFunction' => 'http://purl.org/goodrelations/v1#LeaseOut',
            'availability' => 'https://schema.org/'.$availability,
            'priceCurrency' => 'EUR',
            'price' => 325.50,
        ])
        ->and($products[0]['offers']['priceSpecification'])->toMatchArray([
            '@type' => 'UnitPriceSpecification',
            'unitCode' => 'WEE',
            'priceCurrency' => 'EUR',
            'price' => 325.50,
        ])
        ->and(json_encode($products))->not->toContain($vehicle->license_plate, $vehicle->vin, $vehicle->notes);
})->with([
    'available' => ['available', 'InStock'],
    'allocated' => ['allocated', 'OutOfStock'],
]);

it('keeps vehicles without a positive weekly rental price online without a product snippet', function (?int $price) {
    $vehicle = Vehicle::factory()->create([
        'source' => 'tvde',
        'operation' => 'rental',
        'status' => 'available',
        'weekly_rental_price' => $price,
    ]);

    $response = $this->get($vehicle->publicUrl())
        ->assertSuccessful()
        ->assertSee($vehicle->displayName())
        ->assertDontSee('schema.org/Product', false);

    expect(fleetProductSchemas($response->getContent()))->toBeEmpty();
})->with([null, 0]);

it('does not show non tvde vehicles publicly', function () {
    $vehicle = Vehicle::query()->create([
        'license_plate' => '44-DD-55',
        'vin' => '5YJ3E1EA7JF000002',
        'make' => 'BYD',
        'model' => 'Seal',
        'source' => 'private',
        'status' => 'available',
    ]);

    $this->get(route('vehicle.show', ['vehicle' => $vehicle, 'slug' => $vehicle->publicSlug()]))->assertNotFound();
    $this->get('/')->assertDontSee('BYD Seal');
});

it('uses the application form only to request contact without payment details', function () {
    $this->get(route('reserva.show'))
        ->assertSuccessful()
        ->assertSee('Pedido de contacto')
        ->assertSee('Aluguer semanal')
        ->assertSee('As condições são explicadas diretamente no contacto')
        ->assertDontSee('caução', false)
        ->assertDontSee('Multibanco')
        ->assertDontSee('Continuar para pagamento');

    $this->post('/reserva/payment')->assertNotFound();
});

it('shows all tvde vehicles on the full fleet page including unavailable ones', function () {
    $availableVehicle = Vehicle::query()->create([
        'license_plate' => '66-FF-77',
        'vin' => '5YJ3E1EA7JF000021',
        'make' => 'Tesla',
        'model' => 'Model Y',
        'source' => 'tvde',
        'status' => 'available',
        'weekly_rental_price' => 410,
    ]);

    $unavailableVehicle = Vehicle::query()->create([
        'license_plate' => '77-GG-88',
        'vin' => '5YJ3E1EA7JF000022',
        'make' => 'Mercedes',
        'model' => 'EQA',
        'source' => 'tvde',
        'status' => 'allocated',
    ]);

    Vehicle::query()->create([
        'license_plate' => '88-HH-99',
        'vin' => '5YJ3E1EA7JF000023',
        'make' => 'Audi',
        'model' => 'Q4',
        'source' => 'private',
        'status' => 'available',
    ]);

    $listing = $this->get(route('vehicle.index'))
        ->assertSuccessful()
        ->assertSee('<title>Aluguer de carros para TVDE | Zentrum TVDE</title>', false)
        ->assertSee('<h1 class="fleet-index-title">Aluguer de carros para TVDE</h1>', false)
        ->assertSee('<meta name="description" content="Consulte os carros disponíveis para aluguer TVDE', false)
        ->assertSee(route('slot.show'), false)
        ->assertDontSee('schema.org/Product', false)
        ->assertSee($availableVehicle->displayName())
        ->assertSee($unavailableVehicle->displayName())
        ->assertSee('Disponivel')
        ->assertSee('Indisponivel')
        ->assertSee('410,00&euro;', false)
        ->assertDontSee('Audi Q4');

    expect(fleetProductSchemas($listing->getContent()))->toBeEmpty();
});

it('prefers website gallery photos over operational vehicle photos on public pages', function () {
    $vehicle = Vehicle::query()->create([
        'license_plate' => '99-II-00',
        'vin' => '5YJ3E1EA7JF000024',
        'make' => 'Nissan',
        'model' => 'Leaf',
        'source' => 'tvde',
        'status' => 'available',
    ]);

    VehicleWebsitePhoto::query()->create([
        'vehicle_id' => $vehicle->id,
        'photo_path' => 'vehicle-website-photos/site-leaf.jpg',
        'sort_order' => 1,
    ]);

    $imageUrl = Storage::disk('public')->url('vehicle-website-photos/site-leaf.jpg');
    $response = $this->get(route('vehicle.show', ['vehicle' => $vehicle, 'slug' => $vehicle->publicSlug()]))
        ->assertSuccessful()
        ->assertDontSee('Ficha publica da viatura TVDE')
        ->assertSee('property="og:image" content="'.$imageUrl.'"', false)
        ->assertSee('name="twitter:image" content="'.$imageUrl.'"', false)
        ->assertSee('src="'.$imageUrl.'"', false);

    expect(substr_count($response->getContent(), 'property="og:image"'))->toBe(1)
        ->and(substr_count($response->getContent(), 'name="twitter:image"'))->toBe(1)
        ->and(substr_count($response->getContent(), 'property="og:title"'))->toBe(1);
});

it('exposes rental and slot offers with a dedicated public slot page', function () {
    $this->get('/')
        ->assertSuccessful()
        ->assertSee(route('vehicle.index'), false)
        ->assertSee(route('slot.show'), false)
        ->assertSee('Tenho viatura própria');

    $this->get(route('slot.show'))
        ->assertSuccessful()
        ->assertSee('30 €')
        ->assertSee('50 €')
        ->assertSee('website_slot')
        ->assertSee('contactos-slot')
        ->assertSee('Pagamentos à segunda-feira');
});

it('versions the public stylesheet by its contents to avoid stale cached styles', function () {
    $stylesheetUrl = asset('website/assets/style.css').'?v='.hash_file('sha256', public_path('website/assets/style.css'));

    $this->get('/')->assertSuccessful()->assertSee($stylesheetUrl, false);
    $this->get(route('slot.show'))->assertSuccessful()->assertSee($stylesheetUrl, false);
});

it('records public slot enquiries separately without enrolling a driver', function (string $pack, string $label) {
    createWebsiteLeadStage();
    $driverCount = \App\Models\Driver::query()->count();

    $this->mock(AndroidPushNotificationService::class, function ($mock): void {
        $mock->shouldReceive('sendNewContactTask')->once();
    });

    $this->from(route('slot.show'))->post(route('contact.submit'), [
        'name' => 'Maria Silva',
        'email' => 'maria@example.com',
        'phone' => '912345678',
        'message' => 'Quero conhecer o Premium para a minha viatura.',
        'page_url' => route('slot.show'),
        'source' => 'website_slot',
        'slot_pack' => $pack,
    ])->assertRedirect(route('slot.show'))->assertSessionHas('contact_success');

    $task = Task::query()->firstOrFail();

    expect($task->meta['source'])->toBe('website_slot')
        ->and($task->meta['slot_pack'])->toBe($pack)
        ->and($task->title)->toBe('Maria Silva — SLOT '.$label)
        ->and($task->description)->toContain('Pack SLOT: '.$label)
        ->and(\App\Models\Driver::query()->count())->toBe($driverCount);
})->with(['base' => ['base', 'Base'], 'premium' => ['premium', 'Premium']]);

it('rejects slot enquiries without a valid pack and preserves form input', function (?string $pack) {
    $this->from(route('slot.show'))->post(route('contact.submit'), [
        'name' => 'Maria Silva',
        'email' => 'maria@example.com',
        'phone' => '912345678',
        'message' => 'Quero integrar a minha viatura.',
        'source' => 'website_slot',
        'slot_pack' => $pack,
    ])->assertRedirect(route('slot.show'))
        ->assertSessionHasErrors('slot_pack')
        ->assertSessionHasInput('name', 'Maria Silva');

    expect(Task::query()->count())->toBe(0);
})->with([null, '', 'unknown']);

it('shows a required pack choice only on the slot form', function () {
    $this->get(route('slot.show'))->assertSuccessful()
        ->assertSee('name="slot_pack" required', false)
        ->assertSee('Escolha o seu pack');

    $this->get('/')->assertSuccessful()->assertDontSee('name="slot_pack"', false);
});

it('creates a kanban task with the vehicle name and contact name when submitting the vehicle form', function () {
    createWebsiteLeadStage();

    $vehicle = Vehicle::query()->create([
        'license_plate' => '22-CC-33',
        'vin' => '5YJ3E1EA7JF000003',
        'make' => 'Hyundai',
        'model' => 'Ioniq 5',
        'trim' => null,
        'source' => 'tvde',
        'status' => 'maintenance',
    ]);

    $this->mock(AndroidPushNotificationService::class, function ($mock): void {
        $mock->shouldReceive('sendNewContactTask')->once();
    });

    $response = $this->post(route('contact.submit'), [
        'name' => 'Joao Silva',
        'email' => 'joao@example.com',
        'phone' => '912345678',
        'message' => 'Quero saber quando posso levantar a viatura.',
        'vehicle_id' => $vehicle->id,
        'page_url' => route('vehicle.show', ['vehicle' => $vehicle, 'slug' => $vehicle->publicSlug()]),
        'source' => 'website_vehicle_product',
    ]);

    $response
        ->assertRedirect()
        ->assertSessionHas('contact_success');

    $task = Task::query()->firstOrFail();

    expect($task->title)->toBe('Lead viatura: Hyundai Ioniq 5 - Joao Silva')
        ->and($task->meta['vehicle_id'])->toBe($vehicle->id)
        ->and($task->meta['vehicle_name'])->toBe('Hyundai Ioniq 5')
        ->and($task->meta['contact_name'])->toBe('Joao Silva')
        ->and($task->meta['source'])->toBe('website_vehicle_product')
        ->and($task->description)->toContain('Viatura: Hyundai Ioniq 5')
        ->and($task->description)->toContain('Estado: Manutencao')
        ->and($task->description)->toContain(route('vehicle.show', ['vehicle' => $vehicle, 'slug' => $vehicle->publicSlug()]));
});
