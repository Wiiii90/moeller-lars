<?php

namespace App\Livewire\Admin;

use App\Domain\Content\RichTextConstantSnapshot;
use App\Domain\Admin\AdminNotifier;
use Filament\Facades\Filament;
use Filament\Forms\Components\Select;
use Filament\Schemas\Concerns\InteractsWithSchemas;
use Filament\Schemas\Contracts\HasSchemas;
use Filament\Schemas\Schema;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Locked;
use Livewire\Component;

final class RichTextConstantPicker extends Component implements HasSchemas
{
    use InteractsWithSchemas;

    #[Locked]
    public bool $allowEmbeddedMedia = false;

    #[Locked]
    public ?string $legalLocale = null;

    public ?string $openingId = null;

    public ?string $constant = null;

    public function boot(): void
    {
        $user = Filament::auth()->user();
        abort_unless($user && $user->canAccessPanel(Filament::getPanel('admin')), 403);
    }

    public function form(Schema $schema): Schema
    {
        return $schema->components([
            Select::make('constant')->label(__('Constant'))->hiddenLabel()
                ->placeholder(__('Choose a constant'))->nullable()->searchable()
                ->options(fn (): array => RichTextConstantSnapshot::options($this->allowEmbeddedMedia, $this->legalLocale))
                ->live()
                ->afterStateUpdated(function (?string $state, Select $field): void {
                    if ($state === null || ! is_string($this->openingId) || ! preg_match('/^[a-f0-9-]{36}$/D', $this->openingId)) {
                        return;
                    }

                    $content = RichTextConstantSnapshot::content($state, $this->allowEmbeddedMedia, $this->legalLocale);
                    $field->state(null);
                    if ($content === null) {
                        app(AdminNotifier::class)->notification(__('Constant not inserted'), __('The selected value is empty or unavailable for this editor.'), 'danger');

                        return;
                    }

                    $this->dispatch('artist-rich-constant-selected', opening: $this->openingId, content: $content);
                }),
        ]);
    }

    public function render(): View
    {
        return view('livewire.admin.rich-text-constant-picker');
    }
}
