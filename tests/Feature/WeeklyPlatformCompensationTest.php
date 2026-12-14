<?php

use App\Enums\VatRefundMode;
use App\Enums\VehicleRentType;
use App\Filament\Pages\DriverSettlementsReport;
use App\Models\Driver;
use App\Models\DriverAdjustment;
use App\Models\DriverBillingProfile;
use App\Models\DriverSettlement;
use App\Models\PlatformDriverBalance;
use App\Models\VehicleAllocation;
use App\Services\DriverSettlementCalculator;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

/**
 * @return array{driver: Driver, balance: PlatformDriverBalance}
 */
function createWeeklyCompensationTarget(
    int $driverId,
    string $name,
    string $platform,
    float $netAmount,
    float $tipsAmount,
    float $adjustmentAmount,
    string $periodStart = '2026-11-30',
    string $periodEnd = '2026-12-06',
): array {
    $driver = Driver::factory()->create([
        'id' => $driverId,
        'name' => $name,
    ]);
    $participation = $driver->participations()->sole();
    $participation->update(['starts_at' => '2026-01-01']);

    DriverBillingProfile::factory()->create([
        'driver_id' => $driver->id,
        'driver_participation_id' => $participation->id,
        'operation' => 'rental',
        'active' => true,
        'valid_from' => '2026-01-01',
        'valid_to' => null,
        'percent_company' => 0,
        'percent_driver' => 100,
        'vat_percent' => 0,
        'vat_refund_mode' => VatRefundMode::None,
        'vehicle_rent_type' => VehicleRentType::None,
        'vehicle_rent_value' => null,
    ]);

    VehicleAllocation::factory()->create([
        'driver_id' => $driver->id,
        'driver_participation_id' => $participation->id,
        'starts_at' => $periodStart.' 00:00:00',
        'ends_at' => null,
        'status' => 'active',
    ]);

    $balance = PlatformDriverBalance::query()->create([
        'driver_id' => $driver->id,
        'driver_participation_id' => $participation->id,
        'operation' => 'rental',
        'platform' => $platform,
        'driver_code' => $platform.'-'.$driver->id,
        'period_start' => $periodStart,
        'period_end' => $periodEnd,
        'net_amount' => $netAmount,
        'tips_amount' => $tipsAmount,
        'source_file' => $platform.'.csv',
        'raw_row' => [
            'net_source_value' => number_format($netAmount, 2, '.', ''),
            'tips_source_value' => number_format($tipsAmount, 2, '.', ''),
        ],
        'imported_at' => now(),
    ]);

    DriverAdjustment::query()->create([
        'driver_id' => $driver->id,
        'driver_participation_id' => $participation->id,
        'operation' => 'rental',
        'starts_at' => $periodStart,
        'recurrence_weeks' => 1,
        'category' => 'acerto',
        'description' => 'Custo a compensar',
        'amount' => $adjustmentAmount,
        'external_ref' => 'weekly-compensation-'.$driver->id,
        'source_file' => 'manual',
        'raw_row' => ['origin' => 'existing-adjustment'],
        'imported_at' => now(),
    ]);

    return compact('driver', 'balance');
}

