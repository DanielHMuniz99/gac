<?php

namespace App\Services;

use App\Models\Appointment;
use App\Models\CareCycle;
use App\Models\Insurance;
use App\Models\Service;
use App\Models\TenantBusinessHour;
use App\Models\TenantCalendarHoliday;
use App\Models\TenantScheduleSetting;
use App\Models\TherapistAvailability;
use App\Models\TherapistAvailabilityBlock;
use App\Models\TherapistAvailabilityOpening;
use App\Models\TherapistInsurance;
use App\Models\TherapistInsuranceAvailability;
use App\Models\TherapistReturnAvailability;
use App\Models\TherapistService;
use App\Models\User;
use Carbon\CarbonImmutable;

class AppointmentAvailabilityService
{
    /** @return array<int, string> */
    public function availableDates(User $therapist, CarbonImmutable $from, CarbonImmutable $to, ?Service $service, ?Insurance $insurance, ?int $tenantId, ?int $patientId = null): array
    {
        $dates = [];
        for ($date = $from; $date->lessThanOrEqualTo($to); $date = $date->addDay()) {
            if ($this->slots($therapist, $date, $service, $insurance, $tenantId, $patientId) !== []) {
                $dates[] = $date->toDateString();
            }
        }
        return $dates;
    }

    /** @return array<int, array{starts_at: string, ends_at: string}> */
    public function slots(User $therapist, CarbonImmutable $date, ?Service $service, ?Insurance $insurance, ?int $tenantId, ?int $patientId = null): array
    {
        return $this->slotsWithOccupiedIntervals($therapist, $date, $service, $insurance, $tenantId, $patientId)['slots'];
    }

