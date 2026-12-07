<?php

use App\Models\Driver;
use App\Models\PrioTransaction;
use App\Models\Vehicle;
use App\Models\VehicleAllocation;
use App\Services\PrioFuelCsvImportService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

uses(RefreshDatabase::class);

it('preserves a settlement exclusion when the same prio csv is imported again', function () {
    $driver = Driver::factory()->create();
    $vehicle = Vehicle::factory()->create([
        'license_plate' => 'AA-11-BB',
    ]);

    VehicleAllocation::factory()->create([
        'vehicle_id' => $vehicle->id,
        'driver_id' => $driver->id,
        'starts_at' => '2026-12-01 00:00:00',
        'ends_at' => '2026-12-07 23:59:59',
        'status' => 'closed',
    ]);

    $csvPath = storage_path('framework/testing/prio-'.Str::random(8).'.csv');
    file_put_contents($csvPath, implode("\n", [
        'StartDate;CardCode;MobileRegistration;IdUsage;IdChargingStation;Energy;ChargingTotalValue;TotalValueWithTaxes',
        '2026-12-05 05:44:30;CARD-1;AA-11-BB;USAGE-1;STATION-1;46,148;38,20;46,99',
    ]));

    $service = app(PrioFuelCsvImportService::class);
    $firstResult = $service->import($csvPath);
    $excludedAt = Carbon::parse('2026-12-07 09:00:00');
    PrioTransaction::query()->sole()->forceFill([
        'settlement_excluded_at' => $excludedAt,
        'settlement_excluded_driver_id' => $driver->id,
        'settlement_exclusion_reason' => 'Driver does not use PRIO',
    ])->save();
    $secondResult = $service->import($csvPath);
    $transaction = PrioTransaction::query()->sole();

    expect($firstResult['inserted'])->toBe(1)
        ->and($secondResult['inserted'])->toBe(0)
        ->and($secondResult['updated'])->toBe(1)
        ->and($transaction->occurred_at?->format('Y-m-d H:i:s'))->toBe('2026-12-05 05:44:30')
        ->and($transaction->driver_id)->toBe($driver->id)
        ->and($transaction->assignment_status)->toBe('ok')
        ->and($transaction->settlement_excluded_at?->format('Y-m-d H:i:s'))->toBe($excludedAt->format('Y-m-d H:i:s'))
        ->and($transaction->settlement_excluded_driver_id)->toBe($driver->id)
        ->and($transaction->settlement_exclusion_reason)->toBe('Driver does not use PRIO');
});
