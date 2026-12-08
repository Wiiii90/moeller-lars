<?php

namespace App\Providers;

use App\Database\PublicationPostgresGrammar;
use App\Domain\Admin\AdminMutationSnapshotBuffer;
use App\Domain\Admin\AdminUndoContext;
use App\Domain\Content\PublicSiteContext;
use App\Domain\Media\MediaCapacityService;
use App\Domain\Publication\PublicationReadContext;
use App\Models\User;
use App\Support\AdminPasswordPolicy;
use App\Support\LocalPreviewDatabaseGuard;
use Filament\Actions\Action as FilamentAction;
use Filament\Forms\Components\Field;
use Filament\Forms\Components\TextInput\Actions\HidePasswordAction;
use Filament\Forms\Components\TextInput\Actions\ShowPasswordAction;
use Filament\Tables\Columns\Column as FilamentColumn;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Console\Events\CommandStarting;
use Illuminate\Database\Connection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\PostgresConnection;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\View;
use Illuminate\Support\Facades\Vite;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;
use Symfony\Component\HtmlSanitizer\HtmlSanitizerConfig;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->scoped(
            PublicationReadContext::class,
            static fn (): PublicationReadContext => new PublicationReadContext,
        );
        $this->app->scoped(
            AdminMutationSnapshotBuffer::class,
            static fn (): AdminMutationSnapshotBuffer => new AdminMutationSnapshotBuffer,
        );
        $this->app->scoped(
            AdminUndoContext::class,
            static fn (): AdminUndoContext => new AdminUndoContext,
        );

        Connection::resolverFor('pgsql', static function ($pdo, $database, $prefix, array $config): PostgresConnection {
            $connection = new PostgresConnection($pdo, $database, $prefix, $config);
            $connection->setQueryGrammar(new PublicationPostgresGrammar($connection));

            return $connection;
        });
    }

    public function boot(): void
    {
        $this->app->extend(
            HtmlSanitizerConfig::class,
            static fn (HtmlSanitizerConfig $config): HtmlSanitizerConfig => $config->allowAttribute(
                'data-artist-line-spacing',
                ['p', 'h1', 'h2', 'h3', 'h4', 'h5', 'h6'],
            ),
        );

        // Resolve labels at render time, after the authenticated request's
        // language has been selected. English remains the source language.
        Field::configureUsing(static fn (Field $field): Field => $field->translateLabel());
        FilamentAction::configureUsing(static fn (FilamentAction $action): FilamentAction => $action->translateLabel());

        // Password visibility is a shared field action, including vendor-owned
        // authentication and account fields. Keep its behavior native.
        ShowPasswordAction::configureUsing(static fn (ShowPasswordAction $action): ShowPasswordAction => $action
            ->extraAttributes(['class' => 'admin-icon-action'], merge: true));
        HidePasswordAction::configureUsing(static fn (HidePasswordAction $action): HidePasswordAction => $action
            ->extraAttributes(['class' => 'admin-icon-action'], merge: true));
        FilamentColumn::configureUsing(static fn (FilamentColumn $column): FilamentColumn => $column->translateLabel());

        // Keep Livewire's temporary-upload ceiling aligned with the actual
        // configured site allowance. Capacity admission itself remains in
        // MediaCapacityService and fails closed if the quota is unavailable.
        $uploadQuota = app(MediaCapacityService::class)->configuredQuotaBytes();
        if ($uploadQuota !== null) {
            config()->set(
                'livewire.temporary_file_upload.rules',
                'file|max:'.(int) ceil($uploadQuota / 1024),
            );
        }
        // The transfer timeout is not a client polling timer.
        config()->set('livewire.temporary_file_upload.max_upload_time', 10);

        // Livewire's data-navigate-track detects changes in ?id=, not in the
        // Vite hashed file basename. Give the EXISTING Laravel/Vite tags one
        // manifest revision shared by CSS and JS so a built-image change
        // forces a real page reload instead of mixing an old SPA module
        // with new HTML/CSS. Hot Vite and missing manifests stay native.
        if (! Vite::isRunningHot() && ($revision = Vite::manifestHash()) !== null) {
            Vite::createAssetPathsUsing(static function (string $path, ?bool $secure) use ($revision): string {
                $url = asset($path, $secure);

                return str_starts_with(ltrim($path, '/'), 'build/')
                    && (str_ends_with($path, '.js') || str_ends_with($path, '.css'))
                        ? $url.'?id='.$revision
                        : $url;
            });
        }

        // Keep all contact limits at the existing HTTP boundary. A shared
        // cache makes the hourly ceiling effective across independent IPs.
        // Hash valid sender addresses to avoid storing personal data in
        // cache keys. Bad/oversized addresses still hit IP + global limits
        // and are subsequently rejected by the existing form validation.
        RateLimiter::for('public-contact', static function (Request $request): array {
            $limits = [
                Limit::perMinute(5)->by('public-contact:ip:'.($request->ip() ?? 'unknown')),
                Limit::perHour(60)->by('public-contact:site'),
            ];

            $email = $request->input('email');
            if (is_string($email) && strlen($email) <= 320
                && filter_var(trim($email), FILTER_VALIDATE_EMAIL) !== false) {
                $sender = strtolower(trim($email));
                $limits[] = Limit::perHour(6)->by('public-contact:sender:'.hash_hmac(
                    'sha256', $sender, (string) config('app.key'),
                ));
            }

            return $limits;
        });

        Password::defaults(fn (): Password => AdminPasswordPolicy::rule());

        Gate::define('viewPulse', static fn (User $user): bool => (bool) $user->getAttribute('is_admin'));

        Event::listen('eloquent.updating: *', static function (string $eventName, array $payload): void {
            $model = $payload[0] ?? null;
            if ($model instanceof Model) {
                app(AdminMutationSnapshotBuffer::class)->begin($model);
            }
        });
        Event::listen('eloquent.updated: *', static function (string $eventName, array $payload): void {
            $model = $payload[0] ?? null;
            if ($model instanceof Model) {
                app(AdminMutationSnapshotBuffer::class)->finish($model);
            }
        });
        Event::listen('eloquent.created: *', static function (string $eventName, array $payload): void {
            $model = $payload[0] ?? null;
            if ($model instanceof Model) {
                app(AdminMutationSnapshotBuffer::class)->created($model);
            }
        });
        Event::listen('eloquent.deleting: *', static function (string $eventName, array $payload): void {
            $model = $payload[0] ?? null;
            if ($model instanceof Model) {
                app(AdminMutationSnapshotBuffer::class)->beginDelete($model);
            }
        });
        Event::listen('eloquent.deleted: *', static function (string $eventName, array $payload): void {
            $model = $payload[0] ?? null;
            if ($model instanceof Model) {
                app(AdminMutationSnapshotBuffer::class)->finishDelete($model);
            }
        });

        Event::listen(CommandStarting::class, function (CommandStarting $event): void {
            if (in_array($event->command, [
                'db:wipe',
                'migrate:fresh',
                'migrate:refresh',
                'migrate:reset',
                'migrate:rollback',
            ], true)) {
                LocalPreviewDatabaseGuard::assertDestructiveCommandIsAllowed();
            }
        });

        View::composer('layouts.app', function ($view): void {
            $view->with(app(PublicSiteContext::class)->layoutData());
        });
    }
}