    /** @return array{slots: array<int, array{starts_at: string, ends_at: string}>, occupied_intervals: array<int, array{starts_at: string, ends_at: string}>} */
    public function slotsWithOccupiedIntervals(User $therapist, CarbonImmutable $date, ?Service $service, ?Insurance $insurance, ?int $tenantId, ?int $patientId = null): array
    {
        $empty = ['slots' => [], 'occupied_intervals' => []];
        if ($date->startOfDay()->lessThan(CarbonImmutable::today())) return $empty;
        if (($this->calendarHoliday($date, $tenantId)['behavior'] ?? null) === 'block') return $empty;
        $duration = $service?->duration_minutes;
        if (! is_int($duration) || $duration < 1 || $duration > 1440) $duration = 30;
        if ($service && ! TherapistService::where('therapist_id', $therapist->id)->where('service_id', $service->id)->where('is_active', true)->exists()) return $empty;
        $dayOfWeek = $date->dayOfWeek;
        $clinic = [];
        $plannedIntakeEnd = $patientId !== null
            ? CareCycle::where('patient_id', $patientId)->value('planned_intake_ends_at')
            : null;
        $plannedIntakeEnd = $plannedIntakeEnd ? CarbonImmutable::parse($plannedIntakeEnd) : null;

        $weekly = TherapistAvailability::where('therapist_id', $therapist->id)
            ->where('day_of_week', $dayOfWeek)->get(['starts_at', 'ends_at'])
            ->map(fn (TherapistAvailability $range) => [$this->minutes($range->starts_at), $this->minutes($range->ends_at)])->all();

        $setting = $tenantId ? TenantScheduleSetting::query()->find($tenantId) : null;
        $restrictClinic = (bool) ($setting?->restrict_to_business_hours ?? false);
        if ($restrictClinic) {
            $clinic = TenantBusinessHour::query()->where('tenant_id', $tenantId)->where('day_of_week', $dayOfWeek)
                ->get(['starts_at', 'ends_at'])
                ->map(fn (TenantBusinessHour $range) => [$this->minutes($range->starts_at), $this->minutes($range->ends_at)])->all();
            $weekly = $this->intersect($weekly, $clinic);
        }

        $openingRanges = TherapistAvailabilityOpening::where('therapist_id', $therapist->id)
            ->whereDate('starts_on', '<=', $date->toDateString())->whereDate('ends_on', '>=', $date->toDateString())
            ->get(['starts_at', 'ends_at'])
            ->map(fn (TherapistAvailabilityOpening $range) => [$this->minutes($range->starts_at), $this->minutes($range->ends_at)])->all();
        $ranges = [...$weekly, ...$openingRanges];

        $link = null;
        $isReturn = false;
        if ($insurance) {
            $link = TherapistInsurance::where('therapist_id', $therapist->id)->where('insurance_id', $insurance->id)
                ->where('is_active', true)->first();
            if (! $link) return $empty;
            $isReturn = $patientId !== null && $this->isFreeReturn($therapist, $patientId, $insurance, $date, $link);
            if ($isReturn) {
                $returnRanges = TherapistReturnAvailability::where('therapist_insurance_id', $link->id)->where('is_active', true)
                    ->where(function ($query) use ($dayOfWeek, $date): void {
                        $query->where('day_of_week', $dayOfWeek)->orWhereDate('specific_date', $date->toDateString());
                    })->get(['starts_at', 'ends_at'])
                    ->map(fn (TherapistReturnAvailability $range) => [$this->minutes($range->starts_at), $this->minutes($range->ends_at)])->all();
                if ($returnRanges !== []) {
                    $ranges = $this->merge($returnRanges);
                    if ($restrictClinic) $ranges = $this->intersect($ranges, $clinic);
                }
            }
            $hasRules = TherapistInsuranceAvailability::where('therapist_insurance_id', $link->id)->exists();
            if ($hasRules) {
                $insuranceRanges = TherapistInsuranceAvailability::where('therapist_insurance_id', $link->id)
                    ->where('day_of_week', $dayOfWeek)->get(['starts_at', 'ends_at'])
                    ->map(fn (TherapistInsuranceAvailability $range) => [$this->minutes($range->starts_at), $this->minutes($range->ends_at)])->all();
                $ranges = $this->intersect($ranges, $insuranceRanges);
            }
        }

        $blocks = TherapistAvailabilityBlock::where('therapist_id', $therapist->id)
            ->where('starts_at', '<', $date->addDay()->toDateTimeString())
            ->where('ends_at', '>', $date->startOfDay()->toDateTimeString())->get(['starts_at', 'ends_at']);
        foreach ($blocks as $block) {
            $blockStart = CarbonImmutable::parse($block->starts_at);
            $blockEnd = CarbonImmutable::parse($block->ends_at);
            $from = $blockStart->toDateString() === $date->toDateString() ? $blockStart->hour * 60 + $blockStart->minute : 0;
            $to = $blockEnd->toDateString() === $date->toDateString() ? $blockEnd->hour * 60 + $blockEnd->minute : 1440;
            $ranges = $this->subtract($ranges, [$from, $to]);
        }

        $rangesBeforeAppointments = $ranges;
        $occupiedRanges = [];
        $occupied = Appointment::query()->whereIn('status', Appointment::OCCUPYING_STATUSES)
            ->where('starts_at', '<', $date->addDay()->toDateTimeString())
            ->where('ends_at', '>', $date->startOfDay()->toDateTimeString())
            ->where(function ($query) use ($therapist, $patientId): void {
                $query->where('therapist_id', $therapist->id);
                $query->orWhereHas('participants', fn ($participants) => $participants->where('users.id', $therapist->id));
                if ($patientId !== null) $query->orWhere('patient_id', $patientId);
            })->get(['starts_at', 'ends_at']);
        foreach ($occupied as $appointment) {
            $occupiedStart = CarbonImmutable::parse($appointment->starts_at);
            $occupiedEnd = CarbonImmutable::parse($appointment->ends_at);
            $from = $occupiedStart->toDateString() === $date->toDateString() ? $occupiedStart->hour * 60 + $occupiedStart->minute : 0;
            $to = $occupiedEnd->toDateString() === $date->toDateString() ? $occupiedEnd->hour * 60 + $occupiedEnd->minute : 1440;
            $occupiedRanges[] = [$from, $to];
            $ranges = $this->subtract($ranges, [$from, $to]);
        }

        $now = CarbonImmutable::now();
        $minimum = $date->isSameDay($now) ? $now->hour * 60 + $now->minute : 0;
        $slots = [];
        foreach ($ranges as [$start, $end]) {
            for ($minute = $start; $minute + $duration <= $end; $minute += 10) {
                if ($minute < $minimum) continue;
                $candidateStart = $date->startOfDay()->addMinutes($minute);
                if ($plannedIntakeEnd && $candidateStart->lessThanOrEqualTo($plannedIntakeEnd)) continue;
                $slots[] = ['starts_at' => $this->time($minute), 'ends_at' => $this->time($minute + $duration)];
            }
        }

        usort($slots, fn (array $a, array $b) => $a['starts_at'] <=> $b['starts_at']);
        $intervals = $this->merge($this->intersect($rangesBeforeAppointments, $occupiedRanges));
        return [
            'slots' => $slots,
            'occupied_intervals' => array_map(fn (array $range) => ['starts_at' => $this->time($range[0]), 'ends_at' => $this->time($range[1])], $intervals),
        ];
    }

