<?php

use App\Filament\Pages\DriverSettlementsReport;
use App\Models\Driver;
use App\Models\DriverAdjustment;
use App\Models\DriverBalance;
use App\Models\DriverBillingProfile;
use App\Models\DriverSettlement;
use App\Models\PlatformDriverBalance;
use App\Models\Vehicle;
use App\Models\VehicleAllocation;
use App\Services\DriverSettlementCalculator;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;

uses(RefreshDatabase::class);

function createRentalSettlementDriver(string $periodStart = '2026-11-23'): Driver
{
    $driver = Driver::factory()->create();
    $driver->participations()->update(['starts_at' => '2026-01-01']);

    DriverBillingProfile::factory()->create([
        'driver_id' => $driver->id,
        'valid_from' => '2026-01-01',
        'percent_company' => 0,
        'percent_driver' => 100,
        'vat_percent' => 0,
    ]);

    PlatformDriverBalance::query()->create([
        'driver_id' => $driver->id,
        'platform' => 'uber',
        'driver_code' => 'driver-'.$driver->id,
        'period_start' => $periodStart,
        'period_end' => '2026-11-29',
        'net_amount' => 2.39,
        'tips_amount' => 2.39,
        'source_file' => 'uber-original.csv',
        'raw_row' => ['type' => 'tip'],
        'imported_at' => now(),
    ]);

    DriverAdjustment::query()->create([
        'driver_id' => $driver->id,
        'starts_at' => '2026-11-23',
        'recurrence_weeks' => 4,
        'category' => 'caucao',
        'description' => 'Caução recorrente',
        'amount' => 25,
        'external_ref' => 'deposit-'.$driver->id,
        'source_file' => 'manual',
        'raw_row' => ['origin' => 'recurring-rule'],
        'imported_at' => now(),
    ]);

    return $driver;
}

it('does not generate a rental settlement without a vehicle allocation and preserves its inputs', function (): void {
    $driver = createRentalSettlementDriver();

    $result = app(DriverSettlementCalculator::class)
        ->calculate('2026-11-23', '2026-11-29', $driver->id);

    expect($result)->toBe([
        'created' => 0,
        'skipped' => 1,
        'missing_profiles' => 0,
    ])
        ->and(DriverSettlement::query()->where('driver_id', $driver->id)->exists())->toBeFalse()
        ->and(PlatformDriverBalance::query()->where('driver_id', $driver->id)->sole()->raw_row)->toBe(['type' => 'tip'])
        ->and(DriverAdjustment::query()->where('driver_id', $driver->id)->sole()->raw_row)->toBe(['origin' => 'recurring-rule']);
});

it('ignores an overlapping allocation that belongs to another participation', function (): void {
    $driver = createRentalSettlementDriver();
    $otherDriver = Driver::factory()->create();
    $otherParticipation = $otherDriver->participations()->sole();
    $vehicle = Vehicle::factory()->create();

    DB::table('vehicle_allocations')->insert([
        'driver_participation_id' => $otherParticipation->id,
        'operation' => 'rental',
        'vehicle_id' => $vehicle->id,
        'driver_id' => $driver->id,
        'starts_at' => '2026-11-23 00:00:00',
        'ends_at' => null,
        'status' => 'active',
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    $result = app(DriverSettlementCalculator::class)
        ->calculate('2026-11-23', '2026-11-29');

    expect($result['created'])->toBe(0)
        ->and($result['skipped'])->toBe(1)
        ->and(DriverSettlement::query()->where('driver_id', $driver->id)->exists())->toBeFalse();
});

it('keeps the normal flow for the last week with any vehicle allocation activity', function (): void {
    $driver = createRentalSettlementDriver();

    VehicleAllocation::factory()->create([
        'driver_id' => $driver->id,
        'starts_at' => '2026-11-29 12:00:00',
        'ends_at' => '2026-11-29 18:00:00',
        'status' => 'closed',
    ]);

    $result = app(DriverSettlementCalculator::class)
        ->calculate('2026-11-23', '2026-11-29', $driver->id);
    $settlement = DriverSettlement::query()->where('driver_id', $driver->id)->sole();

    expect($result['created'])->toBe(1)
        ->and($settlement->tips_total)->toBe('2.39')
        ->and($settlement->expenses_total)->toBe('25.00')
        ->and($settlement->amount_payable)->toBe('-22.61')
        ->and(data_get($settlement->rules_snapshot, 'rental_days'))->toBe(1);
});

it('removes an existing settlement on recalculation when the week has no vehicle allocation', function (): void {
    $driver = createRentalSettlementDriver();
    $participation = $driver->participations()->sole();

    $previousSettlement = DriverSettlement::query()->create([
        'driver_id' => $driver->id,
        'period_start' => '2026-11-16',
        'period_end' => '2026-11-22',
        'net_total' => 0,
        'tips_total' => 0,
        'expenses_total' => 0,
        'carry_over_balance' => 0,
        'company_share' => 0,
        'driver_share' => 0,
        'amount_payable' => 3333.27,
        'amount_due' => 3333.27,
        'is_paid' => false,
        'rules_snapshot' => [],
    ]);
    $currentSettlement = DriverSettlement::query()->create([
        'driver_id' => $driver->id,
        'period_start' => '2026-11-23',
        'period_end' => '2026-11-29',
        'net_total' => 2.39,
        'tips_total' => 2.39,
        'expenses_total' => 25,
        'carry_over_balance' => 3333.27,
        'company_share' => 0,
        'driver_share' => 0,
        'amount_payable' => -22.61,
        'amount_due' => 3310.66,
        'is_paid' => false,
        'rules_snapshot' => [],
    ]);
    DriverBalance::query()->create([
        'driver_id' => $driver->id,
        'driver_participation_id' => $participation->id,
        'current_balance' => 3310.66,
        'last_settlement_id' => $currentSettlement->id,
        'is_settled' => false,
    ]);

    $result = app(DriverSettlementsReport::class)->recalculateSettlement($currentSettlement);
    $balance = DriverBalance::query()->where('driver_id', $driver->id)->sole();

    expect($result)->toBe([
        'deleted' => 1,
        'created' => 0,
        'skipped' => 1,
        'missing_profiles' => 0,
    ])
        ->and(DriverSettlement::query()->whereKey($currentSettlement->id)->exists())->toBeFalse()
        ->and(DriverSettlement::query()->whereKey($previousSettlement->id)->exists())->toBeTrue()
        ->and($balance->current_balance)->toBe('3333.27')
        ->and($balance->last_settlement_id)->toBe($previousSettlement->id)
        ->and(PlatformDriverBalance::query()->where('driver_id', $driver->id)->count())->toBe(1)
        ->and(DriverAdjustment::query()->where('driver_id', $driver->id)->count())->toBe(1);
});