it('applies each platform compensation once when creating the target week', function (): void {
    $targets = [
        createWeeklyCompensationTarget(35, 'Armindo Correia Pinto', 'uber', 500, 10, 100),
        createWeeklyCompensationTarget(48, 'Pedro Miguel Guerra Pinto', 'bolt', 600, 5, 75),
        createWeeklyCompensationTarget(50, 'Maximino Martins Pinto', 'uber', 700, 15, 100),
    ];

    $result = app(DriverSettlementCalculator::class)->calculate('2026-11-30', '2026-12-06');

    expect($result)->toBe([
        'created' => 3,
        'skipped' => 0,
        'missing_profiles' => 0,
    ]);

    foreach ($targets as $index => $target) {
        $difference = [100.00, 75.00, 100.00][$index];
        $originalNet = [500.00, 600.00, 700.00][$index];
        $tips = [10.00, 5.00, 15.00][$index];
        $balance = $target['balance']->fresh();
        $settlement = DriverSettlement::query()->where('driver_id', $target['driver']->id)->sole();
        $correction = data_get($balance->raw_row, 'settlement_corrections.settlement_compensation_2026_11_30_2026_12_06');

        expect((float) $balance->net_amount)->toBe($originalNet + $difference)
            ->and((float) $balance->tips_amount)->toBe($tips)
            ->and(data_get($balance->raw_row, 'net_source_value'))->toBe(number_format($originalNet, 2, '.', ''))
            ->and($correction['original_net_amount'])->toBe(number_format($originalNet, 2, '.', ''))
            ->and($correction['difference'])->toBe(number_format($difference, 2, '.', ''))
            ->and((float) $settlement->net_total)->toBe($originalNet + $difference)
            ->and((float) $settlement->tips_total)->toBe($tips)
            ->and((float) $settlement->expenses_total)->toBe($difference)
            ->and((float) $settlement->amount_payable)->toBe($originalNet)
            ->and(DriverAdjustment::query()->where('driver_id', $target['driver']->id)->sole()->raw_row)
            ->toBe(['origin' => 'existing-adjustment']);
    }
});

it('keeps the persisted correction stable across two driver-specific regenerations', function (): void {
    ['driver' => $driver, 'balance' => $balance] = createWeeklyCompensationTarget(
        50,
        'Maximino Martins Pinto',
        'uber',
        700,
        15,
        100,
    );

    app(DriverSettlementCalculator::class)->calculate('2026-11-30', '2026-12-06', $driver->id);

    for ($iteration = 0; $iteration < 2; $iteration++) {
        $settlement = DriverSettlement::query()->where('driver_id', $driver->id)->sole();
        $result = app(DriverSettlementsReport::class)->recalculateSettlement($settlement);

        expect($result['created'])->toBe(1)
            ->and($balance->fresh()->net_amount)->toBe('800.00')
            ->and(DriverSettlement::query()->where('driver_id', $driver->id)->sole()->net_total)->toBe('800.00');
    }

    $corrections = data_get($balance->fresh()->raw_row, 'settlement_corrections');

    expect($corrections)->toHaveCount(1)
        ->and(data_get($corrections, 'settlement_compensation_2026_11_30_2026_12_06.difference'))->toBe('100.00');
});

it('applies the second week only to Armindo and Maximino', function (): void {
    $armindo = createWeeklyCompensationTarget(
        35,
        'Armindo Correia Pinto',
        'uber',
        500,
        10,
        100,
        '2026-12-07',
        '2026-12-13',
    );
    $pedro = createWeeklyCompensationTarget(
        48,
        'Pedro Miguel Guerra Pinto',
        'bolt',
        600,
        5,
        75,
        '2026-12-07',
        '2026-12-13',
    );
    $maximino = createWeeklyCompensationTarget(
        50,
        'Maximino Martins Pinto',
        'uber',
        700,
        15,
        100,
        '2026-12-07',
        '2026-12-13',
    );

    $result = app(DriverSettlementCalculator::class)->calculate('2026-12-07', '2026-12-13');

    expect($result)->toBe([
        'created' => 3,
        'skipped' => 0,
        'missing_profiles' => 0,
    ])->and($armindo['balance']->fresh()->net_amount)->toBe('600.00')
        ->and($maximino['balance']->fresh()->net_amount)->toBe('800.00')
        ->and($pedro['balance']->fresh()->net_amount)->toBe('600.00')
        ->and(data_get($armindo['balance']->fresh()->raw_row, 'settlement_corrections.settlement_compensation_2026_12_07_2026_12_13.difference'))->toBe('100.00')
        ->and(data_get($maximino['balance']->fresh()->raw_row, 'settlement_corrections.settlement_compensation_2026_12_07_2026_12_13.difference'))->toBe('100.00')
        ->and(data_get($pedro['balance']->fresh()->raw_row, 'settlement_corrections'))->toBeNull();
});

