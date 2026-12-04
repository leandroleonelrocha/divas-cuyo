<?php

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class AccountInvitation extends Notification implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;
    public int $backoff = 60;

    public function __construct(public readonly string $token, public readonly string $name)
    {
        $this->afterCommit();
    }

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->view(['html' => 'emails.account', 'text' => 'emails.account-text'], [
                'heading' => 'Activá el acceso a tu perfil',
                'preheader' => 'Elegí tu contraseña y confirmá tu correo en un solo paso.',
            ])
            ->subject('Tu acceso a Divas Cuyo')
            ->greeting('Hola '.mb_convert_case($this->name, MB_CASE_TITLE, 'UTF-8'))
            ->line('Tu perfil ya está cargado. Usá este enlace para elegir tu contraseña y confirmar tu correo electrónico.')
            ->action('Activar mi cuenta', route('account.invitation.show', ['token' => $this->token]))
            ->line('El enlace vence en 48 horas y se puede utilizar una sola vez.')
            ->line('Si no reconocés este perfil, ignorá este mensaje.');
    }
}
