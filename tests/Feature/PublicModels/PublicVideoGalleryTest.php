<?php

namespace Tests\Feature\PublicModels;

use Illuminate\Support\Str;
use Tests\Support\PublicModelProfileFixtures;
use Tests\TestCase;

class PublicVideoGalleryTest extends TestCase
{
    use PublicModelProfileFixtures;
    use \Tests\Support\AcceptsLegalDisclaimer;

    public function test_public_gallery_uses_posters_and_an_unloaded_modal_player(): void
    {
        $profile = $this->publicProfile();
        foreach (['approved', 'pending'] as $status) {
            $profile->videos()->create([
                'public_token' => (string) Str::uuid(), 'resource_id' => (string) Str::uuid(), 'provider' => 'local',
                'original_path' => 'originals/private.mp4', 'original_name' => 'private.mp4', 'original_size' => 100,
                'processing_status' => 'ready', 'moderation_status' => $status, 'watermarked_at' => now(), 'duration' => 42.4,
            ]);
        }
        $response = $this->get('/modelos/mia')->assertOk()->assertSee('0:42')->assertDontSee('originals/private.mp4');
        $this->assertCount(1, $response->viewData('publicProfile')->videos);
        $doc = new \DOMDocument;
        @$doc->loadHTML($response->getContent());
        $xpath = new \DOMXPath($doc);
        $this->assertSame(1, $xpath->query('//button[@data-video-url]')->length);
        $this->assertSame(1, $xpath->query('//button[@data-video-url]/img[@loading="lazy"]')->length);
        $this->assertSame(0, $xpath->query('//video[@src] | //video/source[@src]')->length);
        $this->assertSame(1, $xpath->query('//dialog/video[@preload="none" and @controls]')->length);
        $response->assertSee('aria-label="1 videos"', false);
    }

    public function test_profile_without_videos_has_no_video_section_or_player(): void
    {
        $this->publicProfile();
        $this->get('/modelos/mia')->assertOk()->assertDontSee('data-public-videos', false)->assertDontSee('<video', false);
    }
}
