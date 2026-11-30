<?php

namespace App\Services;

use Carbon\Carbon;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;

class SupportResponseMetrics
{
    /**
     * Summarize first official replies for non-deleted requests.
     *
     * The cohort is selected by request creation date. Repeated and rejected
     * response attempts count once, using the first response actually sent to
     * the citizen (`forwarded_at`).
     *
     * @return array{responded_requests:int, average_minutes:?int}
     */
    public static function firstResponseSummary(
        ?int $agencyId = null,
        ?CarbonInterface $start = null,
        ?CarbonInterface $end = null
    ): array {
        $firstResponses = DB::table('support_request_responses')
            ->whereNotNull('forwarded_at')
            ->select('support_request_id')
            ->selectRaw('MIN(forwarded_at) AS first_response_at')
            ->groupBy('support_request_id');

        $requests = DB::table('support_requests as requests')
            ->joinSub($firstResponses, 'first_responses', function ($join) {
                $join->on('first_responses.support_request_id', '=', 'requests.id');
            })
            ->whereNull('requests.deleted_at')
            ->whereNotNull('requests.created_at');

        if ($agencyId !== null) {
            $requests->where('requests.agency_id', $agencyId);
        }

        if ($start !== null) {
            $requests->where('requests.created_at', '>=', $start);
        }

        if ($end !== null) {
            $requests->where('requests.created_at', '<=', $end);
        }

        $respondedRequests = (clone $requests)->count('requests.id');
        $driver = DB::connection()->getDriverName();

        $expression = match ($driver) {
            'mysql', 'mariadb' => 'AVG(TIMESTAMPDIFF(SECOND, requests.created_at, first_responses.first_response_at) / 60.0)',
            'pgsql' => 'AVG(EXTRACT(EPOCH FROM (first_responses.first_response_at - requests.created_at)) / 60.0)',
            'sqlite' => 'AVG((julianday(first_responses.first_response_at) - julianday(requests.created_at)) * 1440.0)',
            default => null,
        };

        if ($expression !== null) {
            $average = (clone $requests)->selectRaw($expression . ' AS average_minutes')->value('average_minutes');
            $averageMinutes = $average === null ? null : (int) round((float) $average);
        } else {
            $rows = (clone $requests)->get([
                'requests.created_at',
                'first_responses.first_response_at',
            ]);

            $averageMinutes = $rows->isEmpty()
                ? null
                : (int) round($rows->avg(fn ($row) => Carbon::parse($row->created_at)
                    ->diffInMinutes(Carbon::parse($row->first_response_at))));
        }

        return [
            'responded_requests' => $respondedRequests,
            'average_minutes' => $averageMinutes,
        ];
    }

    public static function formatMinutes(?int $minutes): ?string
    {
        if ($minutes === null) {
            return null;
        }

        if ($minutes < 60) {
            return $minutes . ' min';
        }

        $hours = intdiv($minutes, 60);
        $remainingMinutes = $minutes % 60;

        if ($hours >= 24) {
            $days = intdiv($hours, 24);
            $remainingHours = $hours % 24;

            return $remainingHours === 0
                ? $days . ' d'
                : $days . ' d ' . $remainingHours . ' hr';
        }

        return $remainingMinutes === 0
            ? $hours . ' hr'
            : $hours . ' hr ' . $remainingMinutes . ' min';
    }
}
