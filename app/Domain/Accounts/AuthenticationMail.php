<?php

namespace App\Domain\Accounts;

final class AuthenticationMail
{
    /** Authentication messages must never reach a log or an unsafe fallback. */
    public static function hasSafeTransport(?string $mailer = null, array $visited = []): bool
    {
        $mailer ??= (string) config('mail.default');
        if (in_array($mailer, $visited, true)) {
            return false;
        }

        $configuration = config('mail.mailers.'.$mailer);
        $transport = $configuration['transport'] ?? null;
        if ($transport === 'roundrobin') {
            $children = $configuration['mailers'] ?? [];
            if (! is_array($children) || $children === []) {
                return false;
            }
            foreach ($children as $child) {
                if (! is_string($child) || ! self::hasSafeTransport($child, [...$visited, $mailer])) {
                    return false;
                }
            }

            return true;
        }

        return in_array($transport, ['smtp', 'sendmail', 'ses', 'postmark', 'resend', 'array'], true);
    }
}
