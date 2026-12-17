<?php

use App\Domain\Admin\AdminSettingsService;
use App\Filament\Pages\GlobalSettings;
use App\Models\PublicContentSetting;
use App\Models\User;
use Filament\Facades\Filament;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;
use Livewire\Livewire;

beforeEach(function (): void {
    $this->actingAs(User::factory()->admin()->create(), 'web');
    Filament::setCurrentPanel('admin');
    Filament::bootCurrentPanel();
});

it('rejects Global requests after administrative access is lost', function (bool $guest): void {
    $actor = Auth::user();
    $component = Livewire::test(GlobalSettings::class);
    if ($guest) {
        Auth::guard('web')->logout();
    } else {
        $actor->forceFill(['is_admin' => false])->save();
    }
    $before = PublicContentSetting::general()->public_email;
    $component->set('data.public_email', 'unauthorized@example.invalid')->assertForbidden();
    expect(PublicContentSetting::query()->findOrFail(1)->public_email)->toBe($before);
})->with(['guest' => true, 'revoked admin' => false]);

require_once __DIR__.'/GlobalFixtures.php';

it('uses Global as the canonical singleton route with no global save action', function (): void {
    expect(parse_url(GlobalSettings::getUrl(), PHP_URL_PATH))->toBe('/admin/global')
        ->and(GlobalSettings::getNavigationItems()[0]->getUrl())->toBe(GlobalSettings::getUrl())
        ->and(Route::has('filament.admin.resources.public-content-settings.edit'))->toBeFalse();

    $this->get(GlobalSettings::getUrl())
        ->assertOk()
        ->assertSee('Global');

    // The superseded resource is no longer an alternative write boundary.
    $this->get('/admin/public-content-settings/'.PublicContentSetting::general()->getKey().'/edit')
        ->assertNotFound();
});

it('renders working constant counts before Appearance and keeps them independent of filters', function (): void {
    app(AdminSettingsService::class)->updatePublicContent(PublicContentSetting::general(), [
        'favicon_media_asset_id' => null,
        'public_email' => 'artist@example.invalid',
        'contact_recipient_email' => null,
        'default_media_copyright_notice' => null,
        'legal_imprint' => '<p>Artist</p>',
        'legal_privacy' => '<p>Privacy copy</p>',
        'legal_usage_rights' => '<p>Copyright copy</p>',
        'legal_disclaimer' => '<p>External links copy</p>',
        'legal_translations' => ['de' => ['legal_imprint' => '<p>Künstler</p>']],
        'legal_page_sections' => ['legal_imprint', 'legal_privacy'],
        'external_links' => [['id' => (string) Str::uuid(), 'name' => 'Gallery', 'url' => 'https://gallery.example.test/', 'icon' => null]],
        'text_constants' => [['id' => (string) Str::uuid(), 'name' => 'Tagline', 'type' => 'text', 'value' => 'Studio']],
    ]);

    $component = Livewire::test(GlobalSettings::class);
    $assertMetrics = static function (string $html): void {
        $document = new DOMDocument;
        @$document->loadHTML($html);
        $xpath = new DOMXPath($document);
        $metrics = [];
        foreach ($xpath->query('//*[contains(concat(" ", normalize-space(@class), " "), " global-metric ")]') as $metric) {
            $metrics[trim($xpath->evaluate('string(span)', $metric))] = trim($xpath->evaluate('string(strong)', $metric));
            expect(trim($xpath->evaluate('string(div[@class="admin-metric__detail"])', $metric)))->not->toBe('');
        }
        expect($metrics)->toBe(['Total constants' => '12', 'Unfilled values' => '3', 'Complete editions' => '1', 'Custom constants' => '2', 'Languages with text' => '2', 'Selected sections' => '2']);
    };

    $component->assertSeeInOrder(['global-status-metrics', 'Total constants', 'global-appearance-stage admin-visual-stage', 'aria-label="Constants"'], false);
    $assertMetrics($component->html());
    $component->set('constantSearch', 'no matching row')->call('selectConstantType', 'links');
    $assertMetrics($component->html());
});
