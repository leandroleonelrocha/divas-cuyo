<?php

namespace Tests\Feature\Admin;

use App\Filament\Resources\ModelProfiles\Pages\ListModelProfiles;
use App\Filament\Resources\ModelProfiles\Pages\ViewModelProfile;
use App\Jobs\DeleteModelProfileFiles;
use App\Models\User;
use App\Services\AccountEnrollmentState;
use App\Services\ModelProfileDeletionService;
use App\Services\PublicationPaymentService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Queue;
use Livewire\Livewire;
use Tests\TestCase;

class ModelProfileLifecycleTest extends TestCase
{
    public function test_admin_can_delete_profile_and_account_from_detail(): void
    {
        Queue::fake();
        $admin = User::factory()->create(['is_admin' => true]);
        $owner = User::factory()->create();
        $profile = $owner->modelProfile;
        $profile->bios()->create(['content' => 'Prueba', 'status' => 'pending']);

        Livewire::actingAs($admin)->test(ViewModelProfile::class, ['record' => $profile->id])
            ->assertActionVisible('delete')->callAction('delete')->assertHasNoActionErrors()
            ->assertRedirect();

        $this->assertDatabaseMissing('model_profiles', ['id' => $profile->id]);
        $this->assertDatabaseMissing('model_profile_bios', ['model_profile_id' => $profile->id]);
        $this->assertDatabaseMissing('users', ['id' => $owner->id]);
        $this->assertDatabaseHas('users', ['id' => $admin->id]);
    }

    public function test_account_deletion_removes_credentials_sessions_and_related_data_only_for_its_owner(): void
    {
        Queue::fake();
        $admin = User::factory()->create(['is_admin' => true]);
        $owner = User::factory()->withCompletedRegistration()->create();
        $other = User::factory()->create();
        $profile = $owner->modelProfile;
        foreach ([$owner, $other] as $user) {
            \Illuminate\Support\Facades\Password::createToken($user);
            \Illuminate\Support\Facades\DB::table('sessions')->insert([
                'id' => 'session-'.$user->id, 'user_id' => $user->id, 'payload' => '', 'last_activity' => time(),
            ]);
            $user->emailVerificationToken()->create([
                'token_hash' => hash('sha256', 'verify-'.$user->id), 'expires_at' => now()->addHour(),
            ]);
        }
        app(PublicationPaymentService::class)->register($profile, $admin, ['amount' => 100, 'period_days' => 30]);
        app(ModelProfileDeletionService::class)->delete($profile, $admin);
        foreach (['sessions', 'policy_acceptances', 'email_verification_tokens'] as $table) {
            $this->assertDatabaseMissing($table, ['user_id' => $owner->id]);
        }
        $this->assertDatabaseMissing('password_reset_tokens', ['email' => $owner->email]);
        $this->assertDatabaseMissing('publication_payments', ['model_profile_id' => $profile->id]);
        $this->assertDatabaseHas('users', ['id' => $other->id]);
        $this->assertDatabaseHas('sessions', ['user_id' => $other->id]);
        $this->assertDatabaseHas('password_reset_tokens', ['email' => $other->email]);
        $this->assertDatabaseHas('email_verification_tokens', ['user_id' => $other->id]);
        $this->assertFalse(\Illuminate\Support\Facades\Auth::guard('web')->validate([
            'email' => $owner->email, 'password' => 'password',
        ]));
        // The deleted email is available for a new registration.
        $replacement = User::factory()->create(['email' => $owner->email]);
        $this->assertNotSame($owner->id, $replacement->id);
    }

    public function test_admin_accounts_cannot_be_deleted_via_model_profiles(): void
    {
        $admin = User::factory()->create(['is_admin' => true]);
        $otherAdmin = User::factory()->create(['is_admin' => true]);
        try {
            app(ModelProfileDeletionService::class)->delete($otherAdmin->modelProfile, $admin);
            $this->fail('Administrator deletion should be forbidden.');
        } catch (AuthorizationException) {
            $this->assertDatabaseHas('users', ['id' => $otherAdmin->id]);
            $this->assertDatabaseHas('model_profiles', ['id' => $otherAdmin->modelProfile->id]);
        }
    }

