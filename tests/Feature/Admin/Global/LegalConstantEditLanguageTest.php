<?php

use App\Domain\Admin\AdminSettingsService;
use App\Domain\Content\PublicLegalContent;
use App\Filament\Pages\GlobalSettings;
use App\Models\PublicContentSetting;
use App\Models\User;
use Filament\Facades\Filament;
use Livewire\Livewire;

it('saves the outgoing legal language before loading another edition and tracks the row independently', function (): void {
    $actor = User::factory()->admin()->create();
    $this->actingAs($actor);
    Filament::setCurrentPanel('admin');
    Filament::bootCurrentPanel();
    app(AdminSettingsService::class)->updatePublicContent(PublicContentSetting::general(), [
        'legal_imprint' => '<p>Initial English edition.</p>',
        'legal_translations' => ['de' => ['legal_imprint' => '<p>Deutsche Fassung bleibt unverändert.</p>']],
    ]);

    $page = Livewire::test(GlobalSettings::class)
        ->call('mountAction', 'editLegalConstant', ['pane' => 'imprint'])
        ->assertSet('mountedActions.0.data.language', 'en')
        ->set('mountedActions.0.data.value', '<p>Updated English edition.</p>')
        ->set('mountedActions.0.data.language', 'de')
        ->call('callMountedAction')
        ->assertHasNoErrors()
        ->assertSet('legalRowLocales.imprint', 'de')
        ->assertSet('mountedActions.0.data.language', 'de');

    $record = PublicContentSetting::general();
    expect($record->legal_imprint)->toContain('Updated English edition.')
        ->and(PublicLegalContent::translations($record)['de']['legal_imprint'])->toContain('Deutsche Fassung bleibt unverändert.');

    $page->set('mountedActions.0.data.value', '<p>Neue deutsche Fassung.</p>')
        ->set('mountedActions.0.data.language', 'en')
        ->call('callMountedAction')
        ->assertHasNoErrors()
        ->assertSet('legalRowLocales.imprint', 'en');

    $fresh = PublicContentSetting::general();
    expect($fresh->legal_imprint)->toContain('Updated English edition.')
        ->and(PublicLegalContent::translations($fresh)['de']['legal_imprint'])->toContain('Neue deutsche Fassung.');
});
