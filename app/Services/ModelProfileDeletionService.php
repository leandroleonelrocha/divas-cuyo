<?php

namespace App\Services;

use App\Jobs\DeleteModelProfileFiles;
use App\Models\ModelProfile;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Password;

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
            Password::deleteToken($owner);
            DB::table('sessions')->where('user_id', $owner->id)->delete();
            $owner->delete();
            DeleteModelProfileFiles::dispatch($paths, $documents, $videos)->afterCommit();
        });
    }
}
