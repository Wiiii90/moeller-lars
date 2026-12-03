<?php

namespace App\Filament\Pages;

use App\Domain\Admin\AdminNotifier;
use App\Domain\Admin\DashboardFeed;
use App\Domain\Admin\DashboardFeedPins;
use App\Domain\Admin\DashboardNotificationRetention;
use App\Filament\Support\AdminIcon;
use App\Filament\Support\AdminRowAction;
use App\Filament\Support\Controls\AdminControl;
use App\Filament\Support\Controls\AdminPanelControl;
use App\Filament\Support\DashboardOverview;
use App\Filament\Support\Dialogs\AdminDialog;
use App\Filament\Support\Dialogs\AdminDialogSize;
use App\Models\User;
use Filament\Actions\Action;
use Filament\Facades\Filament;
use Filament\Forms\Components\Select;
use Filament\Pages\Page;
use Filament\Schemas\Components\Utilities\Get;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\DB;
use Livewire\Attributes\Session;

final class Dashboard extends Page
{
    private const PAGE_SIZES = [25, 50, 100];

    private const DEFAULT_PAGE_SIZE = 50;

    private const NOTIFICATION_FILTERS = [
        'all' => 'All notifications',
        'success' => 'Successful',
        'info' => 'Information',
        'warning' => 'Warnings',
        'danger' => 'Errors',
    ];

    protected static string|\BackedEnum|null $navigationIcon = AdminIcon::Dashboard;

    protected static ?string $navigationLabel = 'Dashboard';

    protected static ?string $title = 'Dashboard';

    public function getTitle(): string
    {
        return __('Dashboard');
    }

    protected static string|\UnitEnum|null $navigationGroup = null;

    protected static ?int $navigationSort = -100;

    protected static ?string $slug = '';

    protected string $view = 'filament.pages.dashboard';

    public string $feedSearch = '';

    #[Session]
    public string $feedType = 'all';

    public int $feedPage = 1;

    #[Session]
    public int $feedPageSize = self::DEFAULT_PAGE_SIZE;

    public string $notificationFilter = 'all';

    /** @var list<string> */
    public array $selectedFeedKeys = [];

    /** @var array<string, array<string, mixed>> */
    private array $feedEntryCache = [];

    public static function canAccess(): bool
    {
        $user = Filament::auth()->user();

        return $user instanceof User && $user->canAccessPanel(Filament::getCurrentPanel());
    }

    public function mount(): void
    {
        $this->feedType = array_key_exists($this->feedType, DashboardFeed::types()) ? $this->feedType : 'all';
        $this->feedPageSize = in_array($this->feedPageSize, self::PAGE_SIZES, true)
            ? $this->feedPageSize
            : self::DEFAULT_PAGE_SIZE;
        $filter = auth()->user()?->getAttribute('dashboard_notification_filter');
        $this->notificationFilter = is_string($filter) && array_key_exists($filter, self::NOTIFICATION_FILTERS)
            ? $filter
            : 'all';
    }

    public function updatedFeedSearch(): void
    {
        $this->refreshFeedFromFirstPage();
    }

    public function updatedFeedType(): void
    {
        if (! array_key_exists($this->feedType, DashboardFeed::types())) {
            $this->feedType = 'all';
        }

        $this->refreshFeedFromFirstPage();
    }

    public function updatedFeedPageSize(mixed $value): void
    {
        $size = is_numeric($value) ? (int) $value : self::DEFAULT_PAGE_SIZE;
        $this->feedPageSize = in_array($size, self::PAGE_SIZES, true) ? $size : self::DEFAULT_PAGE_SIZE;
        $this->refreshFeedFromFirstPage();
    }

    public function updatedNotificationFilter(): void
    {
        if (! array_key_exists($this->notificationFilter, self::NOTIFICATION_FILTERS)) {
            $this->notificationFilter = 'all';
        }

        $user = auth()->user();
        if ($user instanceof User) {
            $user->forceFill(['dashboard_notification_filter' => $this->notificationFilter])->save();
        }

        $this->refreshFeedFromFirstPage();
    }

