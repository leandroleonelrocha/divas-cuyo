<?php

namespace Tests\Feature\Profile;

use App\Models\User;
use Database\Seeders\PerfilesDivasCuyoSeeder;
use Database\Seeders\ProvinceSeeder;
use Database\Seeders\LocalitySeeder;
use Database\Seeders\PublicationTypeSeeder;
use Database\Seeders\ServiceSeeder;
use Tests\TestCase;

class SeedProfileEmailTest extends TestCase
{
    private function seedAlice(): void
    {
        $data = json_decode(file_get_contents(database_path('seeders/data/perfiles_divas_cuyo.json')), true);
        $row = collect($data['perfiles'])->firstWhere('Nombre', 'alice');
        (new \ReflectionMethod(PerfilesDivasCuyoSeeder::class, 'seedRow'))->invoke(new PerfilesDivasCuyoSeeder, $row);
    }

    public function test_real_email_reuses_existing_seed_account_and_profile_on_repeated_imports(): void
    {
        \Illuminate\Support\Facades\Notification::fake();
        $this->seed([ProvinceSeeder::class, LocalitySeeder::class, PublicationTypeSeeder::class, ServiceSeeder::class]);
        $owner = User::factory()->create(['email' => 'alice-escort-vip@divascuyo.test']);
        $profileId = $owner->modelProfile->id;
        $this->seedAlice();
        $this->seedAlice();
        $this->assertSame('alejandrinamelhem@gmail.com', $owner->fresh()->email);
        $this->assertNull($owner->fresh()->email_verified_at);
        $this->assertSame($profileId, $owner->fresh()->modelProfile->id);
        $this->assertSame(1, User::count());
        \Illuminate\Support\Facades\Notification::assertSentOnDemand(\App\Notifications\AccountInvitation::class);
        \Illuminate\Support\Facades\Notification::assertCount(1);
    }

    public function test_existing_email_account_is_not_merged_with_the_seed_account(): void
    {
        $owner = User::factory()->create(['email' => 'alice-escort-vip@divascuyo.test']);
        $other = User::factory()->create(['email' => 'alejandrinamelhem@gmail.com']);
        try {
            $this->seedAlice();
            $this->fail('Conflicting accounts must not be merged.');
        } catch (\RuntimeException $exception) {
            $this->assertStringContainsString('otra cuenta', $exception->getMessage());
        }
        $this->assertSame('alice-escort-vip@divascuyo.test', $owner->fresh()->email);
        $this->assertSame('alejandrinamelhem@gmail.com', $other->fresh()->email);
    }
}