    /** @return array{date: string, name: string, behavior: string}|null */
    public function calendarHoliday(CarbonImmutable $date, ?int $tenantId): ?array
    {
        $dateKey = $date->toDateString();
        $custom = $tenantId ? TenantCalendarHoliday::query()->where('tenant_id', $tenantId)->whereDate('date', $dateKey)->first() : null;
        $name = $custom?->name ?? $this->nationalHolidays((int) $date->format('Y'))[$dateKey] ?? null;
        if (! $name) return null;

        $mode = $custom?->behavior;
        if (! $mode) {
            $setting = $tenantId ? TenantScheduleSetting::query()->find($tenantId) : null;
            $mode = $setting?->holiday_mode ?? 'block';
        }

        return ['date' => $dateKey, 'name' => $name, 'behavior' => $mode];
    }

    public function isFreeReturn(User $therapist, int $patientId, Insurance $insurance, CarbonImmutable $date, ?TherapistInsurance $link = null): bool
    {
        $link ??= TherapistInsurance::where('therapist_id', $therapist->id)->where('insurance_id', $insurance->id)
            ->where('is_active', true)->first();
        if (! $link || ! $link->free_return || ! $link->return_days) return false;

        $previous = Appointment::where('therapist_id', $therapist->id)->where('patient_id', $patientId)
            ->where('insurance_id', $insurance->id)->where('status', '!=', 'cancelled')
            ->where('starts_at', '<', $date->startOfDay()->toDateTimeString())->orderByDesc('starts_at')->first();
        if (! $previous) return false;

        $daysSince = CarbonImmutable::parse($previous->starts_at)->startOfDay()->diffInDays($date->startOfDay());
        return $daysSince >= 1 && $daysSince <= $link->return_days;
    }

    private function intersect(array $left, array $right): array
    {
        $result = [];
        foreach ($left as [$leftStart, $leftEnd]) {
            foreach ($right as [$rightStart, $rightEnd]) {
                $start = max($leftStart, $rightStart);
                $end = min($leftEnd, $rightEnd);
                if ($start < $end) $result[] = [$start, $end];
            }
        }
        return $result;
    }

    private function merge(array $ranges): array
    {
        usort($ranges, fn (array $a, array $b) => $a[0] <=> $b[0]);
        $merged = [];
        foreach ($ranges as [$start, $end]) {
            $last = array_key_last($merged);
            if ($last !== null && $start <= $merged[$last][1]) {
                $merged[$last][1] = max($merged[$last][1], $end);
            } else {
                $merged[] = [$start, $end];
            }
        }
        return $merged;
    }

    private function subtract(array $ranges, array $block): array
    {
        [$blockStart, $blockEnd] = $block;
        $result = [];
        foreach ($ranges as [$start, $end]) {
            if ($blockEnd <= $start || $blockStart >= $end) {
                $result[] = [$start, $end];
                continue;
            }
            if ($blockStart > $start) $result[] = [$start, min($blockStart, $end)];
            if ($blockEnd < $end) $result[] = [max($blockEnd, $start), $end];
        }
        return $result;
    }

    private function minutes(string $time): int
    {
        [$hours, $minutes] = array_map('intval', explode(':', $time));
        return $hours * 60 + $minutes;
    }

    private function time(int $minutes): string
    {
        return sprintf('%02d:%02d', intdiv($minutes, 60), $minutes % 60);
    }

    /** @return array<string, string> */
    private function nationalHolidays(int $year): array
    {
        $a = $year % 19; $b = intdiv($year, 100); $c = $year % 100; $d = intdiv($b, 4); $e = $b % 4;
        $f = intdiv($b + 8, 25); $g = intdiv($b - $f + 1, 3); $h = (19 * $a + $b - $d - $g + 15) % 30;
        $i = intdiv($c, 4); $k = $c % 4; $l = (32 + 2 * $e + 2 * $i - $h - $k) % 7; $m = intdiv($a + 11 * $h + 22 * $l, 451);
        $month = intdiv($h + $l - 7 * $m + 114, 31); $day = (($h + $l - 7 * $m + 114) % 31) + 1;
        $easter = CarbonImmutable::create($year, $month, $day)->startOfDay();
        return [
            "{$year}-01-01" => 'Confraternização Universal',
            "{$year}-04-21" => 'Tiradentes',
            "{$year}-05-01" => 'Dia do Trabalho',
            "{$year}-09-07" => 'Independência do Brasil',
            "{$year}-10-12" => 'Nossa Senhora Aparecida',
            "{$year}-11-02" => 'Finados',
            "{$year}-11-15" => 'Proclamação da República',
            "{$year}-11-20" => 'Consciência Negra',
            "{$year}-12-25" => 'Natal',
            $easter->subDays(48)->toDateString() => 'Carnaval',
            $easter->subDays(2)->toDateString() => 'Paixão de Cristo',
            $easter->addDays(60)->toDateString() => 'Corpus Christi',
        ];
    }
}
