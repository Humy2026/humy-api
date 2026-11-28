<?php

use App\Models\User;
use App\UserRole;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

function publicCarer(UserRole $role = UserRole::Carer, string $city = 'Bogotá', string $category = 'ninos', string $price = '20000.00', string $state = 'activo'): User
{
    $user = User::factory()->create();
    $user->role = $role;
    $user->save();
    $profile = $user->profile()->create(['ciudad' => $city, 'descripcion_general_servicio' => 'Acompañamiento']);
    $profile->services()->create(['tipo' => $category, 'precio_hora' => $price, 'estado' => $state]);

    return $user;
}

it('lists and shows active carers anonymously without exposing private fields', function () {
    $user = publicCarer();
    $profile = $user->profile;
    $profile->fill([
        'dni' => 'PRIVATE-DNI', 'fecha_nacimiento' => '1990-01-01', 'direccion' => 'PRIVATE-ADDRESS',
        'codigo_postal' => 'PRIVATE-POSTAL', 'preferencias' => 'PRIVATE-PREFS', 'certificaciones' => 'PRIVATE-CERTS',
        'descripcion_personal' => 'Presentación', 'idiomas' => 'Español', 'experiencia' => '5 años',
        'area_ocupacional' => 'Cuidado',
    ])->save();
    $profile->addresses()->create(['address_line_1' => 'PRIVATE-HOME']);
    $profile->careRecipients()->create(['nombre' => 'PRIVATE-RECIPIENT', 'tipo_cuidado' => 'ninos']);
    $document = $profile->documents()->make();
    $document->tipo = 'certificado';
    $document->path = 'profiles/private.pdf';
    $document->mime_type = 'application/pdf';
    $document->size = 100;
    $document->save();
    $profile->availabilitySlots()->create([
        'dia_semana' => 1, 'hora_inicio' => '08:00', 'hora_fin' => '12:00',
        'observaciones' => 'PRIVATE-NOTES',
    ]);
    $profile->services()->create(['tipo' => 'mascotas', 'precio_hora' => 100, 'estado' => 'inactivo', 'descripcion' => 'PRIVATE-DRAFT']);
    $list = $this->getJson('/api/v1/carers')->assertOk()->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.nombre', $user->name)->assertJsonPath('data.0.ciudad', 'Bogotá')
        ->assertJsonCount(1, 'data.0.services')->assertJsonPath('data.0.services.0.precio_efectivo', '20000.00');
    $detail = $this->getJson('/api/v1/carers/'.$profile->id)->assertOk()
        ->assertJsonPath('data.id', $profile->id)->assertJsonPath('data.availability.0.hora_inicio', '08:00')
        ->assertJsonPath('data.availability.0.zona_horaria', 'America/Bogota');
    expect($detail->json('data'))->toBe($list->json('data.0'));
    expect(array_keys($detail->json('data')))->toBe([
        'id', 'nombre', 'ciudad', 'idiomas', 'descripcion_personal', 'area_ocupacional', 'experiencia',
        'descripcion_general_servicio', 'services', 'availability',
    ]);
    expect(array_keys($detail->json('data.services.0')))->toBe([
        'id', 'tipo', 'descripcion', 'precio_hora', 'oferta_activa', 'precio_oferta', 'precio_efectivo',
    ]);
    expect(array_keys($detail->json('data.availability.0')))->toBe([
        'dia_semana', 'hora_inicio', 'hora_fin', 'duracion_minima_minutos', 'aviso_previo_horas', 'zona_horaria',
    ]);
    foreach ([$list, $detail] as $response) {
        expect($response->getContent())->not->toContain('PRIVATE-')->not->toContain($user->email)
            ->not->toContain('profiles/private.pdf');
    }
});

it('returns empty results and 404 for profiles that are not active carers', function (UserRole $role, string $state) {
    $user = publicCarer($role, state: $state);
    $this->getJson('/api/v1/carers')->assertOk()->assertJsonCount(0, 'data')->assertJsonPath('meta.total', 0);
    $this->getJson('/api/v1/carers/'.$user->profile->id)->assertNotFound();
})->with([
    [UserRole::Customer, 'activo'], [UserRole::Admin, 'activo'], [UserRole::Carer, 'inactivo'],
]);

it('hides carers after their final active service is removed or deactivated', function (string $action) {
    $user = publicCarer();
    $service = $user->profile->services()->firstOrFail();
    if ($action === 'delete') {
        $service->delete();
    } else {
        $service->update(['estado' => 'inactivo']);
    }
    $this->getJson('/api/v1/carers')->assertJsonCount(0, 'data');
    $this->getJson('/api/v1/carers/'.$user->profile->id)->assertNotFound();
})->with(['delete', 'deactivate']);

