<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\StatsRequest;
use App\Http\Resources\StatsResource;
use App\Services\ReportStatistics;

class StatsController extends Controller
{
    /**
     * Report statistics.
     *
     * Public. Counts reports created in the period (`from` / `to`, both optional): total, resolved,
     * per category, and the average resolution time in days. Rejected reports are never counted.
     * Results are cached for 10 minutes per period, so new reports may appear with a short delay.
     *
     * @unauthenticated
     */
    public function __invoke(StatsRequest $request, ReportStatistics $statistics): StatsResource
    {
        $from = $request->fromDate();
        $to = $request->toDate();

        return new StatsResource([
            'from' => $from?->toDateString(),
            'to' => $to?->toDateString(),
            ...$statistics->forPeriod($from, $to),
        ]);
    }
}
