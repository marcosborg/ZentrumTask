<?php

namespace App\Services;

use App\Models\Driver;
use App\Models\DriverParticipation;
use App\Models\PlatformDriverBalance;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class WeeklyPlatformCompensationService
{
    /**
     * @var array<string, array{
     *     correction_key: string,
     *     period_start: string,
     *     period_end: string,
     *     targets: array<int, array{name: string, platform: string, amount: string}>
     * }>
     */
    private const PERIODS = [
        '2026-11-30|2026-12-06' => [
            'correction_key' => 'settlement_compensation_2026_11_30_2026_12_06',
            'period_start' => '2026-11-30',
            'period_end' => '2026-12-06',
            'targets' => [
                35 => [
                    'name' => 'Armindo Correia Pinto',
                    'platform' => 'uber',
                    'amount' => '100.00',
                ],
                48 => [
                    'name' => 'Pedro Miguel Guerra Pinto',
                    'platform' => 'bolt',
                    'amount' => '75.00',
                ],
                50 => [
                    'name' => 'Maximino Martins Pinto',
                    'platform' => 'uber',
                    'amount' => '100.00',
                ],
            ],
        ],
        '2026-12-07|2026-12-13' => [
            'correction_key' => 'settlement_compensation_2026_12_07_2026_12_13',
            'period_start' => '2026-12-07',
            'period_end' => '2026-12-13',
            'targets' => [
                35 => [
                    'name' => 'Armindo Correia Pinto',
                    'platform' => 'uber',
                    'amount' => '100.00',
                ],
                50 => [
                    'name' => 'Maximino Martins Pinto',
                    'platform' => 'uber',
                    'amount' => '100.00',
                ],
            ],
        ],
    ];

    public function apply(
        Driver $driver,
        DriverParticipation $participation,
        Carbon $periodStart,
        Carbon $periodEnd,
    ): void {
        $period = $this->periodConfiguration($periodStart, $periodEnd);

        if ($period === null) {
            return;
        }

        $target = $period['targets'][$driver->id] ?? null;

        if ($target === null) {
            return;
        }

        if (DB::connection()->transactionLevel() === 0) {
            throw new RuntimeException('A compensação semanal exige uma transação ativa.');
        }

        if ($driver->name !== $target['name'] || (int) $participation->driver_id !== (int) $driver->id) {
            throw new RuntimeException('A identidade da compensação semanal não corresponde ao motorista esperado.');
        }

        $balances = PlatformDriverBalance::query()
            ->forOperation(\App\Enums\TvdeOperation::Rental)
            ->where('driver_id', $driver->id)
            ->where('driver_participation_id', $participation->id)
            ->where('platform', $target['platform'])
            ->whereDate('period_start', $period['period_start'])
            ->whereDate('period_end', $period['period_end'])
            ->lockForUpdate()
            ->get();

        if ($balances->count() !== 1) {
            throw new RuntimeException("A compensação semanal de {$driver->name} exige uma única linha {$target['platform']} de {$period['period_start']} a {$period['period_end']}.");
        }

        $balance = $balances->sole();
        $rawRow = is_array($balance->raw_row) ? $balance->raw_row : [];
        $existingCorrection = data_get($rawRow, 'settlement_corrections.'.$period['correction_key']);

        if (is_array($existingCorrection)) {
            $this->validateExistingCorrection(
                $balance,
                $existingCorrection,
                $period['correction_key'],
                $target['amount'],
            );

            return;
        }

        if (! array_key_exists('net_source_value', $rawRow) || blank($balance->source_file)) {
            throw new RuntimeException("A linha {$target['platform']} de {$driver->name} não preserva a proveniência necessária.");
        }

        $originalNetAmount = $this->decimal($balance->net_amount);
        $correctedNetAmount = $this->decimal((float) $originalNetAmount + (float) $target['amount']);

        data_set($rawRow, 'settlement_corrections.'.$period['correction_key'], [
            'correction_key' => $period['correction_key'],
            'original_net_amount' => $originalNetAmount,
            'corrected_net_amount' => $correctedNetAmount,
            'difference' => $target['amount'],
            'reason' => 'Compensação pontual de custo incluído nos ajustes do settlement',
            'applied_at' => now()->toISOString(),
        ]);

        $balance->forceFill([
            'net_amount' => $correctedNetAmount,
            'raw_row' => $rawRow,
        ])->save();
    }

    /**
     * @return array{
     *     correction_key: string,
     *     period_start: string,
     *     period_end: string,
     *     targets: array<int, array{name: string, platform: string, amount: string}>
     * }|null
     */
    private function periodConfiguration(Carbon $periodStart, Carbon $periodEnd): ?array
    {
        return self::PERIODS[$periodStart->toDateString().'|'.$periodEnd->toDateString()] ?? null;
    }

    /**
     * @param  array<string, mixed>  $correction
     */
    private function validateExistingCorrection(
        PlatformDriverBalance $balance,
        array $correction,
        string $expectedCorrectionKey,
        string $expectedDifference,
    ): void {
        $correctedNetAmount = $this->decimal($correction['corrected_net_amount'] ?? null);

        if (($correction['correction_key'] ?? null) !== $expectedCorrectionKey
            || $this->decimal($correction['difference'] ?? null) !== $expectedDifference
            || $this->decimal($balance->net_amount) !== $correctedNetAmount) {
            throw new RuntimeException('A compensação semanal existente não corresponde ao valor esperado.');
        }
    }

    private function decimal(mixed $value): string
    {
        if (! is_numeric($value)) {
            throw new RuntimeException('A compensação semanal encontrou um montante inválido.');
        }

        return number_format(round((float) $value, 2), 2, '.', '');
    }
}
