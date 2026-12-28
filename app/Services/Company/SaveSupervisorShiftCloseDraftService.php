<?php

declare(strict_types=1);

namespace App\Services\Company;

use App\Models\SupervisorShift;
use App\Models\SupervisorShiftCloseDraft;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

final class SaveSupervisorShiftCloseDraftService
{
    public function __construct(
        private readonly ManageSupervisorShiftService $shifts,
    ) {}

    /**
     * @param  array{km_end?: int|null, odometer_photo?: UploadedFile|null, selfie_photo?: UploadedFile|null}  $data
     */
    public function execute(User $user, array $data): SupervisorShiftCloseDraft
    {
        $shift = $this->shifts->currentFor($user);
        if ($shift === null) {
            throw ValidationException::withMessages([
                'shift' => 'No hay turno abierto.',
            ]);
        }

        $draft = SupervisorShiftCloseDraft::query()->firstOrNew([
            'supervisor_shift_id' => $shift->id,
        ]);
        $draft->user_id = $user->id;

        if (array_key_exists('km_end', $data) && $data['km_end'] !== null) {
            $draft->km_end = (int) $data['km_end'];
        }

        $dir = 'supervision/'.$shift->security_company_id.'/'.$shift->id;
        if (($data['odometer_photo'] ?? null) instanceof UploadedFile) {
            $draft->odometer_path = $data['odometer_photo']->storeAs($dir, 'close-draft-odometer.jpg', 'local');
        }
        if (($data['selfie_photo'] ?? null) instanceof UploadedFile) {
            $draft->selfie_path = $data['selfie_photo']->storeAs($dir, 'close-draft-selfie.jpg', 'local');
        }

        $draft->save();

        return $draft->fresh();
    }

    public function forget(SupervisorShift $shift): void
    {
        $draft = SupervisorShiftCloseDraft::query()
            ->where('supervisor_shift_id', $shift->id)
            ->first();
        if ($draft === null) {
            return;
        }

        foreach ([$draft->odometer_path, $draft->selfie_path] as $path) {
            if (is_string($path) && $path !== '') {
                Storage::disk('local')->delete($path);
            }
        }

        $draft->delete();
    }

    /** @return array{km_end: int|null, has_odometer: bool, has_selfie: bool}|null */
    public function payload(?SupervisorShift $shift): ?array
    {
        if ($shift === null) {
            return null;
        }

        $draft = SupervisorShiftCloseDraft::query()
            ->where('supervisor_shift_id', $shift->id)
            ->where('user_id', $shift->user_id)
            ->first();
        if ($draft === null) {
            return null;
        }

        return [
            'km_end' => $draft->km_end,
            'has_odometer' => is_string($draft->odometer_path) && $draft->odometer_path !== '',
            'has_selfie' => is_string($draft->selfie_path) && $draft->selfie_path !== '',
        ];
    }
}