it('keeps the second week correction stable across two driver-specific regenerations', function (): void {
    ['driver' => $driver, 'balance' => $balance] = createWeeklyCompensationTarget(
        50,
        'Maximino Martins Pinto',
        'uber',
        700,
        15,
        100,
        '2026-12-07',
        '2026-12-13',
    );

    app(DriverSettlementCalculator::class)->calculate('2026-12-07', '2026-12-13', $driver->id);

    for ($iteration = 0; $iteration < 2; $iteration++) {
        $settlement = DriverSettlement::query()->where('driver_id', $driver->id)->sole();
        $result = app(DriverSettlementsReport::class)->recalculateSettlement($settlement);

        expect($result['created'])->toBe(1)
            ->and($balance->fresh()->net_amount)->toBe('800.00')
            ->and(DriverSettlement::query()->where('driver_id', $driver->id)->sole()->net_total)->toBe('800.00');
    }

    $corrections = data_get($balance->fresh()->raw_row, 'settlement_corrections');

    expect($corrections)->toHaveCount(1)
        ->and(data_get($corrections, 'settlement_compensation_2026_12_07_2026_12_13.difference'))->toBe('100.00');
});

it('does not alter another driver or another week', function (): void {
    $otherDriver = createWeeklyCompensationTarget(60, 'Motorista Fora da Regra', 'uber', 450, 8, 25);

    app(DriverSettlementCalculator::class)->calculate('2026-11-30', '2026-12-06', 60);

    expect($otherDriver['balance']->fresh()->net_amount)->toBe('450.00')
        ->and(data_get($otherDriver['balance']->fresh()->raw_row, 'settlement_corrections'))->toBeNull();

    $previousWeek = createWeeklyCompensationTarget(
        50,
        'Maximino Martins Pinto',
        'uber',
        700,
        15,
        100,
        '2026-11-23',
        '2026-11-29',
    );

    app(DriverSettlementCalculator::class)->calculate('2026-11-23', '2026-11-29', 50);

    expect($previousWeek['balance']->fresh()->net_amount)->toBe('700.00')
        ->and(data_get($previousWeek['balance']->fresh()->raw_row, 'settlement_corrections'))->toBeNull();

    $followingWeek = createWeeklyCompensationTarget(
        35,
        'Armindo Correia Pinto',
        'uber',
        700,
        15,
        100,
        '2026-12-14',
        '2026-12-20',
    );

    app(DriverSettlementCalculator::class)->calculate('2026-12-14', '2026-12-20', 35);

    expect($followingWeek['balance']->fresh()->net_amount)->toBe('700.00')
        ->and(data_get($followingWeek['balance']->fresh()->raw_row, 'settlement_corrections'))->toBeNull();
});

it('rolls back all target corrections when one required platform line is missing', function (): void {
    $armindo = createWeeklyCompensationTarget(35, 'Armindo Correia Pinto', 'uber', 500, 10, 100);
    $pedro = createWeeklyCompensationTarget(48, 'Pedro Miguel Guerra Pinto', 'bolt', 600, 5, 75);
    $maximino = createWeeklyCompensationTarget(50, 'Maximino Martins Pinto', 'bolt', 300, 3, 100);

    expect(fn () => app(DriverSettlementCalculator::class)->calculate('2026-11-30', '2026-12-06'))
        ->toThrow(\RuntimeException::class, 'exige uma única linha uber');

    expect($armindo['balance']->fresh()->net_amount)->toBe('500.00')
        ->and($pedro['balance']->fresh()->net_amount)->toBe('600.00')
        ->and($maximino['balance']->fresh()->net_amount)->toBe('300.00')
        ->and(DriverSettlement::query()->count())->toBe(0)
        ->and(data_get($armindo['balance']->fresh()->raw_row, 'settlement_corrections'))->toBeNull()
        ->and(data_get($pedro['balance']->fresh()->raw_row, 'settlement_corrections'))->toBeNull();
});