    public function resetFeed(): void
    {
        $this->feedSearch = '';
        $this->feedType = 'all';
        $this->refreshFeedFromFirstPage();
    }

    public function previousFeedPage(): void
    {
        if ($this->feedPage > 1) {
            $this->feedPage--;
            $this->selectedFeedKeys = [];
        }
    }

    public function nextFeedPage(): void
    {
        $pages = $this->feedPagination()['pages'];
        if ($this->feedPage < $pages) {
            $this->feedPage++;
            $this->selectedFeedKeys = [];
        }
    }

    public function openFeedEntry(string $key): void
    {
        $entry = app(DashboardFeed::class)->openEntry($key);
        abort_unless(is_array($entry), 404);
        $this->feedEntryCache[$key] = $entry;

        $this->mountAction('feedEntry', ['key' => $key]);
    }

    public function openRelatedFeedEntry(string $key): void
    {
        $entry = app(DashboardFeed::class)->openEntry($key);
        abort_unless(is_array($entry) && ($entry['type'] ?? null) === 'changelog', 404);

        $this->feedEntryCache[$key] = $entry;
        $this->replaceMountedAction('feedEntry', ['key' => $key]);
    }

    /**
     * A group is only a view over individual Notifications. The client sends
     * the leader key; the server resolves its current members.
     */
    public function openNotificationGroup(string $key): void
    {
        $entries = $this->notificationGroupEntries($key);
        if ($entries === []) {
            return;
        }

        DB::transaction(function () use ($entries): void {
            foreach ($entries as $entry) {
                app(DashboardFeed::class)->openEntry((string) $entry['key']);
            }
        });

        $this->mountAction('feedGroup', ['key' => $key]);
    }

    public function pinNotificationGroup(string $key): void
    {
        $entries = $this->notificationGroupEntries($key);
        if ($entries !== []) {
            app(DashboardFeedPins::class)->pinMany(array_column($entries, 'key'));
        }
    }

    public function toggleNotificationGroupRead(string $key): void
    {
        $entries = $this->notificationGroupEntries($key);
        if ($entries === []) {
            return;
        }

        $markRead = collect($entries)->contains(
            static fn (array $entry): bool => str_starts_with((string) $entry['status'], 'Unread'),
        );

        DB::transaction(function () use ($entries, $markRead): void {
            $feed = app(DashboardFeed::class);
            foreach ($entries as $entry) {
                if ($markRead) {
                    $feed->openEntry((string) $entry['key']);
                } else {
                    $feed->markNotificationUnread((int) $entry['notification_id']);
                }
            }
        });
    }

    public function deleteNotificationGroup(string $key): void
    {
        $entries = $this->notificationGroupEntries($key);
        if ($entries === []) {
            return;
        }

        $actualKeys = array_values(array_unique(array_column($entries, 'key')));
        DB::transaction(function () use ($entries, $actualKeys): void {
            app(DashboardFeedPins::class)->unpinMany($actualKeys);
            $feed = app(DashboardFeed::class);
            foreach ($entries as $entry) {
                $feed->deleteNotification((int) $entry['notification_id']);
            }
        });

        $this->selectedFeedKeys = array_values(array_diff($this->selectedFeedKeys, $actualKeys));
        $this->feedPage = $this->feedPagination()['page'];
    }

    public function toggleFeedPin(string $key): void
    {
        app(DashboardFeedPins::class)->toggle($key);
    }

    public function reorderPinnedFeed(mixed $key, int $position): void
    {
        if (! is_string($key) || $key === '') {
            return;
        }

        app(DashboardFeedPins::class)->move($key, $position);
    }

    public function bulkPin(): void
    {
        app(DashboardFeedPins::class)->pinMany($this->validSelectedKeys());
        $this->selectedFeedKeys = [];
    }

    public function bulkUnpin(): void
    {
        app(DashboardFeedPins::class)->unpinMany($this->validSelectedKeys());
        $this->selectedFeedKeys = [];
    }

    public function markFeedRead(string $key): void
    {
        if ($this->readableFeedEntry($key) !== null) {
            app(DashboardFeed::class)->openEntry($key);
        }
    }

