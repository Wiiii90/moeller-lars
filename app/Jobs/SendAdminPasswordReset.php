<?php

namespace App\Jobs;

use App\Models\User;
use App\Notifications\AdminPasswordResetNotification;
use App\Support\AccountEmail;
use Filament\Facades\Filament;
use Illuminate\Auth\Events\PasswordResetLinkSent;
use Illuminate\Contracts\Queue\ShouldBeEncrypted;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Password;
use SensitiveParameter;
use Throwable;

final class SendAdminPasswordReset implements ShouldBeEncrypted, ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    private readonly string $encryptedEmail;

    public function __construct(#[SensitiveParameter] string $email)
    {
        // The background connection serializes a closure before the queue
        // encrypts its job payload. Encrypt the address at this boundary too.
        $this->encryptedEmail = Crypt::encryptString(AccountEmail::normalize($email));
    }

    public function handle(): void
    {
        try {
            // The default development log mailer and the configured failover
            // fallback would persist the reset URL as plaintext. Only allow
            // non-logging transports for authentication mail.
            $mailer = (string) config('mail.default');
            $transport = config('mail.mailers.'.$mailer.'.transport');

            if (! in_array($transport, ['smtp', 'sendmail', 'ses', 'postmark', 'resend', 'roundrobin', 'array'], true)) {
                Log::warning('Administration password reset requires a non-logging mail transport.');

                return;
            }

            $panel = Filament::getPanel('admin');

            Password::broker($panel->getAuthPasswordBroker())->sendResetLink(
                ['email' => Crypt::decryptString($this->encryptedEmail), 'is_admin' => true],
                function (User $user, #[SensitiveParameter] string $token) use ($panel): void {
                    if (! $user->canAccessPanel($panel)) {
                        return;
                    }

                    // The console process derives signed URLs from APP_URL,
                    // not the Host header of the anonymous request.
                    $user->notify(new AdminPasswordResetNotification(
                        $panel->getResetPasswordUrl($token, $user),
                    ));

                    event(new PasswordResetLinkSent($user));
                },
            );
        } catch (Throwable) {
            // Do not log addresses, tokens, mail bodies or transport exceptions.
            Log::warning('Administration password reset delivery failed.');
        }
    }
}
