<?php

namespace Tests\Feature\Profile;

use App\Enums\ModelBodyType;
use App\Models\User;
use Tests\TestCase;

class ModelBodyTypeTest extends TestCase
{
    private function physicalData(): array
    {
        return ['height_cm' => 170, 'weight_kg' => 60, 'measurements' => '90-60-90', 'eye_color' => 'Marrón'];
    }

    public function test_all_catalog_options_can_be_submitted(): void
    {
        foreach (ModelBodyType::cases() as $type) {
            $user = User::factory()->withCompletedRegistration()->create();
            $this->actingAs($user)->post(route('account.profile.physical-revisions.store'), [
                ...$this->physicalData(), 'body_type' => $type->value,
            ])->assertSessionHasNoErrors();
            $this->assertSame($type->value, $user->modelProfile->physicalRevisions()->firstOrFail()->body_type);
        }
    }

    public function test_free_text_is_rejected_but_unspecified_is_allowed(): void
    {
        $user = User::factory()->withCompletedRegistration()->create();
        $this->actingAs($user)->post(route('account.profile.physical-revisions.store'), [
            ...$this->physicalData(), 'body_type' => 'Texto arbitrario',
        ])->assertSessionHasErrors('body_type');
        $this->assertSame(0, $user->modelProfile->physicalRevisions()->count());
        $this->post(route('account.profile.physical-revisions.store'), [
            ...$this->physicalData(), 'body_type' => '',
        ])->assertSessionHasNoErrors();
        $this->assertNull($user->modelProfile->physicalRevisions()->firstOrFail()->body_type);
    }

    public function test_form_preserves_known_selection_and_explains_legacy_values(): void
    {
        $user = User::factory()->withCompletedRegistration()->create();
        $user->modelProfile->update(['body_type' => 'Atlética']);
        $response = $this->actingAs($user)->get(route('account.profile.edit'))->assertOk();
        $doc = new \DOMDocument;
        @$doc->loadHTML($response->getContent());
        $xpath = new \DOMXPath($doc);
        $this->assertSame('Atlética', $xpath->query('//select[@name="body_type"]/option[@selected]')->item(0)->getAttribute('value'));
        $this->assertSame(0, $xpath->query('//input[@name="body_type"]')->length);
        $user->modelProfile->update(['body_type' => 'Valor previo']);
        $this->get(route('account.profile.edit'))->assertOk()->assertSee('Valor anterior: Valor previo');
        $this->assertSame('Valor previo', $user->modelProfile->fresh()->body_type);
    }
}
