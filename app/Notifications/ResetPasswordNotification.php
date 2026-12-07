<?php

namespace App\Notifications;

use App\Models\User;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;

/**
 * Polish password reset e-mail with a link to the SPA (not to a Laravel page).
 * Queued, so POST /auth/forgot-password answers without waiting for SMTP.
 */
class ResetPasswordNotification extends ResetPassword implements ShouldQueue
{
    use Queueable;

    /**
     * @param  User  $notifiable
     */
    public function toMail($notifiable): MailMessage
    {
        $minutes = (int) config('auth.passwords.'.config('auth.defaults.passwords').'.expire');

        return (new MailMessage)
            ->subject('Reset hasła w MENEL')
            ->greeting('Dzień dobry!')
            ->line('Otrzymaliśmy prośbę o zresetowanie hasła do Twojego konta w serwisie MENEL.')
            ->action('Ustaw nowe hasło', $this->resetUrl($notifiable))
            ->line("Link jest ważny przez {$minutes} minut.")
            ->line('Jeśli ta prośba nie pochodzi od Ciebie, zignoruj tę wiadomość – Twoje hasło pozostanie bez zmian.')
            ->salutation('Pozdrawiamy, zespół MENEL');
    }

    /**
     * {FRONTEND_URL}/reset-password?token=...&email=... – the SPA shows the form and calls
     * POST /api/v1/auth/reset-password with these values.
     *
     * @param  User  $notifiable
     */
    protected function resetUrl($notifiable): string
    {
        return config('menel.frontend_url').config('menel.password_reset_path').'?'.http_build_query([
            'token' => $this->token,
            'email' => $notifiable->getEmailForPasswordReset(),
        ]);
    }
}
