<?php

namespace App\Domain\Publication;

final class PublicationSnapshot
{
    public const LOCK_KEY = 16520260829;

    /**
     * Framework persistence timestamps do not change publication meaning.
     * All other columns, including domain timestamps, remain comparison-significant.
     */
    public const ROW_DIFFERENCE_SQL = "(to_jsonb(working) - 'created_at' - 'updated_at') IS DISTINCT FROM (to_jsonb(committed) - 'created_at' - 'updated_at')";

    /** @var list<string> */
    public const TABLES = [
        'artwork_categories',
        'artworks',
        'artwork_media',
        'media_assets',
        'media_variants',
        'site_sections',
        'custom_page_settings',
        'custom_page_modules',
        'journal_settings',
        'journal_entry_media',
        'gallery_hero_settings',
        'exhibitions',
        'exhibition_media',
        'blog_posts',
        'public_content_settings',
        'redirects',
    ];

    /**
     * Snapshot capture order is intentionally stable for hashing/history. Restores use
     * dependency order so PostgreSQL foreign keys are satisfied while rows are rebuilt.
     *
     * @var list<string>
     */
    public const RESTORE_TABLES = [
        'artwork_categories',
        'media_assets',
        'site_sections',
        'artworks',
        'media_variants',
        'custom_page_settings',
        'custom_page_modules',
        'journal_settings',
        'gallery_hero_settings',
        'exhibitions',
        'blog_posts',
        'artwork_media',
        'journal_entry_media',
        'exhibition_media',
        'public_content_settings',
        'redirects',
    ];

    /** @var list<string> */
    public const AUDIT_ENTITY_TYPES = [
        'artwork_category',
        'artwork',
        'artwork_media',
        'media_asset',
        'media_variant',
        'site_section',
        'custom_page_setting',
        'custom_page_module',
        'journal_setting',
        'journal_entry_media',
        'gallery_hero_setting',
        'exhibition',
        'blog_post',
        'public_content_setting',
        'redirect',
    ];

    /** @var array<string, array{area:string, entity:string}> */
    public const GROUPS = [
        'site_sections' => ['area' => 'Website', 'entity' => 'Pages and navigation'],
        'redirects' => ['area' => 'Website', 'entity' => 'Redirects'],
        'public_content_settings' => ['area' => 'Website', 'entity' => 'General'],
        'gallery_hero_settings' => ['area' => 'Gallery', 'entity' => 'Hero Artworks'],
        'custom_page_settings' => ['area' => 'Website', 'entity' => 'Custom Pages'],
        'custom_page_modules' => ['area' => 'Website', 'entity' => 'Custom Page modules'],
        'journal_settings' => ['area' => 'Journal', 'entity' => 'Journal settings'],
        'blog_posts' => ['area' => 'Journal', 'entity' => 'Blog'],
        'exhibitions' => ['area' => 'Journal', 'entity' => 'Exhibitions'],
        'exhibition_media' => ['area' => 'Journal', 'entity' => 'Exhibition media'],
        'journal_entry_media' => ['area' => 'Journal', 'entity' => 'Journal media'],
        'artwork_categories' => ['area' => 'Gallery', 'entity' => 'Galleries'],
        'artworks' => ['area' => 'Gallery', 'entity' => 'Artworks'],
        'artwork_media' => ['area' => 'Gallery', 'entity' => 'Artwork media'],
        'media_assets' => ['area' => 'Storage', 'entity' => 'Media files'],
        'media_variants' => ['area' => 'Storage', 'entity' => 'Media variants'],
    ];

    public static function tracksAuditEntityType(string $entityType): bool
    {
        return in_array($entityType, self::AUDIT_ENTITY_TYPES, true);
    }
}
