<?php

namespace App\Filament\Support;

use App\Domain\Content\ArtistBlockConstant;
use App\Domain\Content\ArtistImageLayout;
use App\Domain\Content\ArtistInlineConstant;
use App\Domain\Content\ArtistSocialIcon;
use App\Domain\Content\ArtistTextSpacing;
use App\Domain\Content\ArtistVideo;
use Filament\Forms\Components\RichEditor\FileAttachmentProviders\Contracts\FileAttachmentProvider;
use Filament\Forms\Components\RichEditor\Plugins\Contracts\HasFileAttachmentProvider;
use Filament\Forms\Components\RichEditor\Plugins\Contracts\RichContentPlugin;
use Filament\Forms\Components\RichEditor\RichEditorTool;
use Illuminate\Support\Facades\Vite;
use Illuminate\Support\Str;

final class RichTextEditorPlugin implements HasFileAttachmentProvider, RichContentPlugin
{
    private const TABLE_COMMANDS = [
        'table' => '$getEditor()?.commands.insertTable({ rows: 2, cols: 3, withHeaderRow: true })',
        'tableAddColumnBefore' => '$getEditor()?.chain().focus().addColumnBefore().run()',
        'tableAddColumnAfter' => '$getEditor()?.chain().focus().addColumnAfter().run()',
        'tableDeleteColumn' => '$getEditor()?.chain().focus().deleteColumn().run()',
        'tableAddRowBefore' => '$getEditor()?.chain().focus().addRowBefore().run()',
        'tableAddRowAfter' => '$getEditor()?.chain().focus().addRowAfter().run()',
        'tableDeleteRow' => '$getEditor()?.chain().focus().deleteRow().run()',
        'tableMergeCells' => '$getEditor()?.chain().focus().mergeCells().run()',
        'tableSplitCell' => '$getEditor()?.chain().focus().splitCell().run()',
        'tableDelete' => '$getEditor()?.chain().focus().deleteTable().run()',
    ];

    private function __construct(private readonly bool $publicRendering = false) {}

    public static function make(bool $publicRendering = false): static
    {
        return new self($publicRendering);
    }

    public function getFileAttachmentProvider(): FileAttachmentProvider
    {
        return new MediaRichTextAttachmentProvider;
    }

    public function getTipTapPhpExtensions(): array
    {
        return [new ArtistImageLayout, new ArtistSocialIcon, new ArtistInlineConstant, new ArtistBlockConstant, new ArtistVideo, new ArtistTextSpacing(['publicRendering' => $this->publicRendering])];
    }

    public function getTipTapJsExtensions(): array
    {
        return [
            Vite::asset('resources/js/artist-rich-image.js'),
            Vite::asset('resources/js/artist-rich-spacing.js'),
            Vite::asset('resources/js/artist-rich-video.js'),
            Vite::asset('resources/js/artist-rich-social-icon.js'),
            Vite::asset('resources/js/artist-rich-inline-constant.js'),
            Vite::asset('resources/js/artist-rich-block-constant.js'),
        ];
    }

    public function getEditorTools(): array
    {
        return [
            // Override Filament's default 'link' tool. Its native LinkAction
            // opens a nested modal and breaks the owning autosave Edit dialog.
            RichEditorTool::make('link')
                ->label(__('Link'))
                ->icon('heroicon-o-link')
                ->toggle()
                ->activeStyling(false)
                ->jsHandler("\$event.stopPropagation(); \$dispatch('artist-rich-link-toggle', { editor: \$getEditor(), anchor: \$event.currentTarget })"),
            RichEditorTool::make('socialIcon')
                ->label(__('Social Media Icon'))
                ->icon('heroicon-o-at-symbol')
                ->activeStyling(false)
                ->jsHandler("\$event.stopPropagation(); \$dispatch('artist-rich-social-toggle', { editor: \$getEditor(), anchor: \$event.currentTarget })"),
            RichEditorTool::make('insertConstant')
                ->label(__('Insert constant'))
                ->icon('heroicon-o-variable')
                ->activeStyling(false)
                ->jsHandler("\$event.stopPropagation(); \$dispatch('artist-rich-constant-toggle', { editor: \$getEditor(), anchor: \$event.currentTarget })"),
            RichEditorTool::make('textColor')
                ->label(__('Text color'))
                ->icon('heroicon-o-swatch')
                ->activeStyling(false)
                ->jsHandler("\$event.stopPropagation(); \$dispatch('artist-rich-color-toggle', { editor: \$getEditor(), anchor: \$event.currentTarget })"),
            RichEditorTool::make('lineSpacing')
                ->label(__('Line spacing'))
                ->icon('heroicon-o-bars-3-bottom-left')
                ->activeStyling(false)
                ->jsHandler("\$event.stopPropagation(); \$dispatch('artist-rich-spacing-toggle', { editor: \$getEditor(), anchor: \$event.currentTarget })"),
            ...array_map(
                static function (string $name, string $command): RichEditorTool {
                    $suffix = Str::snake($name);

                    return RichEditorTool::make($name)
                        ->label(__('filament-forms::components.rich_editor.tools.'.$suffix))
                        ->icon('fi-o-'.Str::kebab($name))
                        ->jsHandler("({$command}) && \$dispatch('artist-rich-content-changed')");
                },
                array_keys(self::TABLE_COMMANDS),
                array_values(self::TABLE_COMMANDS),
            ),
            RichEditorTool::make('insertStorageImage')
                ->label(__('Insert image from Storage'))
                ->icon(AdminIcon::Storage->value)
                ->activeStyling(false)
                ->jsHandler("\$event.stopPropagation(); \$dispatch('artist-rich-image-toggle', { editor: \$getEditor() })"),
            ...array_map(
                static fn (string $placement): RichEditorTool => RichEditorTool::make('image'.str_replace('-', '', ucfirst($placement)))
                    ->label(match ($placement) {
                        'inline' => __('Inline image'),
                        'left' => __('Align image left'),
                        'center' => __('Center image'),
                        'right' => __('Align image right'),
                        'float-left' => __('Wrap text on right'),
                        'float-right' => __('Wrap text on left'),
                    })
                    ->icon(match ($placement) {
                        'inline' => 'heroicon-o-squares-2x2',
                        'left' => 'heroicon-o-bars-3-bottom-left',
                        'center' => 'heroicon-o-bars-3',
                        'right' => 'heroicon-o-bars-3-bottom-right',
                        'float-left' => 'heroicon-o-bars-arrow-down',
                        'float-right' => 'heroicon-o-bars-arrow-up',
                    })
                    ->activeStyling()
                    ->activeJsExpression("\$getEditor()?.isActive('image', { artistPlacement: '{$placement}' }) ?? false")
                    ->jsHandler("\$getEditor()?.storage.artistImageLayout.setPlacement(\$getEditor(), '{$placement}')"),
                ArtistImageLayout::PLACEMENTS,
            ),
            RichEditorTool::make('imageCaption')
                ->label(__('Image caption'))
                ->icon(AdminIcon::Details->value)
                ->jsHandler("\$event.stopPropagation(); \$dispatch('artist-rich-caption-toggle', { editor: \$getEditor(), anchor: \$event.currentTarget })"),

        ];
    }

    public function getEditorActions(): array
    {
        return [];
    }
}