    public function markFeedUnread(string $key): void
    {
        $entry = $this->readableFeedEntry($key);
        if ($entry === null) {
            return;
        }

        $feed = app(DashboardFeed::class);
        if (in_array($entry['type'], ['announcement', 'changelog'], true)) {
            $feed->markReleaseUnread($key);
        } elseif (is_int($entry['contact_id'] ?? null)) {
            $feed->markContactUnread($entry['contact_id']);
        } elseif (is_int($entry['notification_id'] ?? null)) {
            $feed->markNotificationUnread($entry['notification_id']);
        }
    }

    public function deleteFeedEntry(string $key): void
    {
        $entry = $this->mutableFeedEntry($key);
        if ($entry === null) {
            return;
        }

        DB::transaction(fn () => $this->deleteProjectedFeedEntry($entry));
        $this->selectedFeedKeys = array_values(array_diff($this->selectedFeedKeys, [$key]));
        $this->feedPage = $this->feedPagination()['page'];
    }

    public function toggleSelectAll(): void
    {
        $keys = $this->currentSelectableFeedKeys();
        if ($keys === []) {
            $this->selectedFeedKeys = [];

            return;
        }

        $this->toggleFeedSelectionKeys($keys);
    }

    /** @param list<string> $keys */
    public function toggleNotificationGroupSelection(array $keys): void
    {
        $this->toggleFeedSelectionKeys(array_values(array_intersect(
            $this->currentSelectableFeedKeys(),
            $keys,
        )));
    }

    /** @param list<string> $keys */
    private function toggleFeedSelectionKeys(array $keys): void
    {
        if ($keys === []) {
            return;
        }

        $selected = array_intersect($keys, $this->selectedFeedKeys);
        $this->selectedFeedKeys = count($selected) === count($keys)
            ? array_values(array_diff($this->selectedFeedKeys, $keys))
            : array_values(array_unique([...$this->selectedFeedKeys, ...$keys]));
    }

    public function bulkMarkRead(): void
    {
        if (! $this->selectionAllReadable()) {
            return;
        }

        DB::transaction(function (): void {
            foreach ($this->selectedFeedKeys as $key) {
                app(DashboardFeed::class)->openEntry($key);
            }
        });

        $this->selectedFeedKeys = [];
    }

    public function bulkMarkUnread(): void
    {
        if (! $this->selectionAllReadable()) {
            return;
        }

        DB::transaction(function (): void {
            foreach ($this->selectedFeedKeys as $key) {
                $this->markFeedUnread($key);
            }
        });

        $this->selectedFeedKeys = [];
    }

    public function bulkDelete(): void
    {
        if (! $this->selectionAllMutable()) {
            return;
        }

        DB::transaction(function (): void {
            foreach ($this->validSelectedKeys() as $key) {
                $entry = $this->mutableFeedEntry($key);
                if ($entry !== null) {
                    $this->deleteProjectedFeedEntry($entry);
                }
            }
        });

        $this->selectedFeedKeys = [];
        $this->feedPage = $this->feedPagination()['page'];
    }

    public function markContactUnread(int $contactMessageId): void
    {
        // Inbox read state uses the same silent owner as row and bulk actions.
        $this->markFeedUnread('contact:'.$contactMessageId);
    }

    public function deleteContactMessage(int $contactMessageId): void
    {
        $key = 'contact:'.$contactMessageId;
        if ($this->mutableFeedEntry($key) === null) {
            return;
        }
        $this->deleteFeedEntry($key);

        app(AdminNotifier::class)->notification(
            title: 'Contact message deleted',
            status: 'success',
        );
    }

    public function markNotificationUnread(int $notificationId): void
    {
        app(DashboardFeed::class)->markNotificationUnread($notificationId);
    }

    public function deleteNotification(int $notificationId): void
    {
        $this->deleteFeedEntry('notification:'.$notificationId);
    }

