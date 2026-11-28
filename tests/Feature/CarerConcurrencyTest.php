<?php

use App\Models\User;
use App\UserRole;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Support\Facades\DB;
use Symfony\Component\Process\Process;

uses(DatabaseMigrations::class);

it('returns one 201 and two 422 responses for concurrent conflicting carer creations in MySQL', function (string $path, string $relation, array $payload) {
    if (config('database.default') !== 'mysql') {
        $this->markTestSkipped('Requires MySQL row locks.');
    }

    $user = User::factory()->create();
    $user->role = UserRole::Carer;
    $user->save();
    $profile = $user->profile()->create([]);
    $token = $user->createToken('concurrency-test')->plainTextToken;
    $worker = <<<'CODE'
    require 'vendor/autoload.php';
    $input = json_decode(stream_get_contents(STDIN), true);
    $app = require 'bootstrap/app.php';
    $app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
    config(['database.default' => 'mysql', 'database.connections.mysql' => $input['database']]);
    Illuminate\Support\Facades\DB::purge('mysql');
    $kernel = $app->make(Illuminate\Contracts\Http\Kernel::class);
    echo "ready\n";
    flush();
    $request = Illuminate\Http\Request::create('/api/v1/profile/'.$input['path'], 'POST', [], [], [], [
        'HTTP_ACCEPT' => 'application/json',
        'CONTENT_TYPE' => 'application/json',
        'HTTP_AUTHORIZATION' => 'Bearer '.$input['token'],
    ], json_encode($input['payload']));
    $response = $kernel->handle($request);
    echo $response->getStatusCode();
    $kernel->terminate($request, $response);
    CODE;

    $processes = [];
    $statuses = [];
    $connection = DB::connection();
    $connection->beginTransaction();
    User::query()->lockForUpdate()->findOrFail($user->id);
    try {
        for ($i = 0; $i < 3; $i++) {
            $process = new Process([PHP_BINARY, '-r', $worker], base_path());
            $process->setInput(json_encode([
                'database' => config('database.connections.mysql'), 'token' => $token,
                'path' => $path, 'payload' => $payload,
            ]));
            $process->setTimeout(30);
            $process->start();
            $processes[] = $process;
        }
        foreach ($processes as $process) {
            $process->waitUntil(fn ($type, $output) => str_contains($output, 'ready'));
        }
        $connection->commit();
        foreach ($processes as $process) {
            $process->wait();
            expect($process->isSuccessful())->toBeTrue($process->getErrorOutput());
            $statuses[] = (int) trim(substr($process->getOutput(), strlen("ready\n")));
        }
    } finally {
        if ($connection->transactionLevel() > 0) {
            $connection->rollBack();
        }
        foreach ($processes as $process) {
            if ($process->isRunning()) {
                $process->stop();
            }
        }
    }

    sort($statuses);
    expect($statuses)->toBe([201, 422, 422]);
    expect($profile->{$relation}()->count())->toBe(1);
})->with([
    ['services', 'services', ['tipo' => 'ninos', 'precio_hora' => 100]],
    ['availability-slots', 'availabilitySlots', ['dia_semana' => 1, 'hora_inicio' => '09:00', 'hora_fin' => '12:00']],
]);
