<?php

namespace App\Http\Controllers;

use App\Models\Tenant;
use App\Models\TenantCalendarHoliday;
use App\Models\TenantScheduleSetting;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class TenantCalendarHolidayController extends Controller
{
    public function show(Request $request): JsonResponse
    {
        $tenant = $this->tenant($request);
        $setting = TenantScheduleSetting::query()->find($tenant->id);

        return response()->json([
            'holiday_mode' => $setting?->holiday_mode ?? 'block',
            'holidays' => TenantCalendarHoliday::query()->where('tenant_id', $tenant->id)
                ->orderBy('date')->get(['date', 'name', 'behavior'])
                ->map(fn (TenantCalendarHoliday $holiday) => [
                    'date' => $holiday->date->toDateString(),
                    'name' => $holiday->name,
                    'behavior' => $holiday->behavior,
                ]),
        ]);
    }

    public function update(Request $request): JsonResponse
    {
        $tenant = $this->tenant($request);
        $data = $request->validate([
            'holiday_mode' => ['required', 'in:block,confirm'],
            'holidays' => ['present', 'array', 'max:500'],
            'holidays.*.date' => ['required', 'date_format:Y-m-d'],
            'holidays.*.name' => ['required', 'string', 'max:120'],
            'holidays.*.behavior' => ['required', 'in:block,allow,confirm'],
        ]);
        $dates = array_column($data['holidays'], 'date');
        if (count($dates) !== count(array_unique($dates))) {
            return response()->json(['message' => 'Cada data pode aparecer apenas uma vez no calendário.'], 422);
        }

        DB::connection('tenant_registry')->transaction(function () use ($tenant, $data): void {
            TenantScheduleSetting::query()->updateOrCreate(
                ['tenant_id' => $tenant->id],
                ['holiday_mode' => $data['holiday_mode']],
            );
            TenantCalendarHoliday::query()->where('tenant_id', $tenant->id)->delete();
            foreach ($data['holidays'] as $holiday) {
                TenantCalendarHoliday::query()->create(['tenant_id' => $tenant->id, ...$holiday]);
            }
        });

        return $this->show($request);
    }

    private function tenant(Request $request): Tenant
    {
        $tenant = $request->attributes->get('tenant');
        abort_unless($tenant instanceof Tenant, 404);

        return $tenant;
    }
}
