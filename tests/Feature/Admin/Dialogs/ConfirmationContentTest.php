<?php

use App\Filament\Support\Dialogs\AdminDialog;
use App\Filament\Support\Dialogs\PageDeletionImpact;
use Filament\Actions\Action;
use Illuminate\Support\HtmlString;

it('renders deletion impact as escaped plain text without nested HTML views', function (): void {
    $label = '<img src=x onerror=alert(1)>';
    $description = PageDeletionImpact::describe('Remove this from Working.', [[
        'parent' => 'CV & Exhibitions',
        'children' => [['label' => $label, 'type' => 'Exhibitions']],
    ]]);

    $html = view('filament.partials.admin-confirmation-content', [
        'description' => $description,
        'content' => null,
    ])->render();

    expect($description)->toBe("Remove this from Working.\n\nThe following child pages will also be deleted:\nCV & Exhibitions:\n• ".$label.' (Exhibitions)')
        ->and($html)->toContain(e($description))
        ->not->toContain('&lt;div class=')
        ->not->toContain('<img src=x onerror=alert(1)>')
        ->and(PageDeletionImpact::describe('Remove this.', []))->toBe('Remove this.');
});

it('renders explicitly supplied server views as markup', function (): void {
    $content = view('filament.partials.admin-confirmation-content', [
        'description' => 'Review <this>',
        'content' => null,
    ]);
    $html = AdminDialog::confirm(
        Action::make('review'),
        'Review',
        'Confirm.',
        content: $content,
    )->getModalContent()->render();

    expect($html)->toContain('<p class="admin-confirmation-content__description">Review &lt;this&gt;</p>')
        ->not->toContain('&lt;div class=');
});

it('preserves trusted Htmlable content and escapes plain strings', function (): void {
    $markup = '<strong>Review</strong>';
    $render = fn ($content): string => view('filament.partials.admin-confirmation-content', [
        'description' => null,
        'content' => $content,
    ])->render();

    expect($render(new HtmlString($markup)))->toContain($markup)
        ->and($render($markup))->toContain(e($markup))
        ->not->toContain($markup)
        ->and($render(null))->not->toContain($markup);
});
