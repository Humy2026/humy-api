<?php

use App\Models\User;
use App\UserRole;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/*
|--------------------------------------------------------------------------
| Test Case
|--------------------------------------------------------------------------
|
| The closure you provide to your test functions is always bound to a specific PHPUnit test
| case class. By default, that class is "PHPUnit\Framework\TestCase". Of course, you may
| need to change it using the "pest()" function to bind different classes or traits.
|
*/

pest()->extend(TestCase::class)
 // ->use(RefreshDatabase::class)
    ->in('Feature');

/*
|--------------------------------------------------------------------------
| Expectations
|--------------------------------------------------------------------------
|
| When you're writing tests, you often need to check that values meet certain conditions. The
| "expect()" function gives you access to a set of "expectations" methods that you can use
| to assert different things. Of course, you may extend the Expectation API at any time.
|
*/

expect()->extend('toBeOne', function () {
    return $this->toBe(1);
});

/*
|--------------------------------------------------------------------------
| Functions
|--------------------------------------------------------------------------
|
| While Pest is very powerful out-of-the-box, you may have some testing code specific to your
| project that you don't want to repeat in every file. Here you can also expose helpers as
| global functions to help you to reduce the number of lines of code in your test files.
|
*/

function something()
{
    // ..
}

function bookingUser(UserRole $role): User
{
    $user = User::factory()->create();
    $user->role = $role;
    $user->save();
    $user->profile()->create([]);

    return $user;
}

function bookingScenario(): array
{
    $customer = bookingUser(UserRole::Customer);
    $carer = bookingUser(UserRole::Carer);
    $service = $carer->profile->services()->create([
        'tipo' => 'ninos', 'precio_hora' => '20.01', 'estado' => 'activo', 'descripcion' => 'Acompañamiento',
    ]);
    $slot = $carer->profile->availabilitySlots()->create([
        'dia_semana' => 1, 'hora_inicio' => '08:00', 'hora_fin' => '20:00',
        'duracion_minima_minutos' => 60, 'aviso_previo_horas' => 0,
    ]);

    return compact('customer', 'carer', 'service', 'slot');
}

function bookingPayload(array $scenario, array $changes = []): array
{
    return array_replace([
        'carer_profile_id' => $scenario['carer']->profile->id,
        'carer_service_id' => $scenario['service']->id,
        'fecha_servicio' => '2026-11-02', 'hora_inicio' => '09:00', 'duracion_minutos' => 90,
        'direccion_servicio' => 'Dirección privada del servicio', 'notas' => 'Instrucciones privadas',
    ], $changes);
}
