<?php

namespace Tests\Feature\Account;

use App\Models\User;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class AccountPasswordTest extends TestCase
{
    public function test_menu_and_password_page_are_available_without_a_completed_profile(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user)->get(route('account.password.edit'))->assertOk()
            ->assertSee('Cambiar contraseña')->assertSee('Contraseña actual')
            ->assertSee(route('account.password.edit'), false);
    }

    public function test_password_changes_only_for_the_authenticated_user(): void
    {
        $user = User::factory()->create();
        $other = User::factory()->create();
        $token = $user->remember_token;
        $this->actingAs($user)->put(route('account.password.update'), [
            'user_id' => $other->id, 'current_password' => 'password',
            'password' => 'new-password-2026', 'password_confirmation' => 'new-password-2026',
        ])->assertRedirect(route('account.password.edit'))->assertSessionHas('success');
        $this->assertTrue(Hash::check('new-password-2026', $user->fresh()->password));
        $this->assertFalse(Hash::check('password', $user->fresh()->password));
        $this->assertNotSame($token, $user->fresh()->remember_token);
        $this->assertTrue(Hash::check('password', $other->fresh()->password));
        $this->assertAuthenticatedAs($user);
    }

    public function test_incorrect_current_password_is_rejected_and_not_flashed(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user)->from(route('account.password.edit'))->put(route('account.password.update'), [
            'current_password' => 'incorrect', 'password' => 'new-password-2026', 'password_confirmation' => 'new-password-2026',
        ])->assertSessionHasErrors('current_password')->assertSessionMissing('_old_input.current_password')
            ->assertSessionMissing('_old_input.password')->assertSessionMissing('_old_input.password_confirmation');
        $this->assertTrue(Hash::check('password', $user->fresh()->password));
    }

    public function test_short_mismatched_and_unchanged_passwords_are_rejected(): void
    {
        $user = User::factory()->create();
        foreach ([['short', 'short'], ['new-password-2026', 'different'], ['password', 'password']] as [$password, $confirmation]) {
            $this->actingAs($user)->put(route('account.password.update'), [
                'current_password' => 'password', 'password' => $password, 'password_confirmation' => $confirmation,
            ])->assertSessionHasErrors('password');
        }
        $this->assertTrue(Hash::check('password', $user->fresh()->password));
    }

    public function test_guests_cannot_view_or_submit_the_form(): void
    {
        $this->get(route('account.password.edit'))->assertRedirect(route('login.show'));
        $this->put(route('account.password.update'), [])->assertRedirect(route('login.show'));
    }
}
