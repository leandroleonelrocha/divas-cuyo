<?php

namespace Tests\Feature\Admin;

use App\Filament\Resources\ModelProfiles\Pages\ListModelProfiles;
use App\Filament\Resources\ModelProfiles\Pages\ViewModelProfile;
use App\Models\User;
use App\Services\AccountEnrollmentState;
use App\Services\ModelProfileModerationService;
use App\Services\ProfileApprovalFromIdentity;
use Livewire\Livewire;
use Tests\TestCase;

class ProfileRejectionRecoveryTest extends TestCase
{
    private function owner(): User
    {
        $owner = User::factory()->withCompletedRegistration()->create();
        $owner->forceFill(['profile_completion_status' => AccountEnrollmentState::ACTIVE])->save();
        $owner->modelProfile->forceFill(['identity_status' => 'approved', 'review_status' => 'approved'])->save();

        return $owner;
    }

    public function test_rejection_from_list_requires_reason_and_shows_it_to_model_even_with_incomplete_public_data(): void
    {
        $admin = User::factory()->create(['is_admin' => true]);
        $owner = $this->owner();
        $profile = $owner->modelProfile;
        $page = Livewire::actingAs($admin)->test(ListModelProfiles::class);
        $page->callTableAction('reject', $profile, data: ['reason' => ''])->assertHasTableActionErrors(['reason' => 'required']);
        $this->assertSame('approved', $profile->fresh()->review_status);
        $page = Livewire::actingAs($admin)->test(ListModelProfiles::class);
        $page->callTableAction('reject', $profile, data: ['reason' => 'Corregí tu nombre público.'])->assertHasNoTableActionErrors();
        $this->assertSame('rejected', $profile->fresh()->review_status);
        $this->assertFalse($profile->fresh()->is_published);
        $this->actingAs($owner)->get(route('account.dashboard'))->assertOk()
            ->assertSee('Tu perfil fue rechazado')->assertSee('Corregí tu nombre público.')
            ->assertSee('Enviar nuevamente a revisión');
    }

    public function test_legacy_rejection_is_visible_and_can_be_approved_from_general_tab(): void
    {
        $admin = User::factory()->create(['is_admin' => true]);
        $owner = $this->owner();
        $profile = $owner->modelProfile;
        app(ModelProfileModerationService::class)->reject($profile, $admin);
        $this->actingAs($owner)->get(route('account.dashboard'))->assertOk()
            ->assertSee('Este rechazo no tiene un motivo registrado');
        Livewire::actingAs($admin)->test(ViewModelProfile::class, ['record' => $profile->id])
            ->assertActionVisible('approve')->callAction('approve')->assertHasNoActionErrors();
        $this->assertSame('approved', $profile->fresh()->review_status);
        $this->assertFalse($profile->fresh()->is_published);
    }

    public function test_resubmission_requires_manual_approval_and_preserves_rejection_reason_until_approved(): void
    {
        $admin = User::factory()->create(['is_admin' => true]);
        $owner = $this->owner();
        $profile = $owner->modelProfile;
        $profile->forceFill(['stage_name' => 'Prueba', 'slug' => 'prueba'])->save();
        app(ModelProfileModerationService::class)->reject($profile, $admin, 'Corregir datos');
        $this->actingAs($owner)->post(route('account.profile.resubmit'))->assertRedirect(route('account.dashboard'));
        $this->assertSame('pending', $profile->fresh()->review_status);
        $this->assertFalse(app(ProfileApprovalFromIdentity::class)->sync($profile->fresh()));
        $this->assertFalse($profile->fresh()->is_published);
        $this->get(route('account.dashboard'))->assertSee('Tu perfil está nuevamente en revisión');
        Livewire::actingAs($admin)->test(ListModelProfiles::class)->set('activeTab', 'pending')
            ->assertCanSeeTableRecords([$profile])
            ->assertTableActionVisible('approve', $profile)->callTableAction('approve', $profile);
        $this->assertSame('approved', $profile->fresh()->review_status);
        $this->assertNull($profile->fresh()->review_rejection_reason);
    }

    public function test_owner_cannot_resubmit_someone_elses_profile(): void
    {
        $admin = User::factory()->create(['is_admin' => true]);
        $owner = $this->owner();
        $other = $this->owner();
        app(ModelProfileModerationService::class)->reject($other->modelProfile, $admin);
        $this->actingAs($owner)->post(route('account.profile.resubmit'), ['model_profile_id' => $other->modelProfile->id])
            ->assertSessionHasErrors('profile');
        $this->assertSame('rejected', $other->modelProfile->fresh()->review_status);
    }
}
