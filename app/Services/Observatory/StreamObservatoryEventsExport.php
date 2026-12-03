<?php

declare(strict_types=1);

namespace App\Services\Observatory;

use App\Models\ObservatoryEvent;
use Illuminate\Database\Eloquent\Builder;
use Symfony\Component\HttpFoundation\StreamedResponse;

final class StreamObservatoryEventsExport
{
    public const MAX_ROWS = 2000;

    public function __construct(private readonly PresentObservatoryApiService $present) {}

    /**
     * @param  Builder<ObservatoryEvent>  $query
     */
    public function json(Builder $query): StreamedResponse
    {
        $total = (clone $query)->toBase()->getCountForPagination();
        $rows = $query->limit(self::MAX_ROWS)->with(['installation', 'client', 'assignedTo'])->get();

        return response()->stream(function () use ($rows, $total): void {
            echo '{"data":[';
            $first = true;
            foreach ($rows as $event) {
                if (! $event instanceof ObservatoryEvent) {
                    continue;
                }
                if (! $first) {
                    echo ',';
                }
                $first = false;
                echo json_encode($this->present->event($event), JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
            }
            echo '],"meta":'.json_encode([
                'total' => $total,
                'limit' => self::MAX_ROWS,
                'truncated' => $total > self::MAX_ROWS,
            ], JSON_THROW_ON_ERROR).'}';
        }, 200, [
            'Content-Type' => 'application/json; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="observatorio-eventos.json"',
            'X-Export-Limit' => (string) self::MAX_ROWS,
            'X-Export-Truncated' => $total > self::MAX_ROWS ? '1' : '0',
        ]);
    }

    /**
     * @param  Builder<ObservatoryEvent>  $query
     */
    public function csv(Builder $query): StreamedResponse
    {
        $total = (clone $query)->toBase()->getCountForPagination();
        $rows = $query->limit(self::MAX_ROWS)->with(['installation', 'client', 'assignedTo'])->get();

        return response()->stream(function () use ($rows): void {
            $out = fopen('php://output', 'w');
            if ($out === false) {
                return;
            }
            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, [
                'folio',
                'status',
                'status_label',
                'title',
                'opened_at',
                'closed_at',
                'installation_id',
                'installation',
                'dane_code',
                'client_id',
                'client',
                'reports_count',
                'assigned_to_user_id',
                'assigned_to',
            ]);
            foreach ($rows as $event) {
                if (! $event instanceof ObservatoryEvent) {
                    continue;
                }
                $row = $this->present->event($event);
                fputcsv($out, [
                    (string) $row['folio'],
                    (string) ($row['status'] ?? ''),
                    (string) $row['status_label'],
                    (string) $row['title'],
                    (string) ($row['opened_at'] ?? ''),
                    (string) ($row['closed_at'] ?? ''),
                    (string) ($row['installation']['id'] ?? ''),
                    (string) ($row['installation']['name'] ?? ''),
                    (string) ($row['installation']['dane_code'] ?? ''),
                    (string) ($row['client']['id'] ?? ''),
                    (string) ($row['client']['name'] ?? ''),
                    (string) $row['reports_count'],
                    (string) ($row['assigned_to']['id'] ?? ''),
                    (string) ($row['assigned_to']['name'] ?? ''),
                ]);
            }
            fclose($out);
        }, 200, [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="observatorio-eventos.csv"',
            'X-Export-Limit' => (string) self::MAX_ROWS,
            'X-Export-Truncated' => $total > self::MAX_ROWS ? '1' : '0',
        ]);
    }
}