it('returns 404 for missing profiles and invalid public identifiers', function (string $identifier) {
    $this->getJson('/api/v1/carers/'.$identifier)->assertNotFound();
})->with(['999999', 'invalid']);

it('filters by city category weekday and the effective price of the same active service', function () {
    $match = publicCarer();
    $match->profile->services()->firstOrFail()->update(['oferta_activa' => true, 'precio_oferta' => '15000.00']);
    $match->profile->availabilitySlots()->create(['dia_semana' => 1, 'hora_inicio' => '09:00', 'hora_fin' => '12:00']);
    $wrongPrice = publicCarer(price: '25000.00');
    $wrongPrice->profile->services()->create(['tipo' => 'mascotas', 'precio_hora' => '15000.00', 'estado' => 'activo']);
    $wrongPrice->profile->availabilitySlots()->create(['dia_semana' => 1, 'hora_inicio' => '09:00', 'hora_fin' => '12:00']);
    publicCarer(city: 'Medellín', price: '15000.00');
    publicCarer(category: 'mascotas', price: '15000.00');
    publicCarer(price: '15000.00');
    $this->getJson('/api/v1/carers?ciudad=Bogot%C3%A1&tipo=ninos&precio_min=15000&precio_max=15000&dia_semana=1')
        ->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $match->profile->id)
        ->assertJsonPath('data.0.services.0.precio_efectivo', '15000.00');
});

it('does not use inactive services or disabled offers to satisfy public price filters', function () {
    $user = publicCarer(price: '20000.00');
    $user->profile->services()->firstOrFail()->update(['oferta_activa' => false, 'precio_oferta' => '10000.00']);
    $user->profile->services()->create(['tipo' => 'mascotas', 'precio_hora' => '5000.00', 'estado' => 'inactivo']);
    $this->getJson('/api/v1/carers?precio_max=15000')->assertJsonCount(0, 'data');
    $this->getJson('/api/v1/carers?tipo=mascotas')->assertJsonCount(0, 'data');
    $this->getJson('/api/v1/carers/'.$user->profile->id)->assertJsonPath('data.services.0.precio_oferta', null)
        ->assertJsonPath('data.services.0.precio_efectivo', '20000.00');
});

it('paginates carers in a stable order with bounded page sizes', function () {
    $first = publicCarer();
    $second = publicCarer();
    $third = publicCarer();
    $this->getJson('/api/v1/carers?per_page=2')->assertOk()->assertJsonCount(2, 'data')
        ->assertJsonPath('data.0.id', $first->profile->id)->assertJsonPath('data.1.id', $second->profile->id)
        ->assertJsonPath('meta.total', 3)->assertJsonPath('meta.per_page', 2)->assertJsonPath('meta.last_page', 2);
    $this->getJson('/api/v1/carers?per_page=2&page=2')->assertOk()->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.id', $third->profile->id);
    $this->getJson('/api/v1/carers')->assertJsonPath('meta.per_page', 15);
});

it('returns 422 for malformed public filters', function (string $query, string $field) {
    $this->getJson('/api/v1/carers?'.$query)->assertUnprocessable()->assertJsonValidationErrors($field);
})->with([
    ['tipo=otro', 'tipo'], ['tipo[]=ninos', 'tipo'], ['ciudad[]=Bogota', 'ciudad'],
    ['ciudad=', 'ciudad'], ['ciudad='.str_repeat('a', 101), 'ciudad'],
    ['precio_min=-1', 'precio_min'], ['precio_min=abc', 'precio_min'],
    ['precio_min=1.001', 'precio_min'], ['precio_max=100000000', 'precio_max'],
    ['precio_min=20&precio_max=10', 'precio_max'],
    ['dia_semana=0', 'dia_semana'], ['dia_semana=8', 'dia_semana'], ['dia_semana=1.5', 'dia_semana'],
    ['per_page=0', 'per_page'], ['per_page=51', 'per_page'], ['per_page[]=1', 'per_page'],
    ['page=0', 'page'], ['page=1.5', 'page'], ['page=1000001', 'page'],
]);

it('treats city filter SQL fragments as literal values and ignores client sorting', function () {
    publicCarer();
    $this->getJson('/api/v1/carers?ciudad='.urlencode("' OR 1=1 --"))->assertOk()->assertJsonCount(0, 'data');
    $this->getJson('/api/v1/carers?sort='.urlencode('id desc; DROP TABLE users'))->assertOk()->assertJsonCount(1, 'data');
    $this->assertDatabaseCount('users', 1);
});
