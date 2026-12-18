<?php

namespace App\Filament\Support;

use Closure;
use Filament\Notifications\NotificationMailbox;

final class AdminNotificationMailbox extends NotificationMailbox
{
    private ?string $successTitle = null;

    private bool $capturedSuccess = false;

    /**
     * Intercept only the named success emitted by this native action.
     * Other notifications keep Filament's ordinary scoped mailbox lifecycle.
     */
    public function captureSuccess(string $title, Closure $action): bool
    {
        $previousTitle = $this->successTitle;
        $previousCapture = $this->capturedSuccess;
        $this->successTitle = $title;
        $this->capturedSuccess = false;

        try {
            $action();

            return $this->capturedSuccess;
        } finally {
            $this->successTitle = $previousTitle;
            $this->capturedSuccess = $previousCapture;
        }
    }

    /** @param array<string, mixed> $notification */
    public function push(array $notification): void
    {
        if ($this->successTitle !== null
            && ($notification['status'] ?? null) === 'success'
            && ($notification['title'] ?? null) === $this->successTitle) {
            $this->capturedSuccess = true;

            return;
        }

        parent::push($notification);
    }
}
