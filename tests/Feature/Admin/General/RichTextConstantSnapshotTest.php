<?php

use App\Domain\Admin\AdminSettingsService;
use App\Domain\Content\RichTextConstantSnapshot;
use App\Models\PublicContentSetting;
use App\Models\User;

it('copies normal editable values instead of adding live tokens', function (): void {
    $actor = User::factory()->admin()->create();
    $this->actingAs($actor);
    $link = '1d2b3121-a4c1-4ad2-9474-29fa00ec70b8';
    $text = '79778b54-fa2f-4a2d-b06f-1e1d49a98199';
    $rich = '39778b54-fa2f-4a2d-b06f-1e1d49a98199';
    $settings = app(AdminSettingsService::class);
    $settings->updatePublicContent(PublicContentSetting::general(), [
        'public_email' => 'studio@example.test',
        'contact_recipient_email' => 'private@example.test',
        'external_links' => [['id' => $link, 'name' => 'Gallery', 'url' => 'https://gallery.example.test/', 'icon' => null]],
        'text_constants' => [
            ['id' => $text, 'type' => 'text', 'name' => 'Title', 'value' => 'New studio'],
            ['id' => $rich, 'type' => 'rich-text', 'name' => 'Studio details', 'value' => '<h2>Studio</h2><p><strong>Visits by appointment.</strong></p>'],
        ],
    ]);

    expect(RichTextConstantSnapshot::content($text, false))->toBe(['nodes' => [['type' => 'text', 'text' => 'New studio']]])
        ->and(RichTextConstantSnapshot::content($rich, false)['html'])->toContain('<h2>Studio</h2>', '<strong>Visits by appointment.</strong>')
        ->and(RichTextConstantSnapshot::content($link, false)['nodes'][0])->toBe([
            'type' => 'text', 'text' => 'Gallery', 'marks' => [['type' => 'link', 'attrs' => ['href' => 'https://gallery.example.test/']]],
        ])
        ->and(RichTextConstantSnapshot::content('public_email', false)['nodes'][0]['marks'][0]['attrs']['href'])->toBe('mailto:studio@example.test')
        ->and(RichTextConstantSnapshot::content('contact_recipient_email', false))->toBeNull();
});
