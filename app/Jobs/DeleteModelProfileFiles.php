<?php

namespace App\Jobs;

use App\Services\ModelPhotoStorage;
use App\Services\PrivateIdentityDocumentStorage;
use App\Services\VideoHosting\VideoHostingManager;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Storage;

class DeleteModelProfileFiles implements ShouldQueue
{
    use Queueable;

    public int $tries = 5;
    public int $backoff = 60;

    public function __construct(public array $photos, public array $documents, public array $videos)
    {
        $this->onConnection(config('model-videos.queue_connection'))->onQueue('videos');
    }

    public function handle(ModelPhotoStorage $photos, PrivateIdentityDocumentStorage $documents, VideoHostingManager $hosting): void
    {
        $photos->deletePaths($this->photos);
        foreach ($this->documents as $path) {
            $documents->delete($path);
        }
        foreach ($this->videos as $video) {
            if ($video['resource_id']) {
                $hosting->provider($video['provider'])->delete($video['resource_id']);
            }
            foreach ($video['hosting_history'] ?? [] as $copy) {
                $hosting->provider($copy['provider'])->delete($copy['resource_id']);
            }
            if ($video['original_path']) {
                Storage::disk('model_videos')->delete($video['original_path']);
            }
        }
    }
}
