<?php

namespace Tests\Feature\Profile;

use App\Models\User;
use App\Services\ModelProfilePhysicalModerationService;
use Tests\TestCase;

class BodyMeasurementsTest extends TestCase
{
    private function data(): array
    {
        return ['height_cm' => 170, 'weight_kg' => 60, 'eye_color' => 'Marrón', 'bust_cm' => 90, 'waist_cm' => 60, 'hips_cm' => 90];
    }

    public function test_three_fields_are_saved_in_existing_column_and_promoted_after_approval(): void
    {
        $user = User::factory()->withCompletedRegistration()->create();
        $admin = User::factory()->create(['is_admin' => true]);
        $profile = $user->modelProfile;
        $profile->update(['measurements' => '85-60-85']);
        $this->actingAs($user)->post(route('account.profile.physical-revisions.store'), $this->data() + ['measurements' => 'ignore this'])
            ->assertSessionHasNoErrors();
        $revision = $profile->physicalRevisions()->firstOrFail();
        $this->assertSame('90-60-90', $revision->measurements);
        $this->assertSame('85-60-85', $profile->fresh()->measurements);
        app(ModelProfilePhysicalModerationService::class)->approve($revision, $admin);
        $this->assertSame('90-60-90', $profile->fresh()->measurements);
    }

    public function test_missing_or_invalid_measurements_do_not_create_a_revision(): void
    {
        $user = User::factory()->withCompletedRegistration()->create();
        foreach ([null, 'abc', '60-90', 0, -10, 301, 60.5] as $invalid) {
            $this->actingAs($user)->post(route('account.profile.physical-revisions.store'), array_replace($this->data(), ['waist_cm' => $invalid]))
                ->assertSessionHasErrors('waist_cm');
        }
        $this->assertSame(0, $user->modelProfile->physicalRevisions()->count());
    }

    public function test_existing_measurements_populate_separate_fields_and_unknown_formats_are_preserved(): void
    {
        $user = User::factory()->withCompletedRegistration()->create();
        $user->modelProfile->update(['measurements' => '90 / 60 / 95']);
        $response = $this->actingAs($user)->get(route('account.profile.edit'))->assertOk();
        $doc = new \DOMDocument;
        @$doc->loadHTML($response->getContent());
        $xpath = new \DOMXPath($doc);
        foreach (['bust_cm' => '90', 'waist_cm' => '60', 'hips_cm' => '95'] as $field => $value) {
            $this->assertSame($value, $xpath->query('//input[@name="'.$field.'"]')->item(0)->getAttribute('value'));
        }
        $user->modelProfile->update(['measurements' => 'Medidas antiguas']);
        $this->get(route('account.profile.edit'))->assertSee('Medidas anteriores: Medidas antiguas');
        $this->assertSame('Medidas antiguas', $user->modelProfile->fresh()->measurements);
    }
}
