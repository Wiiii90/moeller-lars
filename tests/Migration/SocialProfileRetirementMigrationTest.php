<?php

use App\Domain\Content\SiteSectionEditorialService;
use App\Domain\Publication\PublicationSchemaGuard;
use App\Domain\Publication\PublicationService;
use App\Domain\Publication\PublicationVersionService;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Tests\Support\HistoricalPublicationFixture;

it('retires old profile options in both schemas without rewriting history or restored Rich Text', function (): void {
    HistoricalPublicationFixture::before('2026_12_15_070500_retire_site_social_profiles');
    $actor = User::factory()->admin()->create();
    $this->actingAs($actor, 'web');
    $section = app(SiteSectionEditorialService::class)->createCustomPage('Profile history', 'profile-history');
    $settings = $section->customPageSetting()->sole();
    $publication = app(PublicationService::class);
    $versions = app(PublicationVersionService::class);

    DB::table('public.public_content_settings')->where('scope', 'general')->update([
        'instagram_handle' => 'example',
        'social_links' => '[{"platform":"instagram","url":"https://instagram.com/example/"}]',
        'footer_column_dividers' => true,
    ]);
    $contact = [
        'id' => 'old-contact-01',
        'type' => 'contact',
        'published' => true,
        'children' => [
            ['type' => 'public_email', 'published' => false],
            ['type' => 'social_links', 'published' => true, 'social_platforms' => ['instagram']],
            ['type' => 'contact_form', 'published' => true],
        ],
    ];
    $text = [
        'id' => 'old-profile-text',
        'type' => 'text',
        'published' => true,
        'body' => '<p><a href="https://instagram.com/example/">Instagram</a></p>',
    ];
    DB::table('public.custom_page_settings')->where('id', $settings->id)
        ->update(['blocks' => json_encode([$contact, $text], JSON_THROW_ON_ERROR)]);
    $checkpoint = $publication->commit($actor, 'Before structured profiles were retired');
    expect($checkpoint)->not->toBeNull();

    $hash = $checkpoint->snapshot_hash;
    $original = DB::table('publication_version_rows')->where('publication_checkpoint_id', $checkpoint->id)
        ->where('table_name', 'custom_page_settings')->where('row_key', (string) $settings->id)->value('payload');

    HistoricalPublicationFixture::through('2026_12_15_070500_retire_site_social_profiles');
    app(PublicationSchemaGuard::class)->assertParity();

    $blocks = static fn (string $schema): array => json_decode(
        DB::table("{$schema}.custom_page_settings")->where('id', $settings->id)->value('blocks'),
        true,
        512,
        JSON_THROW_ON_ERROR,
    );
    foreach (['public', 'committed'] as $schema) {
        expect(DB::table('information_schema.columns')->where('table_schema', $schema)
            ->where('table_name', 'public_content_settings')
            ->whereIn('column_name', ['instagram_handle', 'show_instagram', 'social_links'])->exists())->toBeFalse()
            ->and(array_column($blocks($schema)[0]['children'], 'type'))->toBe(['public_email', 'contact_form'])
            ->and($blocks($schema)[1]['body'])->toBe($text['body']);
    }

    HistoricalPublicationFixture::current();
    expect($versions->verifyCheckpointReadOnly($checkpoint->fresh())['committed_differences_by_table']['custom_page_settings'])
        ->toBe(0);
    DB::table('public.custom_page_settings')->where('id', $settings->id)->update(['blocks' => '[]']);
    $versions->stageVersion($checkpoint->fresh(), $actor);
    expect(array_column($blocks('public')[0]['children'], 'type'))->toBe(['contact_form'])
        ->and($blocks('public')[1]['body'])->toBe($text['body'])
        ->and(DB::table('public.public_content_settings')->where('scope', 'general')->value('footer_column_dividers'))->toBeTrue()
        ->and($checkpoint->fresh()->snapshot_hash)->toBe($hash)
        ->and(DB::table('publication_version_rows')->where('publication_checkpoint_id', $checkpoint->id)
            ->where('table_name', 'custom_page_settings')->where('row_key', (string) $settings->id)->value('payload'))
        ->toBe($original);
});