    public function dashboardSettingsAction(): Action
    {
        $persist = function (array $data): void {
            $user = auth()->user();
            if (! $user instanceof User) {
                return;
            }

            $filter = $data['notification_filter'] ?? 'all';
            $this->notificationFilter = is_string($filter) && array_key_exists($filter, self::NOTIFICATION_FILTERS)
                ? $filter
                : 'all';
            $retention = app(DashboardNotificationRetention::class)->normalize($data['notification_retention'] ?? 10);

            $changed = DB::transaction(function () use ($user, $retention, $data): bool {
                $user->forceFill([
                    'dashboard_notification_filter' => $this->notificationFilter,
                    'dashboard_notification_retention' => $retention,
                    'dashboard_delete_without_confirmation' => (bool) ($data['delete_without_confirmation'] ?? false),
                ]);
                if (! $user->isDirty()) {
                    return false;
                }

                $user->save();
                app(DashboardNotificationRetention::class)->pruneFor($user);

                return true;
            });

            $this->refreshFeedFromFirstPage();
            if ($changed) {
                app(AdminNotifier::class)->notification(title: 'Dashboard settings saved', status: 'success');
            }
        };

        return AdminDialog::edit(
            Action::make('dashboardSettings')
                ->label('Settings')
                ->modalHeading(__('Dashboard settings'))
                ->fillForm(function (): array {
                    $user = auth()->user();

                    return [
                        'notification_filter' => $this->notificationFilter,
                        'notification_retention' => app(DashboardNotificationRetention::class)->limitFor($user instanceof User ? $user : 0),
                        'delete_without_confirmation' => (bool) $user?->getAttribute('dashboard_delete_without_confirmation'),
                    ];
                })
                ->schema([
                    Select::make('notification_filter')
                        ->label('Notification history')
                        ->options(self::NOTIFICATION_FILTERS)
                        ->required(),
                    Select::make('notification_retention')
                        ->label('Keep notification history')
                        ->options(DashboardNotificationRetention::options())
                        ->required(),
                    AdminPanelControl::settings('Convenience Settings', [
                        AdminControl::checkbox('delete_without_confirmation', 'Delete without confirmation')
                            ->live()
                            ->afterStateUpdated(static function (Get $get) use ($persist): void {
                                $persist([
                                    'notification_filter' => $get('notification_filter'),
                                    'notification_retention' => $get('notification_retention'),
                                    'delete_without_confirmation' => $get('delete_without_confirmation'),
                                ]);
                            }),
                    ], columns: 1),
                ])
                ->action($persist),
            AdminDialogSize::Small,
        );
    }

    public function deleteFeedEntryAction(): Action
    {
        return $this->confirmationAction(
            Action::make('deleteFeedEntry')
                ->label('Delete')
                ->color('danger')
                ->action(function (array $arguments): void {
                    $this->deleteFeedEntry((string) ($arguments['key'] ?? ''));
                }),
            'Delete message?',
        );
    }

    public function deleteSelectedAction(): Action
    {
        return $this->confirmationAction(
            Action::make('deleteSelected')
                ->label('Delete selected')
                ->color('danger')
                ->action(function (): void {
                    $this->bulkDelete();
                }),
            'Delete messages?',
        );
    }

    public function deleteNotificationGroupAction(): Action
    {
        return $this->confirmationAction(
            Action::make('deleteNotificationGroup')
                ->label('Delete group')
                ->color('danger')
                ->action(function (array $arguments): void {
                    $this->deleteNotificationGroup((string) ($arguments['key'] ?? ''));
                }),
            'Delete grouped messages?',
        );
    }

    public function feedGroupAction(): Action
    {
        return AdminDialog::viewer(
            Action::make('feedGroup')
                ->label('Open group')
                ->modalHeading(function (array $arguments): string {
                    $entries = $this->notificationGroupEntries((string) ($arguments['key'] ?? ''));
                    abort_if($entries === [], 404);

                    return (string) ($entries[0]['notification_group_title'] ?? $entries[0]['title']);
                })
                ->modalContent(function (array $arguments): View {
                    $entries = $this->notificationGroupEntries((string) ($arguments['key'] ?? ''));
                    abort_if($entries === [], 404);

                    return view('filament.pages.partials.dashboard-feed-dialog', ['groupEntries' => $entries]);
                }),
            AdminDialogSize::Large,
        );
    }

