<?php

namespace App\Http\Controllers;

use App\Models\Tenant;
use App\Models\TenantBusinessHour;
use App\Models\TenantScheduleSetting;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class TenantBusinessHoursController extends Controller
{
    public function show(Request $request): JsonResponse
    {
        $tenant = $this->tenant($request);
        $setting = TenantScheduleSetting::query()->find($tenant->id);

        return response()->json([
            'restrict_to_business_hours' => $setting?->restrict_to_business_hours ?? false,
            'hours' => TenantBusinessHour::query()->where('tenant_id', $tenant->id)
                ->orderBy('day_of_week')->orderBy('starts_at')->get(['day_of_week', 'starts_at', 'ends_at'])
                ->map(fn (TenantBusinessHour $hour) => [
                    'day_of_week' => $hour->day_of_week,
                    'starts_at' => substr($hour->starts_at, 0, 5),
                    'ends_at' => substr($hour->ends_at, 0, 5),
                ]),
        ]);
    }

    public function update(Request $request): JsonResponse
    {
        $tenant = $this->tenant($request);
        $data = $request->validate([
            'restrict_to_business_hours' => ['required', 'boolean'],
            'hours' => ['present', 'array', 'max:100'],
            'hours.*.day_of_week' => ['required', 'integer', 'between:0,6'],
            'hours.*.starts_at' => ['required', 'date_format:H:i'],
            'hours.*.ends_at' => ['required', 'date_format:H:i'],
        ]);

        foreach ($data['hours'] as $index => $hour) {
            if ($hour['starts_at'] >= $hour['ends_at']) {
                return response()->json(['message' => "O horário final deve ser posterior ao inicial (faixa {$index})."], 422);
            }
        }
        foreach (collect($data['hours'])->groupBy('day_of_week') as $dayHours) {
            $ordered = $dayHours->sortBy('starts_at')->values();
            for ($index = 1; $index < $ordered->count(); $index++) {
                if ($ordered[$index]['starts_at'] < $ordered[$index - 1]['ends_at']) {
                    return response()->json(['message' => 'As faixas do expediente não podem se sobrepor no mesmo dia.'], 422);
                }
            }
        }

        DB::connection('tenant_registry')->transaction(function () use ($tenant, $data): void {
            TenantScheduleSetting::query()->updateOrCreate(
                ['tenant_id' => $tenant->id],
                ['restrict_to_business_hours' => $data['restrict_to_business_hours']],
            );
            TenantBusinessHour::query()->where('tenant_id', $tenant->id)->delete();
            foreach ($data['hours'] as $hour) {
                TenantBusinessHour::query()->create(['tenant_id' => $tenant->id, ...$hour]);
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
