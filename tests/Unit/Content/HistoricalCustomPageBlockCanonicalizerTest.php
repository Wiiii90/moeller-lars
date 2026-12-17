<?php

use App\Domain\Content\HistoricalCustomPageBlockCanonicalizer;
use App\Models\CustomPageSetting;

it('keeps legacy custom-page aliases outside normal runtime interpretation', function (): void {
    expect(CustomPageSetting::COMPONENT_TYPES)->not->toContain('list', 'divider');

    $settings = new CustomPageSetting;

    expect($settings->contactChildren([
        'type' => 'contact',
        'show_email' => false,
        'show_form' => false,
        'social_platforms' => ['instagram'],
    ]))->toBe([]);
});

it('canonicalizes historical list and contact payloads at the migration boundary', function (): void {
    $blocks = HistoricalCustomPageBlockCanonicalizer::canonicalize([
        [
            'type' => 'list',
            'published' => true,
            'items' => [
                ['title' => 'Visible', 'visible' => true],
                ['title' => 'Hidden', 'visible' => false],
                ['title' => 'Canonical wins', 'published' => false, 'visible' => true],
            ],
        ],
        [
            'type' => 'contact',
            'published' => true,
            'show_email' => false,
            'show_form' => true,
            'form_state' => 'under_construction',
            'status_text' => '  Back soon  ',
            'social_platforms' => ['instagram', 'instagram', 'facebook', 5],
        ],
    ]);

    expect($blocks[0]['items'])->toBe([
        ['title' => 'Visible', 'visible' => true],
        ['title' => 'Hidden', 'visible' => false],
        ['title' => 'Canonical wins', 'published' => false, 'visible' => true],
    ]);

    expect($blocks[1])->toBe([
        'type' => 'contact',
        'published' => true,
        'children' => [
            ['type' => 'public_email', 'published' => false],
            ['type' => 'social_links', 'published' => true, 'social_platforms' => ['instagram', 'facebook']],
            [
                'type' => 'contact_form',
                'published' => true,
            ],
        ],
    ]);
});

it('preserves already-canonical contact children while stripping obsolete top-level fields', function (): void {
    $children = [
        ['type' => 'contact_form', 'published' => false, 'form_state' => 'enabled', 'status_text' => null],
    ];

    $blocks = HistoricalCustomPageBlockCanonicalizer::canonicalize([
        [
            'type' => 'contact',
            'published' => true,
            'children' => $children,
            'show_form' => true,
            'form_state' => 'under_construction',
        ],
    ]);

    expect($blocks)->toBe([
        [
            'type' => 'contact',
            'published' => true,
            'children' => $children,
        ],
    ]);
});

it('keeps persistent Custom Page component identities when their order changes', function (): void {
    $legacy = [
        ['type' => 'layout', 'id' => 'layout-stable-0001', 'areas' => []],
        ['type' => 'text', 'body' => 'First biography'],
        ['type' => 'text', 'body' => 'Second biography'],
    ];

    $canonical = HistoricalCustomPageBlockCanonicalizer::withComponentIds($legacy, 42);
    $ids = array_column($canonical, 'id');

    expect($ids[0])->toBe('layout-stable-0001')
        ->and(count(array_unique($ids)))->toBe(3)
        ->and(HistoricalCustomPageBlockCanonicalizer::withComponentIds($legacy, 42))->toBe($canonical);

    $reordered = HistoricalCustomPageBlockCanonicalizer::withComponentIds(
        [$canonical[2], $canonical[0], $canonical[1]], 42,
    );
    expect(array_column($reordered, 'id'))->toBe([$ids[2], $ids[0], $ids[1]]);

    // Malformed or repeated identities must fail rather than merge distinct
    // components in an old immutable publication checkpoint.
    expect(fn () => HistoricalCustomPageBlockCanonicalizer::withComponentIds([
        $canonical[0], [...$canonical[1], 'id' => $ids[0]],
    ], 42))->toThrow(RuntimeException::class, 'Invalid or duplicate component identity');
});

it('retains the Contact identity, surviving option order and authored text when retiring profile options', function (): void {
    $email = ['type' => 'public_email', 'published' => false];
    $form = ['type' => 'contact_form', 'published' => true];
    $contact = [
        'id' => 'contact-test-01',
        'type' => 'contact',
        'layout_area_id' => 'unchanged-area',
        'social_platforms' => ['instagram'],
        'children' => [$form, ['type' => 'social_links', 'published' => true, 'social_platforms' => ['instagram']], $email],
    ];
    $text = ['id' => 'rich-text-test-01', 'type' => 'text', 'body' => '<p><a href="https://instagram.com/example/">Instagram</a></p>'];

    $expected = $contact;
    unset($expected['social_platforms']);
    $expected['children'] = [$form, $email];
    expect(array_map(HistoricalCustomPageBlockCanonicalizer::withoutRetiredContactProfiles(...), [$contact, $text]))->toBe([$expected, $text])
        ->and(HistoricalCustomPageBlockCanonicalizer::withoutRetiredContactProfiles($expected))->toBe($expected);
});

it('projects historical Contact children without enabling a previously hidden or absent form', function (): void {
    $email = ['type' => 'public_email', 'published' => true];
    $profile = ['type' => 'social_links', 'published' => true];
    $form = ['type' => 'contact_form', 'published' => false];
    $history = ['type' => 'contact', 'id' => 'contact-test', 'name' => 'Contact', 'children' => [$email, $profile, $form]];

    expect(HistoricalCustomPageBlockCanonicalizer::withoutRetiredContactChildren($history))
        ->toBe([...$history, 'children' => [$form]])
        ->and(HistoricalCustomPageBlockCanonicalizer::withoutRetiredContactChildren([...$history, 'children' => [$email]]))
        ->toBe([...$history, 'children' => []]);
});
