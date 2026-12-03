<?php

declare(strict_types=1);

namespace App\Services\Observatory;

use App\Enums\ObservatoryEventStatus;
use App\Models\ObservatoryEvent;
use App\Models\ObservatoryEventStatusLog;
use App\Models\User;
use App\Services\Ops\NotifyOpsSurface;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class UpdateObservatoryEventStatusService
{
    public function execute(
        ObservatoryEvent $event,
        ObservatoryEventStatus $status,
        User $actor,
        string $note,
    ): ObservatoryEvent {
        return $this->apply($event, $status, $actor, $note, false, null);
    }

    public function apply(
        ObservatoryEvent $event,
        ?ObservatoryEventStatus $status,
        User $actor,
        string $note,
        bool $changeAssignee,
        ?int $assigneeId,
    ): ObservatoryEvent {
        $current = $event->status instanceof ObservatoryEventStatus
            ? $event->status
            : ObservatoryEventStatus::tryFrom((string) $event->status);

        if ($current === null) {
            throw ValidationException::withMessages([
                'status' => 'El evento no tiene un estado válido.',
            ]);
        }

        $note = trim($note);
        if (mb_strlen($note) < 10) {
            throw ValidationException::withMessages([
                'note' => 'La observación es obligatoria (mínimo 10 caracteres).',
                'nota' => 'La observación es obligatoria (mínimo 10 caracteres).',
            ]);
        }

        $target = $status ?? $current;
        $statusChanges = $target !== $current;

        if ($current === ObservatoryEventStatus::Cerrado && ($statusChanges || ! $changeAssignee)) {
            throw ValidationException::withMessages([
                'status' => 'El evento ya está cerrado.',
            ]);
        }

        if (! $statusChanges && ! $changeAssignee) {
            if ($current !== ObservatoryEventStatus::EnAtencion) {
                throw ValidationException::withMessages([
                    'status' => 'Solo se puede agregar una observación con el folio en atención.',
                ]);
            }

            return $this->writeLog($event, $current, $target, $actor, $note);
        }

        if ($statusChanges && ! $current->canTransitionTo($target)) {
            throw ValidationException::withMessages([
                'status' => 'Ese cambio de estado no está permitido.',
            ]);
        }

        return DB::transaction(function () use ($event, $current, $target, $statusChanges, $actor, $note, $changeAssignee, $assigneeId): ObservatoryEvent {
            if ($statusChanges) {
                $event->status = $target;
                if ($target === ObservatoryEventStatus::Cerrado) {
                    $event->closed_at = now();
                    $event->closed_by_user_id = $actor->id;
                }
            }

            if ($changeAssignee) {
                $event->assigned_to_user_id = $assigneeId;
            }

            $event->save();

            return $this->writeLog($event, $current, $target, $actor, $note);
        });
    }

    private function writeLog(
        ObservatoryEvent $event,
        ObservatoryEventStatus $from,
        ObservatoryEventStatus $to,
        User $actor,
        string $note,
    ): ObservatoryEvent {
        ObservatoryEventStatusLog::query()->create([
            'event_id' => $event->id,
            'from_status' => $from,
            'to_status' => $to,
            'user_id' => $actor->id,
            'note' => $note,
            'created_at' => now(),
        ]);

        $fresh = $event->refresh();
        $summary = $from === $to
            ? 'Agregó una nota al folio '.$fresh->folio()
            : ($to === ObservatoryEventStatus::Cerrado
                ? 'Cerró el folio '.$fresh->folio()
                : 'Actualizó el folio '.$fresh->folio());
        app(NotifyOpsSurface::class)->observatory($fresh, $actor, $summary);

        return $fresh;
    }
}
