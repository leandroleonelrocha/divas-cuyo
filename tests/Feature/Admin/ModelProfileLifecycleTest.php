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
    public function test_admin_can_delete_profile_from_detail_and_keep_account(): void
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
        $this->assertSame(AccountEnrollmentState::INCOMPLETE, $owner->fresh()->profile_completion_status);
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
