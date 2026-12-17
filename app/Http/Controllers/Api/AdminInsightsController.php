<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Enums\Role;
use App\Http\Controllers\Controller;
use App\Services\AdminReportExport;
use App\Services\AdminReportService;
use App\Services\AuditTrail;
use App\Services\PlatformSettings;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\StreamedResponse;

class AdminInsightsController extends Controller
{
    private function authorizeAdmin(Request $request): void
    {
        abort_unless($request->user()->hasRole(Role::SuperAdmin->value), 403);
    }

    public function settings(Request $request, PlatformSettings $settings): JsonResponse
    {
        $this->authorizeAdmin($request);

        return $this->ok($settings->all());
    }

    public function updateSettings(Request $request, PlatformSettings $settings, AuditTrail $audit): JsonResponse
    {
        $this->authorizeAdmin($request);
        $data = $request->validate([
            'settings' => ['required', 'array', 'min:1'],
            'settings.*.key' => ['required', 'string', Rule::in(array_keys(PlatformSettings::DEFINITIONS)), 'distinct'],
            'settings.*.value' => ['required', 'regex:/^\d+$/', 'integer', 'min:0', 'max:100000000000'],
        ]);
        DB::transaction(function () use ($data, $audit, $request, $settings) {
            foreach ($data['settings'] as $item) {
                $old = $settings->amount($item['key']);
                $new = (int) $item['value'];
                if ($old === $new) {
                    continue;
                }
                DB::table('settings')->where('key', $item['key'])->update(['value' => (string) $new, 'updated_at' => now()]);
                $audit->record('settings.updated', 'settings', $item['key'], PlatformSettings::DEFINITIONS[$item['key']]['label'].' updated', ['old_kobo' => $old, 'new_kobo' => $new], $request->user());
            }
        });

        return $this->ok($settings->all());
    }

    public function auditLogs(Request $request): JsonResponse
    {
        $this->authorizeAdmin($request);
        $filters = $request->validate([
            'actor' => ['nullable', 'string', 'max:100'], 'action' => ['nullable', 'string', 'max:100'],
            'from' => ['nullable', 'date_format:Y-m-d'], 'to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:from'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'], 'page' => ['nullable', 'integer', 'min:1'],
        ]);
        $logs = DB::table('audit_logs')
            ->when($filters['actor'] ?? null, fn ($q, $v) => $q->where('actor_name', 'like', '%'.addcslashes($v, '%_').'%'))
            ->when($filters['action'] ?? null, fn ($q, $v) => $q->where('action', $v))
            ->when($filters['from'] ?? null, fn ($q, $v) => $q->where('created_at', '>=', CarbonImmutable::parse($v, 'Africa/Lagos')->startOfDay()->utc()))
            ->when($filters['to'] ?? null, fn ($q, $v) => $q->where('created_at', '<=', CarbonImmutable::parse($v, 'Africa/Lagos')->endOfDay()->utc()))
            ->orderByDesc('created_at')->orderByDesc('id')->paginate($filters['per_page'] ?? 15);
        $logs->getCollection()->transform(function ($row) {
            $row->metadata = json_decode($row->metadata ?? '{}', true);

            return $row;
        });

        return $this->paginated($logs, JsonResource::collection(array_map(fn ($row) => (array) $row, $logs->items())));
    }

    public function reports(Request $request, AdminReportService $reports): JsonResponse
    {
        $this->authorizeAdmin($request);

        return $this->ok($reports->summary($this->reportPeriod($request)));
    }

    public function export(Request $request, string $kind, AdminReportService $reports, AdminReportExport $export): StreamedResponse
    {
        $this->authorizeAdmin($request);
        abort_unless(in_array($kind, AdminReportExport::KINDS, true), 404);

        return $export->download($kind, $this->reportPeriod($request), $reports);
    }

    private function reportPeriod(Request $request): array
    {
        $data = $request->validate([
            'months' => ['sometimes', 'integer', Rule::in([3, 6, 12])],
            'scope' => ['sometimes', Rule::in(['all'])],
            'from' => ['required_with:to', 'date_format:Y-m-d'],
            'to' => ['required_with:from', 'date_format:Y-m-d', 'after_or_equal:from'],
        ]);

        if (isset($data['from']) xor isset($data['to'])) {
            throw ValidationException::withMessages(['from' => 'Select both start and end dates.']);
        }
        if ((int) isset($data['months']) + (int) isset($data['scope']) + (int) isset($data['from']) > 1) {
            throw ValidationException::withMessages(['period' => 'Select only one reporting period.']);
        }

        return $data ?: ['months' => 6];
    }
}
