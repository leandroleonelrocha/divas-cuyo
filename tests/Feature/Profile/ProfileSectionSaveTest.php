<?php

namespace Tests\Feature\Profile;

use App\Models\User;
use Tests\TestCase;

class ProfileSectionSaveTest extends TestCase
{
    public function test_private_section_saves_without_public_fields_and_ignores_injected_public_fields(): void
    {
        $user = User::factory()->withCompletedRegistration()->create();
        $profile = $user->modelProfile;
        $before = $profile->only(['stage_name', 'slug', 'nationality', 'public_age', 'show_age', 'rate_30min']);
        $this->actingAs($user)->patch(route('account.profile.update'), [
            'section' => 'private', 'real_first_name' => 'Ana', 'real_last_name' => 'Prueba',
            'birth_date' => '1990-01-01', 'private_phone' => '5492611234567',
            'stage_name' => 'No guardar', 'nationality' => 'No guardar',
        ])->assertSessionHasNoErrors()->assertRedirect(route('account.profile.edit'));
        $this->assertSame('Ana', $profile->fresh()->privateDetails->real_first_name);
        $this->assertSame($before, $profile->fresh()->only(array_keys($before)));
    }

    public function test_public_section_saves_before_private_section_is_complete(): void
    {
        $user = User::factory()->withCompletedRegistration()->create();
        $this->actingAs($user)->patch(route('account.profile.update'), [
            'section' => 'public', 'stage_name' => 'Nombre artístico', 'nationality' => 'Argentina', 'show_age' => false,
            'real_first_name' => 'No guardar', 'birth_date' => '1990-01-01',
        ])->assertSessionHasNoErrors()->assertRedirect(route('account.profile.edit'));
        $profile = $user->modelProfile->fresh();
        $this->assertSame('Nombre artístico', $profile->stage_name);
        $this->assertNull($profile->privateDetails);
    }

    public function test_public_age_uses_saved_birth_date_and_public_save_preserves_private_details_and_identity(): void
    {
        $user = User::factory()->withCompletedRegistration()->create();
        $profile = $user->modelProfile;
        $profile->privateDetails()->create(['real_first_name' => 'Ana', 'real_last_name' => 'Prueba', 'birth_date' => now()->subYears(30)->toDateString()]);
        $profile->forceFill(['identity_status' => 'approved'])->save();
        $before = $profile->privateDetails->getAttributes();
        $this->actingAs($user)->patch(route('account.profile.update'), [
            'section' => 'public', 'stage_name' => 'Nombre artístico', 'nationality' => 'Argentina', 'show_age' => true,
            'public_age' => 28, 'birth_date' => '1900-01-01',
        ])->assertSessionHasNoErrors();
        $this->assertSame($before, $profile->fresh()->privateDetails->getAttributes());
        $this->assertSame('approved', $profile->fresh()->identity_status);
        $this->assertSame(28, $profile->fresh()->public_age);
        $this->patch(route('account.profile.update'), [
            'section' => 'public', 'stage_name' => 'No guardar', 'nationality' => 'Argentina', 'show_age' => true,
            'public_age' => 40,
        ])->assertSessionHasErrors('public_age');
        $this->assertSame('Nombre artístico', $profile->fresh()->stage_name);
    }

    public function test_private_save_still_resets_identity_when_identifying_data_changes(): void
    {
        $user = User::factory()->withCompletedRegistration()->create();
        $profile = $user->modelProfile;
        $profile->privateDetails()->create(['real_first_name' => 'Ana', 'real_last_name' => 'Prueba', 'birth_date' => '1990-01-01']);
        $profile->forceFill(['identity_status' => 'approved'])->save();
        $this->actingAs($user)->patch(route('account.profile.update'), [
            'section' => 'private', 'real_first_name' => 'Ana', 'real_last_name' => 'Cambio', 'birth_date' => '1990-01-01',
        ])->assertSessionHasNoErrors();
        $this->assertSame('incomplete', $profile->fresh()->identity_status);
    }

    public function test_existing_combined_requests_remain_supported(): void
    {
        $user = User::factory()->withCompletedRegistration()->create();
        $this->actingAs($user)->patch(route('account.profile.update'), [
            'real_first_name' => 'Ana', 'real_last_name' => 'Prueba', 'birth_date' => '1990-01-01',
            'stage_name' => 'Nombre artístico', 'nationality' => 'Argentina', 'show_age' => false,
        ])->assertSessionHasNoErrors();
        $this->assertSame('Ana', $user->modelProfile->fresh()->privateDetails->real_first_name);
        $this->assertSame('Nombre artístico', $user->modelProfile->fresh()->stage_name);
    }

    public function test_page_has_separate_forms_for_private_and_public_details(): void
    {
        $user = User::factory()->withCompletedRegistration()->create();
        $response = $this->actingAs($user)->get(route('account.profile.edit'))->assertOk();
        $document = new \DOMDocument;
        @$document->loadHTML($response->getContent());
        $xpath = new \DOMXPath($document);
        foreach (['private' => 'real_first_name', 'public' => 'stage_name'] as $section => $field) {
            $forms = $xpath->query('//form[input[@name="section" and @value="'.$section.'"]]');
            $this->assertSame(1, $forms->length);
            $this->assertSame(1, $xpath->query('.//input[@name="'.$field.'"]', $forms->item(0))->length);
            $other = $section === 'private' ? 'stage_name' : 'real_first_name';
            $this->assertSame(0, $xpath->query('.//input[@name="'.$other.'"]', $forms->item(0))->length);
        }
    }
}
