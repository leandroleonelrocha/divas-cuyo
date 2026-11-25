<?php

namespace App\Services;

use App\Jobs\DeleteModelProfileFiles;
use App\Models\ModelProfile;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

class ModelProfileDeletionService
{
    public function delete(ModelProfile $profile, User $admin): void
    {
        DB::transaction(function () use ($profile, $admin): void {
            $owner = User::query()->lockForUpdate()->findOrFail($profile->user_id);
            $record = ModelProfile::query()->lockForUpdate()->findOrFail($profile->id);
            Gate::forUser($admin)->authorize('delete', $record);
            $paths = $record->photos()->with('versions')->get()->flatMap(fn ($photo) =>
                $photo->versions->flatMap(fn ($version) => [
                    $version->original_path, $version->processed_path, $version->public_path, $version->thumbnail_path,
                ]))->filter()->values()->all();
            $documents = $record->documents()->pluck('storage_path')->all();
            $videos = $record->videos()->withTrashed()->get()->map(fn ($video) => $video->only([
                'provider', 'resource_id', 'hosting_history', 'original_path',
            ]))->all();

            $record->delete();
            $owner->forceFill(['profile_completion_status' => AccountEnrollmentState::INCOMPLETE, 'is_published' => false])->save();
            DeleteModelProfileFiles::dispatch($paths, $documents, $videos)->afterCommit();
        });
    }
}
