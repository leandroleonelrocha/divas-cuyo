<?php

namespace App\Services;

use App\Enums\ModelNotificationType;
use App\Models\ModelProfile;

class ProfileApprovalFromIdentity
{
    public function sync(ModelProfile $profile, bool $notify = true): bool
    {
        if ($profile->identity_status !== 'approved'
            || $profile->review_status !== 'pending'
            || $profile->review_rejection_reason !== null
            || $profile->user?->profile_completion_status !== AccountEnrollmentState::ACTIVE
            || blank($profile->stage_name) || blank($profile->slug)
            || ! app(ProfileCompletionService::class)->isComplete($profile->user)) {
            return false;
        }

        $profile->forceFill([
            'review_status' => 'approved',
            'reviewed_at' => $profile->identity_reviewed_at ?? now(),
            'reviewed_by' => $profile->identity_reviewed_by,
        ])->save();

        if ($notify) {
            app(ModelNotificationService::class)->record($profile, ModelNotificationType::ProfileApproved);
        }

        return true;
    }
}
