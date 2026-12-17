<?php

namespace App\Filament\Support;

use App\Domain\Admin\AdminAutoPublishPreferences;
use App\Domain\Admin\GalleryDeletionPreferences;
use App\Filament\Support\Controls\AdminControl;
use App\Filament\Support\Controls\AdminPanelControl;
use App\Models\User;
use Closure;
use Filament\Facades\Filament;
use Filament\Schemas\Components\Utilities\Get;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use RuntimeException;

/**
 * Shared personal convenience panel for Pages and their editorial workspaces.
 * Each scope retains independent, per-administrator preferences.
 */
final class PageWorkspaceSettingsDialog
{
    /** @var AdminAutoPublishPreferences::PAGES|AdminAutoPublishPreferences::CUSTOM_PAGE|AdminAutoPublishPreferences::GALLERY|AdminAutoPublishPreferences::JOURNAL */
    private readonly string $scope;

    public function __construct(string $scope = AdminAutoPublishPreferences::PAGES)
    {
        if (! in_array($scope, [AdminAutoPublishPreferences::PAGES, AdminAutoPublishPreferences::CUSTOM_PAGE, AdminAutoPublishPreferences::GALLERY, AdminAutoPublishPreferences::JOURNAL], true)) {
            throw new InvalidArgumentException('Unsupported Page workspace settings scope.');
        }

        $this->scope = $scope;
    }

    private function deleteField(): string
    {
        return $this->scope.'_delete_without_confirmation';
    }

    private function publishField(): string
    {
        return $this->scope === AdminAutoPublishPreferences::CUSTOM_PAGE
            ? 'auto_publish_new_components' : $this->scope.'_auto_publish';
    }

    public function deleteWithoutConfirmation(): bool
    {
        return $this->scope === AdminAutoPublishPreferences::GALLERY
            ? app(GalleryDeletionPreferences::class)->enabled()
            : (bool) (Filament::auth()->user()?->getAttribute($this->deleteField()) ?? false);
    }

    /** @return array<string,bool> */
    public function fill(): array
    {
        return [
            $this->deleteField() => $this->deleteWithoutConfirmation(),
            $this->publishField() => app(AdminAutoPublishPreferences::class)->enabled($this->scope),
        ];
    }

    /** @return list<mixed> */
    public function schema(?Closure $persistOnToggle = null): array
    {
        $deleteField = $this->deleteField();
        $publishField = $this->publishField();
        $onUpdated = $persistOnToggle === null ? null
            : static function (Get $get) use ($persistOnToggle, $deleteField, $publishField): void {
                $persistOnToggle([
                    $deleteField => $get($deleteField),
                    $publishField => $get($publishField),
                ]);
            };

        [$deleteHelp, $publishLabel, $publishHelp] = match ($this->scope) {
            AdminAutoPublishPreferences::PAGES => [
                'Skips confirmation for independent pages. Deleting a page with dependent pages still requires review.',
                'Auto-publish new pages',
                'Publish newly created eligible pages to Working automatically. The separate Publication Commit is unchanged.',
            ],
            AdminAutoPublishPreferences::CUSTOM_PAGE => [
                'Skips confirmation for independent components. Dependent content still requires review.',
                'Auto-publish new components',
                'Publish newly created eligible components to Working automatically. The separate Publication Commit is unchanged.',
            ],
            AdminAutoPublishPreferences::GALLERY => [
                'Skips the dialog when deleting one Artwork. The original Storage file is kept. Bulk deletion and file removal still require review.',
                'Auto-publish submitted Artworks',
                'When Submit is clicked, publish each Artwork that meets publication requirements. Unfinished Artworks remain drafts. Uploading files alone never publishes them.',
            ],
            AdminAutoPublishPreferences::JOURNAL => [
                'Skips confirmation for selected Journal entries. Only the entries and their own media links are removed; original files and other content remain. Deletion affecting independent content still requires review.',
                'Auto-publish new entries',
                'Publish new Blog posts and Exhibitions to Working on creation when publication requirements are met. Unfinished entries remain drafts. Explicit Blog schedules take precedence. The separate Publication Commit is unchanged.',
            ],
        };

        $delete = AdminControl::checkbox($deleteField)
            ->label(AdminHelp::label('Delete without confirmation', 'Deletion convenience', $deleteHelp))
            ->live();
        $publish = AdminControl::checkbox($publishField)
            ->label(AdminHelp::label($publishLabel, 'Automatic publication', $publishHelp))
            ->live();

        if ($onUpdated !== null) {
            $delete->afterStateUpdated($onUpdated);
            $publish->afterStateUpdated($onUpdated);
        }

        return [
            AdminPanelControl::settings('Convenience Settings', [$delete, $publish]),
        ];
    }

    /** @param array<string,mixed> $data */
    public function save(array $data): bool
    {
        return DB::transaction(function () use ($data): bool {
            $user = Filament::auth()->user();
            if (! $user instanceof User || ! (bool) $user->getAttribute('is_admin')) {
                throw new RuntimeException('An authenticated administrator is required.');
            }

            $deleteField = $this->deleteField();
            /** @var User $persistedUser */
            $persistedUser = User::query()->whereKey($user->getKey())->lockForUpdate()->firstOrFail();
            $enabled = (bool) ($data[$deleteField] ?? $persistedUser->getAttribute($deleteField));
            if ($this->scope === AdminAutoPublishPreferences::GALLERY) {
                $deleteChanged = app(GalleryDeletionPreferences::class)->update($enabled);
            } else {
                $deleteChanged = (bool) $persistedUser->getAttribute($deleteField) !== $enabled;
                if ($deleteChanged) {
                    $persistedUser->forceFill([$deleteField => $enabled])->save();
                    $user->setAttribute($deleteField, $enabled);
                }
            }

            $publishField = $this->publishField();
            $preferences = app(AdminAutoPublishPreferences::class);
            $publishChanged = $preferences->update(
                $this->scope,
                (bool) ($data[$publishField] ?? $preferences->enabled($this->scope)),
            );

            return $deleteChanged || $publishChanged;
        });
    }
}