    public function feedEntryAction(): Action
    {
        return AdminDialog::viewer(
            Action::make('feedEntry')
                ->label('Open')
                ->modalHeading(fn (array $arguments): string => (string) $this->feedEntry($arguments)['title'])
                ->modalContent(function (array $arguments): View {
                    $entry = $this->feedEntry($arguments);
                    if (is_int($entry['notification_id'] ?? null) && ($entry['activity_summary'] ?? false)) {
                        $entry['activity_changes'] = app(DashboardFeed::class)->linkedActivityDetails($entry['notification_id']);
                    }

                    return view('filament.pages.partials.dashboard-feed-dialog', ['entry' => $entry]);
                })
                ->extraModalFooterActions(fn (array $arguments): array => $this->feedEntryHeaderActions($arguments)),
            AdminDialogSize::Large,
        );
    }

    /** @return array<string, mixed> */
    protected function getViewData(): array
    {
        $overview = app(DashboardOverview::class)->snapshot();
        $pagination = $this->feedPagination();

        $this->feedPage = $pagination['page'];
        $this->feedPageSize = $pagination['per_page'];
        $items = $this->feedViewItems($pagination);

        return [
            ...$overview,
            'feed' => $items,
            'regularFeedGroups' => $this->notificationGroups($items),
            'feedTypes' => DashboardFeed::types(),
            'feedPagination' => $pagination,
            'notificationFilters' => self::NOTIFICATION_FILTERS,
            'selectionCapabilities' => $this->selectionCapabilities(),
            'deleteWithoutConfirmation' => $this->deleteWithoutConfirmation(),
        ];
    }

    private function refreshFeedFromFirstPage(): void
    {
        $this->feedPage = 1;
        $this->selectedFeedKeys = [];
    }

    /** @return array{items:list<array<string,mixed>>,page:int,per_page:int,total:int,pages:int,start:int,end:int} */
    private function feedPagination(): array
    {
        return app(DashboardFeed::class)->paginate(
            $this->feedSearch,
            $this->feedType,
            $this->feedPage,
            $this->feedPageSize,
        );
    }

    /**
     * @param  array{items:list<array<string,mixed>>,page:int,per_page:int,total:int,pages:int,start:int,end:int}  $pagination
     * @return list<array<string,mixed>>
     */
    private function feedViewItems(array $pagination): array
    {
        $pinned = app(DashboardFeedPins::class)->entries(
            $this->feedSearch,
            $this->feedType,
            $this->notificationFilter,
        );
        $pinnedKeys = collect($pinned)
            ->pluck('key')
            ->map(static fn (mixed $key): string => (string) $key)
            ->all();

        $priority = array_map(static function (array $item): array {
            $item['feed_position'] = null;

            return $item;
        }, $pinned);

        $chronological = [];
        foreach ($pagination['items'] as $index => $item) {
            if (in_array((string) $item['key'], $pinnedKeys, true)) {
                continue;
            }

            $item['pinned'] = false;
            $item['pin_position'] = null;
            $item['feed_position'] = $pagination['start'] + $index;
            $chronological[] = $item;
        }

        return [...$priority, ...$chronological];
    }

    /**
     * @param  list<array<string,mixed>>  $items
     * @return list<array{key:string,items:list<array<string,mixed>>}>
     */
    private function notificationGroups(array $items): array
    {
        return app(DashboardFeed::class)->groupConsecutiveNotifications(array_values(array_filter(
            $items,
            static fn (array $item): bool => ! ($item['pinned'] ?? false),
        )));
    }

    /**
     * Resolve group membership from the current view rather than accepting
     * a client-side array that could be stale or contain unrelated IDs.
     *
     * @return list<array<string,mixed>>
     */
    private function notificationGroupEntries(string $key): array
    {
        if (preg_match('/^notification:[1-9][0-9]*$/D', $key) !== 1) {
            return [];
        }

        foreach ($this->notificationGroups($this->feedViewItems($this->feedPagination())) as $group) {
            if ($group['key'] !== $key || count($group['items']) < 2) {
                continue;
            }

            $members = $group['items'];

            return collect($members)->every(
                static fn (array $entry): bool => is_int($entry['notification_id'] ?? null),
            ) ? $members : [];
        }

        return [];
    }

