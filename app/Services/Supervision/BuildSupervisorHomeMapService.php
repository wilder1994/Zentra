<?php

declare(strict_types=1);

namespace App\Services\Supervision;

use App\Models\SupervisorPost;
use App\Models\SupervisorShift;
use App\Models\User;
use App\Services\Company\BuildPostComplianceService;
use App\Services\Company\ManageSupervisorShiftService;
use App\Support\Geo\PlaceLabel;
use App\Support\Supervision\SupervisionOperationalDay;
use App\Support\Supervision\SupervisorClientScope;

/** Mapa de inicio del supervisor: instalaciones de sus zonas con el avance de revistas del día. */
final class BuildSupervisorHomeMapService
{
    public const PENDING = 'pending';

    public const PARTIAL = 'partial';

    public const DONE = 'done';

    public function __construct(
        private readonly ManageSupervisorShiftService $shifts,
        private readonly SupervisorClientScope $scope,
        private readonly BuildPostComplianceService $compliance,
    ) {}

    /** @return array<string, mixed> */
    public function execute(User $supervisor): array
    {
        $shift = $this->shifts->currentFor($supervisor);
        $date = SupervisionOperationalDay::dateFor();
        [$start, $end] = SupervisionOperationalDay::window($date);
        $tz = (string) config('app.timezone');

        $payload = [
            'shift_id' => $shift?->id,
            'zone' => null,
            'scoped' => false,
            'window_label' => $start->timezone($tz)->format('d/m H:i').' – '.$end->timezone($tz)->format('d/m H:i'),
            'posts' => 0,
            'done' => 0,
            'installations' => [],
            'missing_location' => 0,
            'last_location' => null,
            'google_maps' => [
                'api_key' => (string) config('google-maps.api_key', ''),
                'center' => config('google-maps.default_center'),
                'zoom' => (int) config('google-maps.default_zoom', 12),
            ],
        ];

        if ($shift === null) {
            return $payload;
        }

        $shift->loadMissing(['zone:id,name', 'latestLocation']);
        $visible = $this->scope->visibleClientIds($shift);
        $allowed = $visible === null ? null : array_flip(array_map('intval', $visible));

        $sites = [];
        foreach ($this->compliance->day((int) $shift->security_company_id, $date) as $row) {
            if (! $row['expected']) {
                continue;
            }
            /** @var SupervisorPost $post */
            $post = $row['post'];
            $installation = $post->installation;
            $client = $post->client;
            if ($installation === null || $client === null) {
                continue;
            }
            if ($allowed !== null && ! isset($allowed[(int) $client->id])) {
                continue;
            }

            $id = (int) $installation->id;
            if (! isset($sites[$id])) {
                $place = $installation->latitude !== null && $installation->longitude !== null ? $installation : $client;
                $located = $place->latitude !== null && $place->longitude !== null;
                $sites[$id] = [
                    'id' => $id,
                    'name' => (string) $installation->name,
                    'client' => (string) $client->name,
                    'client_id' => (int) $client->id,
                    'address' => PlaceLabel::of($installation),
                    'lat' => $located ? (float) $place->latitude : null,
                    'lng' => $located ? (float) $place->longitude : null,
                    'posts' => 0,
                    'done' => 0,
                    'reviews' => 0,
                    'pending' => [],
                ];
            }

            $sites[$id]['posts']++;
            $sites[$id]['reviews'] += (int) $row['reviews'];
            if ($row['done']) {
                $sites[$id]['done']++;

                continue;
            }
            $label = (string) $post->name;
            if ($row['target'] > 1) {
                $label .= ' ('.$row['reviews'].'/'.$row['target'].')';
            }
            $sites[$id]['pending'][] = $label;
        }

        foreach ($sites as $site) {
            $payload['posts'] += $site['posts'];
            $payload['done'] += $site['done'];
            if ($site['lat'] === null || $site['lng'] === null) {
                $payload['missing_location']++;

                continue;
            }
            $site['status'] = $this->status($site['posts'], $site['done'], $site['reviews']);
            unset($site['reviews']);
            $payload['installations'][] = $site;
        }

        $payload['zone'] = $shift->zone?->name;
        $payload['scoped'] = $visible !== null;
        $payload['last_location'] = $this->lastLocation($shift);

        return $payload;
    }

    private function status(int $posts, int $done, int $reviews): string
    {
        if ($posts > 0 && $done >= $posts) {
            return self::DONE;
        }

        return $done > 0 || $reviews > 0 ? self::PARTIAL : self::PENDING;
    }

    /** @return array{lat: float, lng: float}|null */
    private function lastLocation(SupervisorShift $shift): ?array
    {
        $last = $shift->latestLocation;
        if ($last?->latitude === null || $last->longitude === null) {
            return null;
        }

        return ['lat' => (float) $last->latitude, 'lng' => (float) $last->longitude];
    }
}
