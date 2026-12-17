<?php

use App\Domain\Content\LegalStarterContent;
use App\Domain\Content\LegalStarterInstallation;
use App\Domain\Content\PublicLegalContent;
use App\Domain\Content\SafeRichTextRenderer;
use App\Models\PublicContentSetting;
use Illuminate\Database\Events\MigrationsEnded;
use Illuminate\Database\Events\MigrationsStarted;
use Illuminate\Database\Migrations\MigrationRepositoryInterface;
use Illuminate\Support\Facades\DB;

it('initializes the exact starter bodies in Working only after a fresh migration run', function (): void {
    $bodies = LegalStarterContent::bodies();
    $fields = array_keys($bodies);
    $working = DB::table('public.public_content_settings')->where('scope', 'general');
    $committed = DB::table('committed.public_content_settings')->where('scope', 'general');
    $working->update(array_fill_keys($fields, null));
    $baseline = (array) $committed->first($fields);
    $historyBefore = DB::table('publication_version_rows')->where('table_name', 'public_content_settings')->get();

    $repository = Mockery::mock(MigrationRepositoryInterface::class);
    $repository->shouldReceive('getRan')->andReturn([]);
    app()->instance('migration.repository', $repository);
    $installation = new LegalStarterInstallation;
    $installation->starting(new MigrationsStarted('up'));

    expect((array) $working->first($fields))->toBe(array_fill_keys($fields, null));
    $installation->finished(new MigrationsEnded('up'));

    expect((array) $working->first($fields))->toBe($bodies)
        ->and($working->value('legal_page_enabled'))->toBeFalse()
        ->and((array) $committed->first($fields))->toBe($baseline)
        ->and(DB::table('publication_version_rows')->where('table_name', 'public_content_settings')->get()->all())->toEqual($historyBefore->all());
    foreach ($bodies as $body) {
        app(SafeRichTextRenderer::class)->assertValid($body, allowEmbeddedMedia: false);
    }
    expect($bodies['legal_imprint'])->toContain('[<span class="color" data-color="#b42318">Street address</span>]');
});

it('never fills an existing installation even when all legal fields are blank', function (): void {
    $fields = array_keys(LegalStarterContent::bodies());
    $working = DB::table('public.public_content_settings')->where('scope', 'general');
    $working->update(array_fill_keys($fields, null));

    $repository = Mockery::mock(MigrationRepositoryInterface::class);
    $repository->shouldReceive('getRan')->andReturn(['2026_12_16_090000_add_legal_page_settings']);
    app()->instance('migration.repository', $repository);
    $installation = new LegalStarterInstallation;
    $installation->starting(new MigrationsStarted('up'));
    $installation->finished(new MigrationsEnded('up'));

    expect((array) $working->first($fields))->toBe(array_fill_keys($fields, null));
});

it('does not expose drafted or pasted placeholders as a complete edition', function (): void {
    $settings = new PublicContentSetting([
        ...LegalStarterContent::bodies(),
        'legal_page_sections' => ['legal_imprint', 'legal_privacy'],
    ]);

    expect(PublicLegalContent::pageLocales($settings))->toBe([])
        ->and(PublicLegalContent::pageSections($settings, 'en'))->toHaveCount(2)
        ->and(array_column(PublicLegalContent::embeddedSections($settings, false), 'slug'))->toBe(['copyright-ai', 'external-links'])
        ->and(PublicLegalContent::embeddedSections($settings, true))->toHaveCount(4);

    $settings->legal_imprint = 'Example Ltd, 23 Museum Street [1].';
    $settings->legal_privacy = 'Operator: [  HOSTING PROVIDER ].';
    expect(PublicLegalContent::pageLocales($settings))->toBe([]);

    $settings->legal_privacy = '<p>See [Article 6(1)] for the legal basis.</p>';
    expect(PublicLegalContent::pageLocales($settings))->toBe(['en' => 'English']);
});