    public function test_cleanup_removes_only_the_deleted_profiles_files(): void
    {
        $photos = \Illuminate\Support\Facades\Storage::fake(config('model-photos.disk'));
        $documents = \Illuminate\Support\Facades\Storage::fake(config('identity-documents.disk'));
        $videos = \Illuminate\Support\Facades\Storage::fake('model_videos');
        $photo = trim(config('model-photos.path_prefix'), '/').'/test/public.webp';
        $document = 'profiles/123/'.str_repeat('a', 40).'.jpg';
        $photos->put($photo, 'photo');
        $photos->put('keep.webp', 'other');
        $documents->put($document, 'identity');
        $videos->put('original.mp4', 'video');
        $job = new DeleteModelProfileFiles([$photo], [$document], [[
            'provider' => 'local', 'resource_id' => null, 'hosting_history' => [], 'original_path' => 'original.mp4',
        ]]);
        app()->call([$job, 'handle']);
        app()->call([$job, 'handle']);
        $photos->assertMissing($photo);
        $photos->assertExists('keep.webp');
        $documents->assertMissing($document);
        $videos->assertMissing('original.mp4');
    }

    public function test_delete_is_available_from_list(): void
    {
        Queue::fake();
        $admin = User::factory()->create(['is_admin' => true]);
        $profile = User::factory()->create()->modelProfile;
        Livewire::actingAs($admin)->test(ListModelProfiles::class)
            ->assertTableActionVisible('delete', $profile)->callTableAction('delete', $profile);
        $this->assertDatabaseMissing('model_profiles', ['id' => $profile->id]);
        $this->assertDatabaseMissing('users', ['id' => $profile->user_id]);
    }

    public function test_model_cannot_delete_profile_through_service(): void
    {
        $owner = User::factory()->create();
        $this->expectException(AuthorizationException::class);
        app(ModelProfileDeletionService::class)->delete($owner->modelProfile, $owner);
    }

    public function test_profile_can_be_unpublished_and_republished_from_general_tab(): void
    {
        $admin = User::factory()->create(['is_admin' => true]);
        $owner = User::factory()->create();
        $owner->forceFill(['profile_completion_status' => AccountEnrollmentState::ACTIVE])->save();
        $profile = $owner->modelProfile;
        $profile->forceFill(['identity_status' => 'approved', 'review_status' => 'approved', 'is_published' => true])->save();
        app(PublicationPaymentService::class)->register($profile, $admin, ['amount' => 100, 'period_days' => 30]);

        $page = Livewire::actingAs($admin)->test(ViewModelProfile::class, ['record' => $profile->id]);
        $page->assertActionVisible('unpublish')->callAction('unpublish');
        $this->assertFalse($profile->fresh()->is_published);
        $page->assertActionVisible('publish')->callAction('publish')->assertHasNoActionErrors();
        $this->assertTrue($profile->fresh()->is_published);
    }

    public function test_missing_payment_explains_why_publication_is_blocked(): void
    {
        $admin = User::factory()->create(['is_admin' => true]);
        $owner = User::factory()->create();
        $owner->forceFill(['profile_completion_status' => AccountEnrollmentState::ACTIVE])->save();
        $profile = $owner->modelProfile;
        $profile->forceFill(['identity_status' => 'approved', 'review_status' => 'approved'])->save();
        Livewire::actingAs($admin)->test(ViewModelProfile::class, ['record' => $profile->id])
            ->assertActionVisible('publish')
            ->assertActionExists('publish', fn ($action) => str_contains($action->getModalDescription(), 'pago vigente') && $action->getModalSubmitAction() === null);
        $this->assertFalse($profile->fresh()->is_published);
    }
}
