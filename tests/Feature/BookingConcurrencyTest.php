<?php

use App\BookingStatus;
use App\Models\Booking;
use App\Models\User;
use App\Services\BookingManager;
use App\UserRole;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Support\Facades\DB;
use Symfony\Component\Process\Process;

uses(DatabaseMigrations::class);

beforeEach(function () {
    if (config('database.default') !== 'mysql') {
        $this->markTestSkipped('Requires MySQL row locks.');
    }
    $this->travelTo(CarbonImmutable::parse('2026-11-01 12:00:00', 'UTC'));
});

function concurrentBookingRequests(array $requests, int $lockedUserId): array
{
    $worker = <<<'CODE'
    require 'vendor/autoload.php';
    $input = json_decode(stream_get_contents(STDIN), true);
    $app = require 'bootstrap/app.php';
    $app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
    config(['database.default' => 'mysql', 'database.connections.mysql' => $input['database']]);
    Illuminate\Support\Facades\DB::purge('mysql');
    Carbon\CarbonImmutable::setTestNow(Carbon\CarbonImmutable::parse($input['now'], 'UTC'));
    $kernel = $app->make(Illuminate\Contracts\Http\Kernel::class);
    echo "ready\n";
    flush();
    $request = Illuminate\Http\Request::create('/api/v1/'.$input['path'], 'POST', [], [], [], [
        'HTTP_ACCEPT' => 'application/json', 'CONTENT_TYPE' => 'application/json',
        'HTTP_AUTHORIZATION' => 'Bearer '.$input['token'],
    ], json_encode($input['payload']));
    $response = $kernel->handle($request);
    echo $response->getStatusCode();
    $kernel->terminate($request, $response);
    CODE;

    $processes = [];
    $statuses = [];
    DB::beginTransaction();
    User::query()->lockForUpdate()->findOrFail($lockedUserId);
    try {
        foreach ($requests as $request) {
            $process = new Process([PHP_BINARY, '-r', $worker], base_path());
            $process->setInput(json_encode($request + [
                'database' => config('database.connections.mysql'), 'now' => '2026-11-01 12:00:00',
            ]));
            $process->setTimeout(30);
            $process->start();
            $processes[] = $process;
        }
        foreach ($processes as $process) {
            $process->waitUntil(fn ($type, $output) => str_contains($output, 'ready'));
        }
        DB::commit();
        foreach ($processes as $process) {
            $process->wait();
            expect($process->isSuccessful())->toBeTrue($process->getErrorOutput());
            $statuses[] = (int) trim(substr($process->getOutput(), strlen("ready\n")));
        }
    } finally {
        if (DB::transactionLevel() > 0) {
            DB::rollBack();
        }
        foreach ($processes as $process) {
            if ($process->isRunning()) {
                $process->stop();
            }
        }
    }

    sort($statuses);

    return $statuses;
}

it('creates only one of three simultaneous overlapping requests for the same carer or customer', function (string $shared) {
    $s = bookingScenario();
    $requests = [];
    for ($i = 0; $i < 3; $i++) {
        $next = $i === 0 ? $s : bookingScenario();
        if ($shared === 'carer') {
            $next['carer'] = $s['carer'];
            $next['service'] = $s['service'];
        } else {
            $next['customer'] = $s['customer'];
        }
        $requests[] = ['path' => 'bookings', 'payload' => bookingPayload($next), 'token' => $next['customer']->createToken('concurrent')->plainTextToken];
    }
    $statuses = concurrentBookingRequests($requests, $s[$shared]->id);
    expect($statuses)->toBe([201, 422, 422]);
    expect(Booking::query()->count())->toBe(1);
})->with(['carer', 'customer']);

it('serializes conflicting accept and reject actions without losing the winning state', function () {
    $s = bookingScenario();
    $booking = app(BookingManager::class)->create($s['customer'], bookingPayload($s));
    $token = $s['carer']->createToken('concurrent')->plainTextToken;
    $statuses = concurrentBookingRequests([
        ['path' => 'bookings/'.$booking->id.'/accept', 'token' => $token, 'payload' => []],
        ['path' => 'bookings/'.$booking->id.'/reject', 'token' => $token, 'payload' => ['motivo_rechazo' => 'No disponible']],
    ], $s['carer']->id);
    expect($statuses)->toBe([200, 422]);
    expect($booking->fresh()->estado)->toBeIn([BookingStatus::Accepted, BookingStatus::Rejected]);
    expect($booking->fresh()->respondida_en->toISOString())->toBe('2026-11-01T12:00:00.000000Z');
});

it('allows adjacent simultaneous bookings without deadlock', function () {
    $s = bookingScenario();
    $other = bookingUser(UserRole::Customer);
    $statuses = concurrentBookingRequests([
        ['path' => 'bookings', 'token' => $s['customer']->createToken('concurrent')->plainTextToken, 'payload' => bookingPayload($s)],
        ['path' => 'bookings', 'token' => $other->createToken('concurrent')->plainTextToken, 'payload' => bookingPayload($s, ['hora_inicio' => '10:30'])],
    ], $s['carer']->id);
    expect($statuses)->toBe([201, 201]);
    expect(Booking::query()->count())->toBe(2);
});
