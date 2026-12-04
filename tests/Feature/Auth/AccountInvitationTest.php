<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use App\Notifications\AccountInvitation;
use App\Services\AccountInvitationService;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class AccountInvitationTest extends TestCase
{
    private function invite(User $user): string
    {
        app(AccountInvitationService::class)->send($user);
        $token = '';
        Notification::assertSentOnDemand(AccountInvitation::class, function ($notification, $channels, $notifiable) use (&$token, $user) {
            $token = $notification->token;
            return $notifiable->routes['mail'] === $user->email;
        });
        return $token;
    }

    protected function setUp(): void
    {
        parent::setUp();
        Notification::fake();
    }

    public function test_invitation_sets_password_verifies_email_and_allows_login_without_recreating_profile(): void
    {
        $owner = User::factory()->withCompletedRegistration()->unverified()->create(['email' => 'model@example.com']);
        $profileId = $owner->modelProfile->id;
        $token = $this->invite($owner);
        $this->get(route('account.invitation.show', $token))->assertOk()->assertSee('Activá tu cuenta');
        $this->assertNull($owner->fresh()->email_verified_at);
        $this->post(route('account.invitation.accept', $token), [
            'password' => 'My-new-password-2026', 'password_confirmation' => 'My-new-password-2026',
        ])->assertRedirect(route('login.show'));
        $this->assertNotNull($owner->fresh()->email_verified_at);
        $this->assertTrue(Hash::check('My-new-password-2026', $owner->fresh()->password));
        $this->assertSame($profileId, $owner->fresh()->modelProfile->id);
        $this->assertDatabaseMissing('account_invitations', ['user_id' => $owner->id]);
        $this->get(route('account.invitation.show', $token))->assertStatus(410);
        $this->post(route('login.store'), ['email' => $owner->email, 'password' => 'My-new-password-2026'])->assertRedirect();
        $this->assertAuthenticatedAs($owner);
    }

    public function test_expired_invitation_cannot_set_password_or_verify_email(): void
    {
        $owner = User::factory()->unverified()->create(['email' => 'model@example.com']);
        $token = $this->invite($owner);
        $this->travel(49)->hours();
        $this->get(route('account.invitation.show', $token))->assertStatus(410);
        $this->post(route('account.invitation.accept', $token), [
            'password' => 'new-password', 'password_confirmation' => 'new-password',
        ])->assertSessionHasErrors('invitation');
        $this->assertNull($owner->fresh()->email_verified_at);
        $this->assertTrue(Hash::check('password', $owner->fresh()->password));
    }

    public function test_email_change_invalidates_the_invitation(): void
    {
        $owner = User::factory()->unverified()->create(['email' => 'model@example.com']);
        $token = $this->invite($owner);
        $owner->update(['email' => 'another@example.com']);
        $this->get(route('account.invitation.show', $token))->assertStatus(410);
        $this->post(route('account.invitation.accept', $token), [
            'password' => 'new-password', 'password_confirmation' => 'new-password',
        ])->assertSessionHasErrors('invitation');
        $this->assertNull($owner->fresh()->email_verified_at);
    }

    public function test_resending_invalidates_old_link_and_normal_import_does_not_repeat_mail(): void
    {
        $owner = User::factory()->unverified()->create(['email' => 'model@example.com']);
        $token = $this->invite($owner);
        $service = app(AccountInvitationService::class);
        $this->assertFalse($service->send($owner));
        Notification::assertCount(1);
        $this->assertTrue($service->send($owner, resend: true));
        Notification::assertCount(2);
        $this->get(route('account.invitation.show', $token))->assertStatus(410);
    }

    public function test_admin_verified_and_placeholder_accounts_do_not_receive_invitations(): void
    {
        foreach ([['is_admin' => true, 'email_verified_at' => null, 'email' => 'admin@example.com'],
            ['email' => 'verified@example.com'], ['email' => 'fake@divascuyo.test', 'email_verified_at' => null]] as $attributes) {
            $owner = User::factory()->create($attributes);
            $this->assertFalse(app(AccountInvitationService::class)->send($owner));
        }
        Notification::assertNothingSent();
    }

    public function test_admin_can_resend_invitation_from_profile_detail(): void
    {
        $admin = User::factory()->create(['is_admin' => true]);
        $owner = User::factory()->unverified()->create(['email' => 'model@example.com']);
        \Livewire\Livewire::actingAs($admin)->test(\App\Filament\Resources\ModelProfiles\Pages\ViewModelProfile::class, [
            'record' => $owner->modelProfile->id,
        ])->assertActionVisible('inviteAccount')->callAction('inviteAccount')->assertHasNoActionErrors();
        Notification::assertSentOnDemand(AccountInvitation::class);
    }

    public function test_password_validation_does_not_consume_invitation(): void
    {
        $owner = User::factory()->unverified()->create(['email' => 'model@example.com']);
        $token = $this->invite($owner);
        $this->post(route('account.invitation.accept', $token), [
            'password' => 'short', 'password_confirmation' => 'different',
        ])->assertSessionHasErrors('password')->assertSessionMissing('_old_input.password');
        $this->assertNull($owner->fresh()->email_verified_at);
        $this->assertDatabaseHas('account_invitations', ['user_id' => $owner->id]);
    }

    public function test_reused_or_forged_token_cannot_change_another_accounts_password(): void
    {
        $owner = User::factory()->unverified()->create(['email' => 'model@example.com']);
        $other = User::factory()->unverified()->create(['email' => 'other@example.com']);
        $token = $this->invite($owner);
        app(AccountInvitationService::class)->accept($token, 'first-password');
        foreach ([$token, 'invalid-token'] as $invalid) {
            $this->post(route('account.invitation.accept', $invalid), [
                'user_id' => $other->id, 'email' => $other->email,
                'password' => 'new-password', 'password_confirmation' => 'new-password',
            ])->assertSessionHasErrors('invitation');
        }
        $this->assertTrue(Hash::check('first-password', $owner->fresh()->password));
        $this->assertTrue(Hash::check('password', $other->fresh()->password));
        $this->assertNull($other->fresh()->email_verified_at);
    }
}
