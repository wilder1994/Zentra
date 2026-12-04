<?php

declare(strict_types=1);

namespace App\Services\Observatory;

use App\Models\Installation;
use App\Models\ObservatoryEvent;
use App\Models\ObservatoryEventStatusLog;
use App\Models\ObservatoryReport;
use App\Support\Observatory\RiskMath;

final class PresentObservatoryApiService
{
    /**
     * @return array<string, mixed>
     */
    public function event(ObservatoryEvent $event, bool $withReports = false): array
    {
        $payload = [
            'id' => (int) $event->id,
            'folio' => $event->folio(),
            'status' => $event->status?->value,
            'status_label' => $event->statusLabel(),
            'title' => $event->title,
            'opened_at' => $event->opened_at?->toIso8601String(),
            'closed_at' => $event->closed_at?->toIso8601String(),
            'reports_count' => $event->relationLoaded('reports')
                ? $event->reports->count()
                : (int) ($event->reports_count ?? $event->reports()->count()),
            'contains_minor_media' => $this->containsMinorMedia($event),
            'updated_at' => $event->updated_at?->toIso8601String(),
            'assigned_to' => $event->assignedTo ? [
                'id' => (int) $event->assignedTo->id,
                'name' => $event->assignedTo->name,
            ] : null,
            'installation' => $event->installation ? $this->site($event->installation) : null,
            'client' => $event->client ? [
                'id' => (int) $event->client->id,
                'name' => $event->client->name,
                'slug' => $event->client->slug,
            ] : null,
        ];

        if ($withReports) {
            $event->loadMissing(['reports.reportType', 'statusLogs.user']);
            $payload['reports'] = $event->reports
                ->map(fn (ObservatoryReport $report): array => $this->report($report))
                ->values()
                ->all();
            $payload['status_logs'] = $event->statusLogs
                ->map(fn (ObservatoryEventStatusLog $log): array => [
                    'from_status' => $log->from_status?->value,
                    'to_status' => $log->to_status?->value,
                    'note' => $log->note,
                    'user' => $log->user?->name,
                    'created_at' => $log->created_at?->toIso8601String(),
                ])
                ->values()
                ->all();
        }

        return $payload;
    }

    private function containsMinorMedia(ObservatoryEvent $event): bool
    {
        if (! $event->relationLoaded('reports')) {
            return false;
        }

        return $event->reports->contains(function (ObservatoryReport $report): bool {
            return $report->is_adult === false
                && ($report->photoUrls() !== [] || $report->videoUrl() !== null);
        });
    }

    private function band(ObservatoryReport $report): string
    {
        $companyId = (int) ($report->client?->security_company_id ?? 0);

        return RiskMath::cellBand((int) $report->typeScore());
    }

    public function report(ObservatoryReport $report): array
    {
        $minor = $report->is_adult === false;
        $photos = $report->photoUrls();
        $video = $report->videoUrl();

        return [
            'id' => (int) $report->id,
            'kind' => $report->typeSlug(),
            'kind_label' => $report->kindLabel(),
            'score' => $report->typeScore(),
            'band' => $this->band($report),
            'color' => $report->typeColor(),
            'source' => $report->source?->value,
            'source_label' => $report->sourceLabel(),
            'reporter_role' => $report->reporter_role?->value,
            'reporter_role_label' => $report->roleLabel(),
            'body' => $report->body,
            'is_anonymous' => $report->is_anonymous,
            'is_adult' => $report->is_adult,
            'contains_minor_media' => $minor && ($photos !== [] || $video !== null),
            'reporter_name' => ($report->is_anonymous || $minor) ? null : $report->reporter_name,
            'reporter_phone' => ($report->is_anonymous || $minor) ? null : $report->reporter_phone,
            'photo_url' => $minor ? null : $report->photoUrl(),
            'photo_urls' => $minor ? [] : $photos,
            'video_url' => $minor ? null : $video,
            'latitude' => (! $minor && $report->latitude !== null) ? (float) $report->latitude : null,
            'longitude' => (! $minor && $report->longitude !== null) ? (float) $report->longitude : null,
            'created_at' => $report->created_at?->toIso8601String(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function site(Installation $site): array
    {
        return [
            'id' => (int) $site->id,
            'name' => $site->name,
            'dane_code' => $site->dane_code,
            'city' => $site->city,
            'latitude' => $site->latitude !== null ? (float) $site->latitude : null,
            'longitude' => $site->longitude !== null ? (float) $site->longitude : null,
        ];
    }
}
