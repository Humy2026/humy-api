<?php

use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Symfony\Component\Process\Process;

uses(DatabaseMigrations::class);

it('serializes concurrent default address creations in MySQL', function () {
    if (config('database.default') !== 'mysql') {
        $this->markTestSkipped('Requires MySQL row locks.');
    }

    $user = User::factory()->create();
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
    for ($i = 0; $i < 4; $i++) {
        $request = Illuminate\Http\Request::create('/api/v1/profile/addresses', 'POST', [], [], [], [
            'HTTP_ACCEPT' => 'application/json',
            'CONTENT_TYPE' => 'application/json',
            'HTTP_AUTHORIZATION' => 'Bearer '.$input['token'],
        ], json_encode(['address_line_1' => 'Concurrent '.$i, 'is_default' => true]));
        $response = $kernel->handle($request);
        if ($response->getStatusCode() !== 201) {
            fwrite(STDERR, 'Unexpected status: '.$response->getStatusCode());
            exit(1);
        }
        $kernel->terminate($request, $response);
    }
    CODE;

    $processes = [];
    try {
        for ($i = 0; $i < 3; $i++) {
            $process = new Process([PHP_BINARY, '-r', $worker], base_path());
            $process->setInput(json_encode(['database' => config('database.connections.mysql'), 'token' => $token]));
            $process->setTimeout(30);
            $process->start();
            $processes[] = $process;
        }
        foreach ($processes as $process) {
            $process->wait();
            expect($process->isSuccessful())->toBeTrue($process->getErrorOutput());
        }
    } finally {
        foreach ($processes as $process) {
            if ($process->isRunning()) {
                $process->stop();
            }
        }
    }

    expect($profile->addresses()->count())->toBe(12);
    expect($profile->addresses()->where('is_default', true)->count())->toBe(1);
});
