<?php

namespace App\Services;

use App\Models\ModelProfile;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class ModelProfileDetailsService
{
    public function __construct(
        private readonly IdentityDocumentService $identityDocuments,
        private readonly ModelProfileSlugService $slugs,
    ) {}

    /**
     * @param  array<string, mixed>  $data
     */
    public function update(ModelProfile $profile, User $owner, array $data): ModelProfile
    {
        return DB::transaction(function () use ($owner, $data): ModelProfile {
            $lockedProfile = $owner->modelProfile()
                ->lockForUpdate()
                ->firstOrFail();

            $identityDetailsChanged = false;
            if (($data['section'] ?? null) !== 'public') {
                $previousDetails = $lockedProfile->privateDetails;
                $identityDetailsChanged = $previousDetails !== null
                    && (
                        $previousDetails->real_first_name !== $data['real_first_name']
                        || $previousDetails->real_last_name !== $data['real_last_name']
                        || $previousDetails->birth_date?->toDateString() !== $data['birth_date']
                    );

                $lockedProfile->privateDetails()->updateOrCreate([], [
                    'real_first_name' => $data['real_first_name'],
                    'real_last_name' => $data['real_last_name'],
                    'birth_date' => $data['birth_date'],
                    'private_phone' => $data['private_phone'] ?? null,
                ]);

            }

            if (($data['section'] ?? null) !== 'private') {
                $lockedProfile->forceFill([
                    'public_age' => $data['public_age'] ?? null,
                    'show_age' => (bool) $data['show_age'],
                    'nationality' => $data['nationality'],
                    'availability_status' => $data['availability_status']
                        ?? $lockedProfile->availability_status
                        ?? 'available',
                    'schedule_availability' => array_key_exists('schedule_availability', $data)
                        ? $data['schedule_availability']
                        : $lockedProfile->schedule_availability,
                    'gender' => array_key_exists('gender', $data)
                        ? $data['gender']
                        : $lockedProfile->gender,
                    'depilation' => array_key_exists('depilation', $data)
                        ? $data['depilation']
                        : $lockedProfile->depilation,
                    'rate_visibility' => $data['rate_visibility'] ?? $lockedProfile->rate_visibility ?? 'consult',
                    'rate_30min' => array_key_exists('rate_30min', $data)
                        ? $data['rate_30min']
                        : $lockedProfile->rate_30min,
                    'rate_30min_currency' => array_key_exists('rate_30min_currency', $data)
                        ? $data['rate_30min_currency']
                        : $lockedProfile->rate_30min_currency,
                    'rate_60min' => array_key_exists('rate_60min', $data)
                        ? $data['rate_60min']
                        : $lockedProfile->rate_60min,
                    'rate_60min_currency' => array_key_exists('rate_60min_currency', $data)
                        ? $data['rate_60min_currency']
                        : $lockedProfile->rate_60min_currency,
                    'province_id' => array_key_exists('province_id', $data)
                        ? $data['province_id']
                        : $lockedProfile->province_id,
                    'locality_id' => array_key_exists('locality_id', $data)
                        ? $data['locality_id']
                        : $lockedProfile->locality_id,
                    'approximate_location_text' => array_key_exists('approximate_location_text', $data)
                        ? $data['approximate_location_text']
                        : $lockedProfile->approximate_location_text,
                    'approximate_latitude' => array_key_exists('approximate_latitude', $data)
                        ? $data['approximate_latitude']
                        : $lockedProfile->approximate_latitude,
                    'approximate_longitude' => array_key_exists('approximate_longitude', $data)
                        ? $data['approximate_longitude']
                        : $lockedProfile->approximate_longitude,
                ])->save();

                $lockedProfile = $this->slugs->rename($lockedProfile, $data['stage_name']);

            }

            if ($identityDetailsChanged) {
                $this->identityDocuments->resetForProfileDataChange($lockedProfile);
            }

            app(ProfileApprovalFromIdentity::class)->sync($lockedProfile);

            return $lockedProfile->refresh();
        }, 3);
    }
}
