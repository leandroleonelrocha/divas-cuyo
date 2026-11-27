@php($reviewProfile = auth()->user()?->modelProfile)
@if ($reviewProfile?->review_status === 'rejected')
    <section class="dashboard-panel account-stage" role="alert" aria-label="Perfil rechazado">
        <h2>Tu perfil fue rechazado</h2>
        <p>{{ $reviewProfile->review_rejection_reason ?: 'Este rechazo no tiene un motivo registrado. Contactá a la administración para conocer qué necesitás corregir.' }}</p>
        <p>Tu perfil no está publicado. Revisá tus datos y enviá las correcciones para que la administración vuelva a evaluarlo.</p>
        <div class="profile-review-actions">
            <a class="account-secondary-action" href="{{ route('account.profile.edit') }}">Revisar mis datos</a>
            <form method="POST" action="{{ route('account.profile.resubmit') }}">
                @csrf
                <button class="account-primary-action" type="submit">Enviar nuevamente a revisión</button>
            </form>
        </div>
    </section>
@elseif ($reviewProfile?->review_status === 'pending' && $reviewProfile?->review_rejection_reason)
    <section class="dashboard-panel account-stage" role="status">
        <h2>Tu perfil está nuevamente en revisión</h2>
        <p>La administración debe revisar tus correcciones. Te avisaremos cuando haya una respuesta.</p>
    </section>
@endif
