<?php

namespace App\Filament\Support;

use App\Domain\Admin\AdminAutoPublishPreferences;
use App\Filament\Support\Controls\AdminControl;
use App\Models\User;
use Closure;
use Filament\Facades\Filament;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Utilities\Get;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use RuntimeException;

/**
 * Shared two-option dialog contract for Pages and one Custom Page workspace.
 * Each scope retains independent, per-administrator preferences.
 */
final class PageWorkspaceSettingsDialog
{
    public function __construct(private readonly string $scope = AdminAutoPublishPreferences::PAGES)
    {
        if (! in_array($scope, [AdminAutoPublishPreferences::PAGES, AdminAutoPublishPreferences::CUSTOM_PAGE], true)) {
            throw new InvalidArgumentException('Unsupported Page workspace settings scope.');
        }
    }

    private function deleteField(): string
    {
        return $this->scope === AdminAutoPublishPreferences::PAGES
            ? 'pages_delete_without_confirmation' : 'custom_page_delete_without_confirmation';
    }

    private function publishField(): string
    {
        return $this->scope === AdminAutoPublishPreferences::PAGES
            ? 'pages_auto_publish' : 'auto_publish_new_components';
    }

    /** @return array<string,bool> */
    public function fill(): array
    {
        return [
            $this->deleteField() => (bool) (Filament::auth()->user()?->getAttribute($this->deleteField()) ?? false),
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

        $delete = AdminControl::toggle($deleteField, 'Delete without confirmation')->live();
        $publish = AdminControl::toggle(
            $publishField,
            $this->scope === AdminAutoPublishPreferences::PAGES
                ? 'Auto-publish new pages' : 'Auto-publish new components',
        )->live();

        if ($onUpdated !== null) {
            $delete->afterStateUpdated($onUpdated);
            $publish->afterStateUpdated($onUpdated);
        }

        return [
            Grid::make()
                ->columns(['md' => 2])
                ->schema([$delete, $publish]),
        ];
    }

    /** @param array<string,mixed> $data */
    public function save(array $data): bool
    {
        return DB::transaction(function () use ($data): bool {
            $user = Filament::auth()->user();
            if (! $user instanceof User) {
                throw new RuntimeException('An authenticated administrator is required.');
            }

            $deleteField = $this->deleteField();
            /** @var User $persistedUser */
            $persistedUser = User::query()->whereKey($user->getKey())->lockForUpdate()->firstOrFail();
            $enabled = (bool) ($data[$deleteField] ?? $persistedUser->getAttribute($deleteField));
            $deleteChanged = (bool) $persistedUser->getAttribute($deleteField) !== $enabled;
            if ($deleteChanged) {
                $persistedUser->forceFill([$deleteField => $enabled])->save();
                $user->setAttribute($deleteField, $enabled);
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