    /** @return list<string> */
    private function currentSelectableFeedKeys(): array
    {
        return collect($this->feedViewItems($this->feedPagination()))
            ->pluck('key')
            ->filter(static fn (mixed $key): bool => is_string($key) && $key !== '')
            ->values()
            ->all();
    }

    /** @return list<string> */
    private function validSelectedKeys(): array
    {
        $feed = app(DashboardFeed::class);

        return collect($this->selectedFeedKeys)
            ->filter(static fn (string $key): bool => $key !== '')
            ->unique()
            ->filter(fn (string $key): bool => is_array($feed->entry($key)))
            ->values()
            ->all();
    }

    /** @return array{has_selection:bool,can_pin:bool,can_unpin:bool,all_mutable:bool,all_readable:bool} */
    private function selectionCapabilities(): array
    {
        $feed = app(DashboardFeed::class);
        /** @var list<array<string, mixed>> $entries */
        $entries = [];

        foreach ($this->selectedFeedKeys as $key) {
            if ($key === '') {
                continue;
            }

            $entry = $feed->entry($key);
            if (is_array($entry)) {
                $entries[] = $entry;
            }
        }

        $pinnedKeys = collect(app(DashboardFeedPins::class)->entries())->pluck('key')->all();

        return [
            'has_selection' => $entries !== [],
            'can_pin' => collect($entries)->contains(static fn (array $entry): bool => ! in_array($entry['key'] ?? null, $pinnedKeys, true)
            ),
            'can_unpin' => collect($entries)->contains(static fn (array $entry): bool => in_array($entry['key'] ?? null, $pinnedKeys, true)
            ),
            'all_readable' => $entries !== [] && collect($entries)->every(
                fn (array $entry): bool => $this->isReadableFeedEntry($entry),
            ),
            'all_mutable' => $entries !== [] && collect($entries)->every(
                fn (array $entry): bool => $this->isMutableFeedEntry($entry),
            ),
        ];
    }

    private function selectionAllMutable(): bool
    {
        return $this->selectionCapabilities()['all_mutable'];
    }

    private function selectionAllReadable(): bool
    {
        return $this->selectionCapabilities()['all_readable'];
    }

    /** @return array<string, mixed>|null */
    private function readableFeedEntry(string $key): ?array
    {
        $entry = app(DashboardFeed::class)->entry($key);

        return is_array($entry) && $this->isReadableFeedEntry($entry) ? $entry : null;
    }

    /** @param array<string, mixed> $entry */
    private function isReadableFeedEntry(array $entry): bool
    {
        return in_array($entry['type'] ?? null, ['announcement', 'changelog'], true)
            || $this->isMutableFeedEntry($entry);
    }

    /** @return array<string, mixed>|null */
    private function mutableFeedEntry(string $key): ?array
    {
        $entry = app(DashboardFeed::class)->entry($key);

        return is_array($entry) && $this->isMutableFeedEntry($entry) ? $entry : null;
    }

    /** @param array<string, mixed> $entry */
    private function isMutableFeedEntry(array $entry): bool
    {
        return is_int($entry['contact_id'] ?? null) || is_int($entry['notification_id'] ?? null);
    }

    /** @param array<string, mixed> $entry */
    private function deleteProjectedFeedEntry(array $entry): void
    {
        $feed = app(DashboardFeed::class);
        $key = is_string($entry['key'] ?? null) ? $entry['key'] : '';
        if ($key !== '') {
            app(DashboardFeedPins::class)->forget($key);
        }

        if (is_int($entry['contact_id'] ?? null)) {
            $feed->deleteContact($entry['contact_id']);
        } elseif (is_int($entry['notification_id'] ?? null)) {
            $feed->deleteNotification($entry['notification_id']);
        }
    }

