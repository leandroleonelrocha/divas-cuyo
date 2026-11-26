<?php

namespace Tests\Feature\Profile;

use App\Models\User;
use App\Services\ModelProfilePhysicalModerationService;
use Tests\TestCase;

class ProfileSingleEntryFieldsTest extends TestCase
{
    public function test_each_field_is_present_only_once_in_the_profile_form(): void
    {
        $user = User::factory()->withCompletedRegistration()->create();
        $response = $this->actingAs($user)->get(route('account.profile.edit'))->assertOk();
        $doc = new \DOMDocument;
        @$doc->loadHTML($response->getContent());
        $xpath = new \DOMXPath($doc);
        foreach (['height_cm', 'weight_kg', 'bust_cm', 'waist_cm', 'hips_cm', 'nationality'] as $field) {
            $this->assertSame(1, $xpath->query('//input[@name="'.$field.'"]')->length);
        }
        foreach (['real_height_cm', 'real_weight_kg', 'real_measurements'] as $field) {
            $this->assertSame(0, $xpath->query('//input[@name="'.$field.'"]')->length);
        }
    }

    public function test_private_save_preserves_historical_physical_details(): void
    {
        $user = User::factory()->withCompletedRegistration()->create();
        $profile = $user->modelProfile;
        $profile->privateDetails()->create([
            'real_first_name' => 'Ana', 'real_last_name' => 'Prueba', 'birth_date' => '1990-01-01',
            'real_height_cm' => 170, 'real_weight_kg' => 60, 'real_measurements' => '90-60-90',
        ]);
        $this->actingAs($user)->patch(route('account.profile.update'), [
            'section' => 'private', 'real_first_name' => 'Ana', 'real_last_name' => 'Prueba', 'birth_date' => '1990-01-01',
            'real_height_cm' => 180,
        ])->assertSessionHasNoErrors();
        $this->assertDatabaseHas('model_profile_private_details', [
            'model_profile_id' => $profile->id, 'real_height_cm' => 170, 'real_weight_kg' => 60, 'real_measurements' => '90-60-90',
        ]);
    }

    public function test_physical_revision_does_not_require_or_overwrite_nationality(): void
    {
        $user = User::factory()->withCompletedRegistration()->create();
        $admin = User::factory()->create(['is_admin' => true]);
        $profile = $user->modelProfile;
        $this->actingAs($user)->post(route('account.profile.physical-revisions.store'), [
            'height_cm' => 170, 'weight_kg' => 60, 'measurements' => '90-60-90', 'eye_color' => 'Marrón',
        ])->assertSessionHasNoErrors();
        $revision = $profile->physicalRevisions()->firstOrFail();
        $profile->update(['nationality' => 'Argentina']);
        app(ModelProfilePhysicalModerationService::class)->approve($revision, $admin);
        $this->assertSame('Argentina', $profile->fresh()->nationality);
        $this->assertSame(170, $profile->fresh()->height_cm);
    }
}
