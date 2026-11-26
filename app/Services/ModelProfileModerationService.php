<?php

namespace App\Services;

use App\Enums\ModelNotificationType;
use App\Models\ModelProfile;
use App\Models\User;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\DB;
use LogicException;

class ModelProfileModerationService
{
    public function approve(ModelProfile $profile, User $reviewer): ModelProfile
    {
        return $this->review($profile, 'approved', $reviewer, ['pending', 'rejected']);
    }

    public function reject(ModelProfile $profile, User $reviewer, ?string $reason = null): ModelProfile
    {
        return $this->review($profile, 'rejected', $reviewer, ['pending', 'approved'], $reason);
    }

    public function resubmit(ModelProfile $profile, User $owner): void
    {
        DB::transaction(function () use ($profile, $owner): void {
            $locked = $this->lockProfile($profile);
            abort_unless($locked->user_id === $owner->id && ! $owner->isAdmin(), 403);
            if ($locked->review_status !== 'rejected') {
                throw \Illuminate\Validation\ValidationException::withMessages([
                    'profile' => 'Sólo podés reenviar un perfil rechazado.',
                ]);
            }
            $locked->forceFill([
                'review_status' => 'pending',
                'is_published' => false,
                // Preserve the rejection until an administrator explicitly approves it.
                'review_rejection_reason' => $locked->review_rejection_reason ?: 'Rechazo anterior sin motivo registrado.',
            ])->save();
        });
    }

    public function publish(ModelProfile $profile): ModelProfile
    {
        return DB::transaction(function () use ($profile): ModelProfile {
            $lockedProfile = $this->lockProfile($profile);

            if ($lockedProfile->identity_status !== 'approved') {
                throw new LogicException('No se puede publicar el perfil hasta que la identidad y el perfil estén aprobados.');
            }

            if ($lockedProfile->review_status !== 'approved' || $lockedProfile->is_published) {
                throw new LogicException('Sólo se puede publicar un perfil aprobado y no publicado.');
            }

            if (! app(PublicationPaymentService::class)->hasCurrentPayment($lockedProfile)) {
                throw new LogicException('No se puede publicar el perfil sin un pago vigente.');
            }

            $lockedProfile->forceFill(['is_published' => true])->save();

            return $profile->refresh();
        });
    }

    public function unpublish(ModelProfile $profile): ModelProfile
    {
        return DB::transaction(function () use ($profile): ModelProfile {
            $lockedProfile = $this->lockProfile($profile);

            if (! $lockedProfile->is_published) {
                throw new LogicException('Sólo se puede despublicar un perfil publicado.');
            }

            $lockedProfile->forceFill(['is_published' => false])->save();

            return $profile->refresh();
        });
    }

    /**
     * @param  array<int, string>  $allowedStatuses
     */
    private function review(ModelProfile $profile, string $status, User $reviewer, array $allowedStatuses, ?string $reason = null): ModelProfile
    {
        return DB::transaction(function () use ($profile, $status, $reviewer, $allowedStatuses, $reason): ModelProfile {
            $lockedProfile = $this->lockProfile($profile);

            if (! in_array($lockedProfile->review_status, $allowedStatuses, true)) {
                throw new LogicException('La transición de revisión solicitada no está permitida.');
            }

            if ($status === 'approved' && $lockedProfile->identity_status !== 'approved') {
                throw new LogicException('No se puede aprobar el perfil hasta que la identidad esté validada.');
            }

            $lockedProfile->forceFill([
                'review_status' => $status,
                'review_rejection_reason' => $status === 'rejected' ? (trim((string) $reason) ?: null) : null,
                'is_published' => $status === 'rejected' ? false : $lockedProfile->is_published,
                'reviewed_at' => now(),
                'reviewed_by' => $reviewer->getKey(),
            ])->save();

            app(ModelNotificationService::class)->record(
                $lockedProfile,
                $status === 'approved' ? ModelNotificationType::ProfileApproved : ModelNotificationType::ProfileRejected,
                $lockedProfile->review_rejection_reason,
            );

            return $profile->refresh();
        });
    }

    private function lockProfile(ModelProfile $profile): ModelProfile
    {
        $lockedProfile = ModelProfile::query()->lockForUpdate()->find($profile->getKey());

        if (! $lockedProfile) {
            throw (new ModelNotFoundException)->setModel(ModelProfile::class, [$profile->getKey()]);
        }

        return $lockedProfile;
    }
}
