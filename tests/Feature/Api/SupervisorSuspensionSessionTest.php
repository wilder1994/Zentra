<?php

declare(strict_types=1);

namespace Tests\Feature\Api;

use App\Enums\SupervisionPackageSku;
use App\Models\RevokedApiToken;
use App\Models\SupervisorShift;
use App\Models\SupervisorShiftCloseDraft;
use App\Services\Platform\ReactivateCompanyService;
use App\Services\Platform\SuspendCompanyService;
use App\Services\Tenant\AssignCompanySupervisionPackageService;
use App\Support\Company\CompanyServiceAccess;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Tests\TestCase;

final class SupervisorSuspensionSessionTest extends TestCase
{
    use RefreshDatabase;

    public function test_suspended_company_token_returns_typed_error_and_close_draft_survives_relogin(): void
    {
        $this->seedWithPilot();

        $user = $this->companySupervisor();
        app(AssignCompanySupervisionPackageService::class)->execute(
            $user->securityCompany,
            SupervisionPackageSku::fromSize(1),
        );

        $token = $this->loginCompanySupervisor();
        $open = $this->withToken($token)->post('/api/supervision/shifts/open', $this->supervisorShiftOpenPayload());
        $open->assertCreated();
        $shiftId = (int) $open->json('shift.id');

        $this->withToken($token)->post('/api/supervision/shifts/close-draft', [
            'km_end' => 55948,
            'odometer_photo' => UploadedFile::fake()->image('odometer-end.jpg'),
            'selfie_photo' => UploadedFile::fake()->image('selfie-end.jpg'),
        ])->assertOk()
            ->assertJsonPath('close_draft.km_end', 55948)
            ->assertJsonPath('close_draft.has_odometer', true)
            ->assertJsonPath('close_draft.has_selfie', true);

        app(SuspendCompanyService::class)->execute($user->securityCompany->fresh());

        $this->assertDatabaseMissing('personal_access_tokens', [
            'tokenable_id' => $user->id,
            'tokenable_type' => $user->getMorphClass(),
            'is_integration' => false,
        ]);
        $this->assertTrue(
            RevokedApiToken::query()
                ->where('user_id', $user->id)
                ->where('reason', RevokedApiToken::REASON_COMPANY_SUSPENDED)
                ->exists()
        );

        $this->withToken($token)
            ->getJson('/api/supervision/shifts/current')
            ->assertUnauthorized()
            ->assertJsonPath('reason', 'company_suspended')
            ->assertJsonPath('message', CompanyServiceAccess::DENIED)
            ->assertJsonMissing(['message' => 'Unauthenticated.']);

        app(ReactivateCompanyService::class)->execute($user->securityCompany->fresh());

        $this->withToken($token)
            ->post('/api/supervision/shifts/close', $this->supervisorShiftClosePayload(['km_end' => 55948]))
            ->assertUnauthorized()
            ->assertJsonPath('reason', 'company_suspended')
            ->assertJsonPath('message', 'Su empresa fue reactivada. Inicie sesión de nuevo.')
            ->assertJsonMissing(['message' => 'Unauthenticated.']);

        $this->flushHeaders();
        $fresh = $this->loginCompanySupervisor();
        $this->assertNotSame($token, $fresh);

        $current = $this->withToken($fresh)->getJson('/api/supervision/shifts/current');
        $current->assertOk()
            ->assertJsonPath('shift.id', $shiftId)
            ->assertJsonPath('close_draft.km_end', 55948)
            ->assertJsonPath('close_draft.has_odometer', true)
            ->assertJsonPath('close_draft.has_selfie', true);

        $this->withToken($fresh)
            ->get('/api/supervision/shifts/close-draft/odometer')
            ->assertOk();
        $this->withToken($fresh)
            ->get('/api/supervision/shifts/close-draft/selfie')
            ->assertOk();

        $this->withToken($fresh)
            ->post('/api/supervision/shifts/close', $this->supervisorShiftClosePayload(['km_end' => 55948]))
            ->assertOk();

        $this->assertSame('closed', SupervisorShift::query()->findOrFail($shiftId)->status->value);
        $this->assertNull(SupervisorShiftCloseDraft::query()->where('supervisor_shift_id', $shiftId)->first());
    }

    public function test_unknown_token_stays_generic_and_field_app_hides_raw_unauthenticated(): void
    {
        $this->seedWithPilot();

        $this->withToken('1|token-que-no-existe')
            ->getJson('/api/supervision/shifts/current')
            ->assertUnauthorized()
            ->assertJsonMissing(['reason' => 'company_suspended']);

        $app = (string) file_get_contents(base_path('field-app/app.js'));
        $this->assertStringContainsString("reason === 'company_suspended'", $app);
        $this->assertStringContainsString('Su empresa fue reactivada. Inicie sesión de nuevo.', $app);
        $this->assertStringContainsString('La sesión ya no es válida. Vuelva a entrar.', $app);
        $this->assertStringContainsString('await persistPendingWork()', $app);
        $this->assertStringContainsString('async function resumeOpsUi()', $app);
        $this->assertStringContainsString("if (!visible('close-shift') || !kmEnd.value)", $app);
        $this->assertStringContainsString('if (e.status === 401 || e.status === 419) return;', $app);
        $this->assertStringNotContainsString("metaSet?.('shift', null)", $app);
    }
}
