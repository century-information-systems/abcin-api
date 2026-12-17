<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Enums\Role;
use App\Http\Controllers\Controller;
use App\Services\AdminChartService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** The re-sliceable breakdown behind the Super Admin dashboard chart. */
class AdminChartController extends Controller
{
    public function __construct(private readonly AdminChartService $charts) {}

    /** GET admin/dashboard/chart?metric=players&group_by=state */
    public function __invoke(Request $request): JsonResponse
    {
        abort_unless($request->user()->hasRole(Role::SuperAdmin->value), 403);

        $groupings = AdminChartService::groupings();

        $data = $request->validate([
            'metric' => ['required', Rule::in(['clubs', 'players'])],
            // Validated against the allow-list rather than passed through:
            // the value reaches selectRaw() as a column name.
            'group_by' => ['required', Rule::in(array_keys($groupings))],
            'limit' => ['nullable', 'integer', 'min:3', 'max:50'],
        ]);

        $groupBy = $data['group_by'];

        if (! in_array($data['metric'], $groupings[$groupBy]['metrics'], true)) {
            return $this->error("{$groupings[$groupBy]['label']} is not something ".$data['metric'].' can be grouped by.', 422);
        }

        return $this->ok($this->charts->distribution(
            $data['metric'],
            $groupBy,
            // A fixed-length axis (zone, gender, month) is never truncated.
            in_array($groupBy, ['state', 'club'], true) ? (int) ($data['limit'] ?? 12) : null,
        ));
    }

    /** GET admin/dashboard/chart-options — what the picker can offer. */
    public function options(Request $request): JsonResponse
    {
        abort_unless($request->user()->hasRole(Role::SuperAdmin->value), 403);

        return $this->ok([
            'metrics' => [
                ['value' => 'players', 'label' => 'Players'],
                ['value' => 'clubs', 'label' => 'Clubs'],
            ],
            'groupings' => collect(AdminChartService::groupings())
                ->map(fn (array $grouping, string $value) => [
                    'value' => $value,
                    'label' => $grouping['label'],
                    'metrics' => $grouping['metrics'],
                ])
                ->values()
                ->all(),
        ]);
    }
}
