<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use App\Services\AccountInvitationService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;
use Tests\TestCase;

class InvitedPasswordResetTest extends TestCase
{
    public function test_valid_reset_activates_invited_account_and_allows_login(): void
    {
        Notification::fake();
        $owner = User::factory()->withCompletedRegistration()->unverified()->create(['email' => 'model@example.com']);
        app(AccountInvitationService::class)->send($owner);
        $token = Password::createToken($owner);
        $this->post(route('password.update'), [
            'email' => $owner->email, 'token' => $token,
            'password' => 'new-password-2026', 'password_confirmation' => 'new-password-2026',
        ])->assertRedirect(route('login.show'))->assertSessionHasNoErrors();
        $this->assertNotNull($owner->fresh()->email_verified_at);
        $this->assertTrue(Hash::check('new-password-2026', $owner->fresh()->password));
        $this->assertDatabaseMissing('account_invitations', ['user_id' => $owner->id]);
        $this->post(route('login.store'), ['email' => $owner->email, 'password' => 'new-password-2026'])->assertRedirect();
        $this->assertAuthenticatedAs($owner);
    }

    public function test_invalid_recovery_token_never_activates_invited_account(): void
    {
        Notification::fake();
        $owner = User::factory()->unverified()->create(['email' => 'model@example.com']);
        app(AccountInvitationService::class)->send($owner);
        $this->post(route('password.update'), [
            'email' => $owner->email, 'token' => 'invalid',
            'password' => 'new-password-2026', 'password_confirmation' => 'new-password-2026',
        ])->assertSessionHasErrors('email');
        $this->assertNull($owner->fresh()->email_verified_at);
        $this->assertTrue(Hash::check('password', $owner->fresh()->password));
        $this->assertDatabaseHas('account_invitations', ['user_id' => $owner->id]);
    }

    public function test_reset_does_not_verify_a_non_invited_account_or_an_invitation_for_an_old_email(): void
    {
        Notification::fake();
        foreach ([false, true] as $oldInvitation) {
            $owner = User::factory()->unverified()->create(['email' => ($oldInvitation ? 'old' : 'normal').'@example.com']);
            if ($oldInvitation) {
                app(AccountInvitationService::class)->send($owner);
                $owner->update(['email' => 'changed@example.com']);
            }
            $this->post(route('password.update'), [
                'email' => $owner->email, 'token' => Password::createToken($owner),
                'password' => 'new-password-2026', 'password_confirmation' => 'new-password-2026',
            ])->assertSessionHasNoErrors()->assertSessionHas('status', 'Tu contraseña fue actualizada. Todavía necesitás verificar tu correo antes de ingresar.');
            $this->assertNull($owner->fresh()->email_verified_at);
        }
    }
}
