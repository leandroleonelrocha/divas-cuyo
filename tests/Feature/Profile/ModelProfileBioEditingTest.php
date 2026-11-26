<?php

namespace Tests\Feature\Profile;

use App\Models\User;
use Tests\TestCase;

class ModelProfileBioEditingTest extends TestCase
{
    public function test_pending_bio_can_be_edited_without_adding_another_bio(): void
    {
        $user = User::factory()->withCompletedRegistration()->create();
        $bio = $user->modelProfile->bios()->create(['content' => 'Mi presentación original.', 'status' => 'pending']);
        $this->actingAs($user)->get(route('account.profile.edit'))->assertOk()
            ->assertSee('Editar biografía')->assertSee('Mi presentación original.')
            ->assertSee(route('account.profile.bios.update', $bio), false);
        $this->patch(route('account.profile.bios.update', $bio), ['content' => 'Mi presentación modificada.'])
            ->assertSessionHasNoErrors()->assertRedirect(route('account.profile.edit'));
        $this->assertSame(1, $user->modelProfile->bios()->count());
        $this->assertSame('Mi presentación modificada.', $bio->fresh()->content);
        $this->assertSame('pending', $bio->fresh()->status);
    }

    public function test_editing_approved_bio_keeps_public_text_until_approval(): void
    {
        $user = User::factory()->withCompletedRegistration()->create();
        $profile = $user->modelProfile;
        $bio = $profile->bios()->create(['content' => 'Mi presentación aprobada.', 'status' => 'approved']);
        $profile->update(['current_bio_id' => $bio->id]);
        $this->actingAs($user)->get(route('account.profile.edit'))->assertOk()->assertSee('Mi presentación aprobada.');
        $this->patch(route('account.profile.bios.update', $bio), ['content' => 'Mi presentación modificada.'])->assertSessionHasNoErrors();
        $this->assertSame($bio->id, $profile->fresh()->current_bio_id);
        $this->assertSame('Mi presentación aprobada.', $bio->fresh()->content);
        $pending = $profile->bios()->where('status', 'pending')->firstOrFail();
        $this->assertSame('Mi presentación modificada.', $pending->content);
        $response = $this->get(route('account.profile.edit'))->assertSee(route('account.profile.bios.update', $pending), false);
        $doc = new \DOMDocument;
        @$doc->loadHTML($response->getContent());
        $xpath = new \DOMXPath($doc);
        $this->assertSame('Mi presentación modificada.', $xpath->query('//textarea[@name="content"]')->item(0)->textContent);
        $this->patch(route('account.profile.bios.update', $bio), ['content' => 'Un cambio sobre texto viejo.'])->assertSessionHasErrors('content');
        $this->assertSame(2, $profile->bios()->count());
    }

    public function test_cannot_edit_another_models_bio(): void
    {
        $owner = User::factory()->withCompletedRegistration()->create();
        $other = User::factory()->withCompletedRegistration()->create();
        $bio = $other->modelProfile->bios()->create(['content' => 'Presentación de otra modelo.', 'status' => 'pending']);
        $this->actingAs($owner)->patch(route('account.profile.bios.update', $bio), ['content' => 'Intento de editar otro perfil.'])->assertForbidden();
        $this->assertSame('Presentación de otra modelo.', $bio->fresh()->content);
    }

    public function test_invalid_edit_keeps_entered_text_and_editor_open(): void
    {
        $user = User::factory()->withCompletedRegistration()->create();
        $bio = $user->modelProfile->bios()->create(['content' => 'Mi presentación original.', 'status' => 'pending']);
        $this->actingAs($user)->from(route('account.profile.edit'))->patch(route('account.profile.bios.update', $bio), ['content' => 'Corto'])->assertSessionHasErrors('content');
        $response = $this->get(route('account.profile.edit'))->assertSee('Corto');
        $doc = new \DOMDocument;
        @$doc->loadHTML($response->getContent());
        $xpath = new \DOMXPath($doc);
        $this->assertSame(0, $xpath->query('//form[@id="bio-edit-form"]/@hidden')->length);
        $this->assertSame('Mi presentación original.', $bio->fresh()->content);
    }
}