    /**
     * @param  array<string, mixed>  $arguments
     * @return array<string, mixed>
     */
    private function feedEntry(array $arguments): array
    {
        $key = is_string($arguments['key'] ?? null) ? $arguments['key'] : '';
        if (array_key_exists($key, $this->feedEntryCache)) {
            return $this->feedEntryCache[$key];
        }

        $entry = app(DashboardFeed::class)->entry($key);
        abort_unless(is_array($entry), 404);

        return $this->feedEntryCache[$key] = $entry;
    }

    /**
     * @param  array<string, mixed>  $arguments
     * @return list<Action>
     */
    private function feedEntryHeaderActions(array $arguments): array
    {
        $entry = $this->feedEntry($arguments);
        if (! $this->isReadableFeedEntry($entry)) {
            return [];
        }

        $key = (string) $entry['key'];
        $pinned = collect(app(DashboardFeedPins::class)->entries())
            ->contains(fn (array $item): bool => ($item['key'] ?? null) === $key);
        $pinAction = AdminDialog::headerAction(
            'toggleDialogPin',
            $pinned ? AdminRowAction::Unpin : AdminRowAction::Pin,
            function () use ($key): void {
                $this->toggleFeedPin($key);
                unset($this->feedEntryCache[$key]);
                $this->replaceMountedAction('feedEntry', ['key' => $key]);
            },
        );
        $isRead = str_starts_with((string) $entry['status'], 'Read');
        $readAction = Action::make($isRead ? 'markFeedUnread' : 'markFeedRead')
            ->label($isRead ? 'Mark unread' : 'Mark read')
            ->icon(($isRead ? AdminIcon::MarkUnread : AdminIcon::MarkRead)->value)
            ->iconButton()
            ->color('gray')
            ->extraAttributes(['class' => 'admin-dialog__header-action'])
            ->action(function () use ($isRead, $key): void {
                if ($isRead) {
                    $this->markFeedUnread($key);
                } else {
                    $this->markFeedRead($key);
                }

                unset($this->feedEntryCache[$key]);
                $this->replaceMountedAction('feedEntry', ['key' => $key]);
            });

        if (! $this->isMutableFeedEntry($entry)) {
            return [$pinAction, $readAction];
        }

        $deleteAction = Action::make('deleteDialogEntry')
            ->label('Delete')
            ->icon(AdminIcon::Delete->value)
            ->iconButton()
            ->color('danger')
            ->extraAttributes(['class' => 'admin-dialog__header-action is-danger']);

        if (is_int($entry['contact_id'] ?? null)) {
            $contactId = $entry['contact_id'];
            $deleteAction->action(function () use ($contactId): void {
                $this->deleteContactMessage($contactId);
            });
        } else {
            $notificationId = $entry['notification_id'];
            $deleteAction->action(function () use ($notificationId): void {
                $this->deleteNotification($notificationId);
            });
        }

        $deleteAction = $this->configureConfirmation($deleteAction, 'Delete message?');

        return [$pinAction, $readAction, $deleteAction];
    }

    private function deleteWithoutConfirmation(): bool
    {
        return (bool) auth()->user()?->getAttribute('dashboard_delete_without_confirmation');
    }

    private function confirmationAction(Action $action, string $heading): Action
    {
        return $this->configureConfirmation($action, $heading);
    }

    private function configureConfirmation(Action $action, string $heading): Action
    {
        return AdminDialog::confirm(
            $action,
            heading: $heading,
            description: 'The affected messages will be removed from the Dashboard feed, including any pins.',
            submitLabel: 'Delete',
            danger: true,
            condition: fn (): bool => ! $this->deleteWithoutConfirmation(),
        )
            ->fillForm(fn (): array => ['delete_without_confirmation' => $this->deleteWithoutConfirmation()])
            ->schema([
                AdminControl::checkbox('delete_without_confirmation', 'Delete without confirmation'),
            ])
            ->after(function (array $data): void {
                // Like "don't ask again": persist only after a confirmed delete,
                // never when a user closes the confirmation without deleting.
                if (($data['delete_without_confirmation'] ?? false) !== true) {
                    return;
                }

                $user = auth()->user();
                if ($user instanceof User && ! $this->deleteWithoutConfirmation()) {
                    $user->forceFill(['dashboard_delete_without_confirmation' => true])->save();
                }
            });
    }
}
