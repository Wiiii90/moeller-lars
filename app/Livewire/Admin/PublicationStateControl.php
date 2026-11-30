<?php

namespace App\Livewire\Admin;

use App\Domain\Admin\AdminAuditService;
use App\Domain\Admin\AdminNotifier;
use App\Domain\Publication\PublicationService;
use App\Filament\Pages\Activity;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Throwable;
use Livewire\Component;

final class PublicationStateControl extends Component
{
    public function commitPublication(): void
    {
        $actor = app(AdminAuditService::class)->requireActor();
        $publication = app(PublicationService::class);

        try {
            if (! $publication->hasPendingChanges()) {
                $this->dispatch('publication-state-changed', pending: false);

                return;
            }

            $checkpoint = $publication->commit($actor);
        } catch (Throwable $exception) {
            report($exception);

            $body = 'No changes were published. Your Working changes remain available for review.';
            if ($exception instanceof ValidationException) {
                $messages = array_merge(...array_values($exception->errors()));
                $body = implode(' ', array_slice($messages, 0, 3));
            } elseif (str_starts_with($exception->getMessage(), 'Publication snapshot schema drift detected for ')
                || str_starts_with($exception->getMessage(), 'Image #')
                || str_starts_with($exception->getMessage(), 'Publication snapshots require PostgreSQL')) {
                // Show actionable domain errors, never raw database queries
                // or internal stack traces in artist-facing notifications.
                $body = $exception->getMessage();
            }

            try {
                app(AdminNotifier::class)->notification(
                    user: $actor,
                    sourceId: 'publication-failed:'.Str::uuid(),
                    title: 'Publication failed',
                    body: $body,
                    status: 'danger',
                    context: [
                        'type' => 'publication.failure',
                        'action_url' => Activity::getUrl(),
                        'action_label' => 'Open Activity',
                    ],
                );
            } catch (Throwable $notificationException) {
                report($notificationException);
            }

            $this->dispatch('publication-state-changed', pending: true);

            return;
        }

        try {
            $pending = $publication->hasPendingChanges();
        } catch (Throwable $exception) {
            // A failed post-Commit status refresh is not a failed Commit.
            report($exception);
            $pending = false;
        }
        $this->dispatch('publication-state-changed', pending: $pending);

        if ($checkpoint === null) {
            return;
        }

        try {
            app(AdminNotifier::class)->notification(
                title: 'Website committed',
                status: 'success',
            );
        } catch (Throwable $notificationException) {
            // This notification is not part of publication atomicity.
            report($notificationException);
        }
    }

    public function render(): View
    {
        return view('livewire.admin.publication-state-control');
    }
}
