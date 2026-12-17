<?php

namespace App\Filament\Support;

use App\Domain\Content\PublicAppearance;
use App\Domain\Content\RichTextDocument;
use App\Livewire\Admin\RichTextConstantPicker;
use App\Livewire\Admin\RichTextMediaPicker;
use App\Models\PublicContentSetting;
use Filament\Forms\Components\RichEditor;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Livewire as LivewireComponent;
use Illuminate\Contracts\Support\Htmlable;

final class AdminRichText
{
    /** One visual editor shared by Journal, Custom Pages, Home and nested text. */
    public static function schema(
        string $name,
        string|Htmlable $label,
        ?int $maxLength = null,
        bool $allowEmbeddedMedia = true,
        bool $required = false,
        bool $pageAutosave = false,
        bool $hideLabel = false,
        bool $stageCompact = false,
        bool $panelEmbedded = false,
        bool $previewLive = false,
        ?string $fixedHeight = null,
        bool $allowConstants = true,
        ?string $constantLocale = null,
    ): array {
        $toolbar = [
            ['bold', 'italic', 'underline', 'strike', 'subscript', 'superscript', 'link', 'socialIcon', ...($allowConstants ? ['insertConstant'] : [])],
            ['paragraph', 'h1', 'h2', 'h3', 'h4'],
            ['alignStart', 'alignCenter', 'alignEnd', 'alignJustify'],
            ['blockquote', 'bulletList', 'orderedList', 'horizontalRule'],
            ['table', 'highlight', 'textColor', 'lineSpacing', 'clearFormatting'],
        ];
        if ($allowEmbeddedMedia) {
            $toolbar[] = ['insertStorageImage'];
        }
        $toolbar[] = ['undo', 'redo'];

        $editor = RichEditor::make($name)
            ->label($label)
            ->plugins([RichTextEditorPlugin::make()])
            ->json(false)
            ->formatStateUsing(static fn (mixed $state): mixed => is_string($state) ? RichTextDocument::forEditor($state) : $state
            )
            ->toolbarButtons($toolbar)
            ->floatingToolbars($allowEmbeddedMedia ? [
                'image' => [
                    'imageInline', 'imageLeft', 'imageCenter', 'imageRight',
                    'imageFloatleft', 'imageFloatright', 'imageCaption',
                ],
                'table' => [
                    'tableAddColumnBefore', 'tableAddColumnAfter', 'tableDeleteColumn',
                    'tableAddRowBefore', 'tableAddRowAfter', 'tableDeleteRow',
                    'tableMergeCells', 'tableSplitCell', 'tableDelete',
                ],
            ] : null)
            ->linkProtocols(['http', 'https', 'mailto'])
            // Disables button, drop/paste and Livewire temporary uploads;
            // only the canonical existing-Storage picker may insert images.
            ->fileAttachments(false)
            ->required($required)
            ->nullable()
            ->columnSpanFull()
            // The frame and visual styles belong to the editor's actual root.
            // Parent field wrappers own form layout, not component appearance.
            ->extraAttributes(static fn (): array => [
                'class' => ($panelEmbedded ? 'admin-rich-text-editor--panel' : 'admin-rich-text-editor-frame')
                    .' admin-rich-text--visual'.($stageCompact ? ' admin-rich-text--stage' : ''),
                // Match the configured full-width public reading track when
                // space permits; narrower stages and responsive columns still
                // wrap naturally at their actual available width.
                'style' => '--admin-rich-text-reading-width: '.PublicAppearance::layoutCss(PublicContentSetting::general())['art'],
            ]);

        if ($hideLabel) {
            $editor->hiddenLabel();
        }
        if ($previewLive) {
            // Stage draft preview is never persisted. A debounced Livewire
            // update projects the editor's cast text into the private Preview.
            $editor->live(debounce: 400);
        } elseif ($pageAutosave) {
            // The shared commit event already sends the deferred document.
            // A second native blur request would rerender the page before
            // that same event or a tab selection can finish.
            $editor->skipRenderAfterStateUpdated();
        } elseif ($stageCompact) {
            $editor->live(onBlur: true);
        }

        if ($fixedHeight !== null) {
            $editor->minHeight($fixedHeight)->maxHeight($fixedHeight);
        }

        if ($allowEmbeddedMedia) {
            $editor->resizableImages();
        }

        if ($maxLength !== null) {
            $editor->maxLength($maxLength);
        }

        // One autosave boundary for every shared RichEditor instance.
        // The owning AdminDialog remains responsible for persistence.
        // Creation and Command dialogs never autosave.
        $editorKey = 'artist-rich-text-'.$name;
        $editor->key($editorKey);
        // All tool popovers share one explicit, out-of-flow surface.
        // Filament may wrap schema components, but their order no longer
        // determines which elements are positioned over the editor.
        $popovers = RichTextPopover::make('filament.schemas.components.rich-text-popover-layer')
            ->key($editorKey.'-popovers')
            ->statePath('__rich_opening_'.$name)
            ->dehydrated(false)
            ->viewData(['allowEmbeddedMedia' => $allowEmbeddedMedia, 'allowConstants' => $allowConstants])
            ->liberatedFromContainerGrid();

        $popovers->schema(fn (RichTextPopover $component): array => [
            ...($allowConstants ? [LivewireComponent::make(RichTextConstantPicker::class, [
                'allowEmbeddedMedia' => $allowEmbeddedMedia,
                'legalLocale' => $constantLocale,
            ])->key('constant-picker')] : []),
            ...($allowEmbeddedMedia ? [LivewireComponent::make(RichTextMediaPicker::class, [
                'ownerId' => $component->getLivewire()->getId(),
                'editorKey' => $component->getKey(),
            ])->key('media-picker')] : []),
        ]);

        return [
            Grid::make()
                ->columns(1)
                ->gap(false)
                ->schema([$editor, $popovers])
                ->key($editorKey.'-shell')
                ->extraAttributes([
                    'class' => 'admin-rich-text-editor-shell'.($stageCompact ? ' admin-rich-text-editor-shell--stage' : ''),
                    'data-admin-rich-text-page-autosave' => $pageAutosave ? 'true' : null,
                    'x-data' => <<<'JS'
                        {
                            activeRichPanel: null,
                            imageOpeningId: null,
                            richPanelAnchor: null,
                            linkSelection: null,
                            linkUrl: '',
                            linkText: '',
                            socialInsertedPosition: null,
                            socialPosition: null,
                            linkIsExisting: false,
                            linkNewTab: false,
                            linkInvalid: false,
                            linkAppliedUrl: null,
                            linkAppliedNewTab: false,
                            // The nested Filament Select has its own Alpine scope.
                            // Resolve tool refs from the owning editor shell.
                            richShell() {
                                return this.$el.closest('.admin-rich-text-editor-shell')
                            },
                            richElement(ref) {
                                return this.richShell()?.querySelector(`[x-ref='${ref}']`)
                            },
                            openLinkEditor(event) {
                                const editor = event.detail?.editor
                                if (!editor || editor.isDestroyed) return
                                this.richShell().__artistRichEditor = editor
                                if (this.activeRichPanel === 'link') {
                                    this.closeRichPanel('link')
                                    return
                                }
                                const selection = editor.state.selection
                                const attrs = editor.getAttributes('link')
                                this.linkSelection = { from: selection.from, to: selection.to }
                                this.linkIsExisting = editor.isActive('link') && Boolean(attrs?.href)
                                this.linkUrl = this.linkIsExisting ? (attrs.href ?? '') : ''
                                this.linkNewTab = this.linkIsExisting && attrs.target === '_blank'
                                this.linkAppliedUrl = this.linkIsExisting ? this.normalizedLinkUrl() : null
                                this.linkAppliedNewTab = this.linkNewTab
                                this.linkText = selection.from !== selection.to
                                    ? editor.state.doc.textBetween(selection.from, selection.to, ' ')
                                    : ''
                                this.linkInvalid = false

                                this.openRichPanel('link', event.detail?.anchor)
                            },
                            normalizedLinkUrl() {
                                let url = this.linkUrl.trim()
                                if (!url || /[\s\\]/.test(url)) return null
                                if (!/^[a-z][a-z\d+.-]*:/i.test(url)) {
                                    url = /^[^/@\s]+@[^/@\s]+$/.test(url)
                                        ? 'mailto:' + url
                                        : 'http://' + url
                                }

                                if (/^mailto:/i.test(url)) {
                                    return /^mailto:[^@/?#\s]+@[^@/?#\s]+\.[^@/?#\s]+$/i.test(url)
                                        ? url
                                        : null
                                }

                                try {
                                    const parsed = new URL(url)
                                    return ['http:', 'https:'].includes(parsed.protocol)
                                        && parsed.hostname
                                        && !parsed.username
                                        && !parsed.password
                                        ? parsed.href
                                        : null
                                } catch {
                                    return null
                                }
                            },
                            applyLinkOnExit(event) {
                                // Let the URL and optional label be completed together.
                                // Leaving the popover commits once, not on each keystroke.
                                if (this.richElement('richLinkPanel')?.contains(event.relatedTarget)) return
                                this.applyLink()
                            },
                            applyLink() {
                                const editor = this.richShell().__artistRichEditor
                                if (!editor || editor.isDestroyed || !this.linkSelection) return false

                                // Incomplete addresses stay in the input until a valid
                                // Enter, blur or new-tab change. No partial URL is saved.
                                if (!this.linkUrl.trim()) return false
                                const url = this.normalizedLinkUrl()
                                if (!url) {
                                    this.linkInvalid = true
                                    return false
                                }
                                if (this.linkIsExisting && url === this.linkAppliedUrl
                                    && this.linkNewTab === this.linkAppliedNewTab) return false

                                const { from, to } = this.linkSelection
                                let chain = editor.chain().focus().setTextSelection({ from, to })
                                const attrs = { href: url, target: this.linkNewTab ? '_blank' : null }
                                let result = false

                                if (from === to && !this.linkIsExisting) {
                                    const label = this.linkText.trim() || url
                                    result = chain.insertContent({
                                        type: 'text',
                                        text: label,
                                        marks: [{ type: 'link', attrs }],
                                    }).run()
                                } else {
                                    if (from === to && this.linkIsExisting) {
                                        chain = chain.extendMarkRange('link')
                                    }
                                    result = chain.setLink(attrs).run()
                                }

                                if (!result) return false
                                if (from === to && !this.linkIsExisting) {
                                    const label = this.linkText.trim() || url
                                    this.linkSelection = { from, to: from + label.length }
                                }
                                this.linkIsExisting = true
                                this.linkAppliedUrl = url
                                this.linkAppliedNewTab = this.linkNewTab
                                this.linkInvalid = false
                                this.commitEditorChange()
                                return true
                            },
                            constantOpeningId: null,
                            constantSelection: null,
                            openConstantPicker(event) {
                                const editor = event.detail?.editor
                                if (!editor || editor.isDestroyed) return
                                if (this.activeRichPanel === 'constant') {
                                    this.closeRichPanel('constant')
                                    return
                                }
                                const shell = this.richShell()
                                const panel = this.richElement('richConstantPanel')
                                const child = panel?.querySelector('[data-rich-text-constant-picker]')?.closest('[wire\\:id]')
                                if (!shell || !child) return
                                const { from, to } = editor.state.selection
                                shell.__artistRichEditor = editor
                                shell.__artistConstantDoc = editor.state.doc
                                this.constantSelection = { from, to }
                                this.constantOpeningId = crypto.randomUUID()
                                window.Livewire.find(child.getAttribute('wire:id')).$set('openingId', this.constantOpeningId, false)
                                this.openRichPanel('constant', event.detail?.anchor)
                            },
                            insertSelectedConstant(event) {
                                const shell = this.richShell()
                                if (this.activeRichPanel !== 'constant' || !shell?.isConnected
                                    || event.target.closest('.admin-rich-text-editor-shell') !== shell
                                    || event.detail?.opening !== this.constantOpeningId || !this.constantSelection) return
                                const editor = shell.__artistRichEditor
                                if (!editor || editor.isDestroyed || editor.state.doc !== shell.__artistConstantDoc) {
                                    this.closeRichPanel('constant')
                                    return
                                }
                                const content = event.detail.content
                                if (content && editor.chain().insertContentAt(this.constantSelection, content.html ?? content.nodes).run()) {
                                    this.closeRichPanel('constant')
                                    this.commitEditorChange()
                                    editor.commands.focus()
                                }
                            },
                            openSocialIconEditor(event) {
                                const editor = event.detail?.editor
                                if (!editor || editor.isDestroyed) return
                                this.richShell().__artistRichEditor = editor
                                if (this.activeRichPanel === 'social') {
                                    this.closeRichPanel('social')
                                    return
                                }
                                const picker = this.richElement('richSocialPlatform')
                                const color = this.richElement('richSocialBrandColors')
                                if (!picker || !color) return
                                const { from, to } = editor.state.selection
                                const selected = editor.state.doc.nodeAt(from)
                                const existing = selected?.type.name === 'artistSocialIcon'
                                    && to - from === selected.nodeSize ? selected : null
                                picker.value = existing?.attrs.platform ?? ''
                                color.checked = existing?.attrs.brandColors === true
                                this.socialPosition = to
                                this.openRichPanel('social', event.detail?.anchor)
                                if (existing) this.socialInsertedPosition = from
                            },
                            applySocialIcon() {
                                if (this.activeRichPanel !== 'social' || this.socialPosition === null) return
                                const editor = this.richShell().__artistRichEditor
                                const picker = this.richElement('richSocialPlatform')
                                const platform = picker?.value
                                const brandColors = this.richElement('richSocialBrandColors')?.checked === true
                                if (!editor || editor.isDestroyed || !platform
                                    || !Array.from(picker.options).some(option => option.value === platform)) return

                                const from = this.socialInsertedPosition ?? this.socialPosition
                                const existing = this.socialInsertedPosition !== null ? editor.state.doc.nodeAt(from) : null
                                if (this.socialInsertedPosition !== null && existing?.type.name !== 'artistSocialIcon') return
                                if (existing?.attrs.platform === platform && existing.attrs.brandColors === brandColors) return
                                const changed = editor.chain().insertContentAt({
                                    from,
                                    to: from + (existing?.nodeSize ?? 0),
                                }, {
                                    type: 'artistSocialIcon',
                                    attrs: { ...existing?.attrs, platform, brandColors },
                                    marks: existing?.marks.map(mark => mark.toJSON()) ?? [],
                                }).setNodeSelection(from).run()
                                if (!changed) return

                                // Further choices in this opening replace the same icon.
                                // The header check dismisses the picker, not a second save.
                                this.socialInsertedPosition = from
                                this.commitEditorChange()
                            },
                            finishSocialIconEditor() {
                                const editor = this.richShell().__artistRichEditor
                                this.closeRichPanel('social')
                                if (editor && !editor.isDestroyed) editor.view.focus()
                            },
                            removeLink() {
                                const editor = this.richShell().__artistRichEditor
                                if (!editor || editor.isDestroyed || !this.linkSelection) return
                                const result = editor.chain().focus()
                                    .setTextSelection(this.linkSelection)
                                    .extendMarkRange('link')
                                    .unsetLink()
                                    .run()
                                if (result) this.finishLinkEdit()
                            },
                            finishLinkEdit() {
                                this.closeRichPanel('link')
                                this.linkSelection = null
                                this.commitEditorChange()
                            },
                            captionText: '',
                            captionImagePosition: null,
                            openCaptionEditor(event) {
                                const editor = event.detail?.editor
                                const image = editor?.storage?.artistImageLayout?.selected(editor)
                                if (!image) return
                                this.richShell().__artistRichEditor = editor
                                if (this.activeRichPanel === 'caption') {
                                    this.closeRichPanel('caption')
                                    return
                                }

                                this.captionText = image.caption ?? ''
                                this.captionImagePosition = image.position
                                this.openRichPanel('caption', event.detail?.anchor)
                            },
                            applyCaptionOnExit(event) {
                                if (this.richElement('richCaptionPanel')?.contains(event.relatedTarget)) return
                                this.applyCaption()
                            },
                            applyCaption() {
                                const editor = this.richShell().__artistRichEditor
                                if (!editor?.storage?.artistImageLayout || this.captionImagePosition === null) return false
                                const changed = editor.storage.artistImageLayout.setCaption(
                                    editor, this.captionImagePosition, this.captionText
                                )
                                if (changed) this.commitEditorChange()
                                return changed
                            },
                            isAutosavingEditor(shell) {
                                return shell?.closest('.admin-dialog--edit')
                                    || shell?.dataset.adminRichTextPageAutosave === 'true'
                            },
                            dispatchEditorCommit(shell) {
                                if (shell.closest('.admin-dialog--edit')) {
                                    shell.dispatchEvent(new Event('change', { bubbles: true }))
                                } else {
                                    shell.dispatchEvent(new CustomEvent('artist-rich-editor-commit', { bubbles: true }))
                                }
                            },
                            commitEditorChange() {
                                const shell = this.richShell()
                                if (!this.isAutosavingEditor(shell)) return
                                this.$nextTick(() => {
                                    if (shell.isConnected) this.dispatchEditorCommit(shell)
                                })
                            },
                            colorSelection: null,
                            colorValue: '#333333',
                            colorAppliedValue: null,
                            spacingValue: '1.15',
                            spacingNodeType: 'paragraph',
                            spacingSelection: null,
                            // All Rich Text tools share the browser's native
                            // top layer rather than an editor/Stage-bound popup.
                            richPanelRefs() {
                                return {
                                    link: 'richLinkPanel',
                                    social: 'richSocialPanel',
                                    constant: 'richConstantPanel',
                                    color: 'richColorPanel',
                                    spacing: 'richSpacingPanel',
                                    caption: 'richCaptionPanel',
                                    image: 'richImagePicker',
                                }
                            },
                            captionAnchor() {
                                const shell = this.richShell()
                                const editor = shell?.__artistRichEditor
                                const position = this.captionImagePosition
                                if (!editor || editor.isDestroyed || !Number.isInteger(position)
                                    || position < 0 || position >= editor.state.doc.content.size
                                    || editor.state.doc.nodeAt(position)?.type.name !== 'image') return null

                                const image = editor.view.nodeDOM(position)
                                return image instanceof HTMLElement && image.isConnected && shell.contains(image)
                                    ? image : null
                            },
                            visibleRichReference(element) {
                                if (!element?.isConnected || getComputedStyle(element).visibility === 'hidden') return null
                                const bounds = element.getBoundingClientRect()
                                if (bounds.width <= 0 || bounds.height <= 0) return null
                                const scrollport = element.closest('.admin-visual-stage__field-scroll, .fi-modal-content')
                                const area = scrollport?.getBoundingClientRect()
                                const top = Math.max(0, bounds.top, area?.top ?? 0)
                                const bottom = Math.min(window.innerHeight, bounds.bottom, area?.bottom ?? window.innerHeight)
                                const left = Math.max(0, bounds.left, area?.left ?? 0)
                                const right = Math.min(window.innerWidth, bounds.right, area?.right ?? window.innerWidth)
                                return bottom > top && right > left ? { top, bottom, left, right } : null
                            },
                            richPanelReference(anchor) {
                                // Filament's native floating image toolbar hides when focus
                                // leaves it for the caption input. The image remains the
                                // semantic owner even when the button is removed from DOM.
                                const isCaption = this.activeRichPanel === 'caption'
                                const caption = isCaption ? this.visibleRichReference(this.captionAnchor()) : null
                                if (isCaption && !caption) return null

                                if (isCaption ? this.visibleRichReference(anchor) : anchor?.isConnected) {
                                    const toolbar = anchor.closest('.fi-fo-rich-editor-floating-toolbar, .fi-fo-rich-editor-toolbar') ?? anchor
                                    return { bounds: toolbar.getBoundingClientRect(), anchorBounds: anchor.getBoundingClientRect() }
                                }

                                if (!caption) return null
                                // A visible portion of the selected image provides a stable
                                // reference when the vendor toolbar no longer has a box.
                                // Place beside its midpoint, not against a stale rectangle
                                // or outside the owning editor's visible scrollport.
                                const middle = caption.top + (caption.bottom - caption.top) / 2
                                const reference = { top: middle, bottom: middle, left: caption.left }
                                return { bounds: reference, anchorBounds: reference }
                            },
                            positionRichPanel(panel, anchor) {
                                if (!panel?.matches(':popover-open')) return false
                                const reference = this.richPanelReference(anchor)
                                if (!reference) return false
                                // A wrapped toolbar occupies more than the clicked button's row.
                                // Keep every tool reachable while a native panel is open.
                                const { bounds, anchorBounds } = reference
                                const inset = 8
                                const gap = 6
                                const belowTop = Math.max(inset, bounds.bottom + gap)
                                const aboveBottom = Math.min(window.innerHeight - inset, bounds.top - gap)
                                const below = Math.max(0, window.innerHeight - inset - belowTop)
                                const above = Math.max(0, aboveBottom - inset)
                                // scrollHeight includes content hidden by a previous height limit.
                                // Repositioning can therefore expand the same panel again.
                                const naturalHeight = Math.max(panel.offsetHeight,
                                    panel.scrollHeight + panel.offsetHeight - panel.clientHeight)
                                const placeBelow = below >= naturalHeight
                                    || (above < naturalHeight && below >= above)
                                const available = Math.floor(placeBelow ? below : above)
                                if (available <= 0) return false

                                // The shared overflow-y:auto surface scrolls when neither side
                                // fits the entire panel. Never clamp it over the toolbar.
                                panel.style.maxHeight = `min(${available}px, calc(100dvh - 1rem))`
                                const height = panel.getBoundingClientRect().height
                                if (height <= 0 || height > available) return false
                                const width = panel.getBoundingClientRect().width
                                const left = Math.max(inset, Math.min(anchorBounds.left, window.innerWidth - width - inset))
                                panel.style.left = left + 'px'
                                panel.style.top = (placeBelow ? belowTop : aboveBottom - height) + 'px'
                                return true
                            },
                            watchRichPanelGeometry(panel, anchor) {
                                this.stopRichPanelGeometry()
                                const shell = this.richShell()
                                const toolbar = anchor.closest('.fi-fo-rich-editor-floating-toolbar, .fi-fo-rich-editor-toolbar') ?? anchor
                                let frame = null
                                let disposed = false
                                const schedule = () => {
                                    if (disposed || frame !== null || !shell.isConnected || !this.activeRichPanel) return
                                    frame = requestAnimationFrame(() => {
                                        frame = null
                                        if (!disposed && shell.isConnected && this.activeRichPanel) this.repositionRichPanel()
                                    })
                                }
                                const onMorph = ({ el, component }) => {
                                    const root = el ?? component?.el
                                    if (root instanceof Element && (root.contains(shell) || shell.contains(root))) schedule()
                                }
                                // Only an open panel subscribes. Livewire still updates all
                                // descendants of the client-owned native popover root.
                                const unsubscribe = [
                                    window.Livewire.hook('morphed', onMorph),
                                    window.Livewire.hook('island.morphed', onMorph),
                                ]
                                const observer = new ResizeObserver(schedule)
                                observer.observe(toolbar)
                                observer.observe(panel)
                                const caption = this.activeRichPanel === 'caption' ? this.captionAnchor() : null
                                if (caption && caption !== toolbar) observer.observe(caption)
                                shell.__artistRichPanelGeometryCleanup = () => {
                                    disposed = true
                                    unsubscribe.forEach(off => off())
                                    observer.disconnect()
                                    if (frame !== null) cancelAnimationFrame(frame)
                                }
                            },
                            stopRichPanelGeometry() {
                                const shell = this.richShell()
                                shell?.__artistRichPanelGeometryCleanup?.()
                                if (shell) delete shell.__artistRichPanelGeometryCleanup
                            },
                            destroy() {
                                this.stopRichPanelGeometry()
                            },
                            repositionRichPanel() {
                                if (!this.activeRichPanel) return
                                const anchor = this.richPanelAnchor
                                if (this.activeRichPanel !== 'caption') {
                                    if (!anchor?.isConnected) { this.closeRichPanel(); return }
                                    const scrollport = anchor.closest('.admin-visual-stage__field-scroll, .fi-modal-content')
                                    if (scrollport) {
                                        const bounds = anchor.getBoundingClientRect()
                                        const area = scrollport.getBoundingClientRect()
                                        if (bounds.bottom <= area.top || bounds.top >= area.bottom) {
                                            this.closeRichPanel()
                                            return
                                        }
                                    }
                                }
                                const panel = this.richElement(this.richPanelRefs()[this.activeRichPanel])
                                if (panel?.matches(':popover-open') && !this.positionRichPanel(panel, anchor)) {
                                    this.closeRichPanel()
                                }
                            },
                            openRichPanel(kind, anchor) {
                                this.closeRichPanel()
                                this.activeRichPanel = kind
                                this.richPanelAnchor = anchor ?? this.richShell()
                                this.$nextTick(async () => {
                                    if (this.activeRichPanel !== kind) return
                                    const panel = this.richElement(this.richPanelRefs()[kind])
                                    if (!panel) return
                                    panel.style.visibility = 'hidden'
                                    panel.showPopover()
                                    const positioned = this.positionRichPanel(panel, this.richPanelAnchor)
                                    panel.style.visibility = ''
                                    if (!positioned) {
                                        this.closeRichPanel(kind)
                                        return
                                    }
                                    this.watchRichPanelGeometry(panel, this.richPanelAnchor)
                                    if (kind === 'link') {
                                        this.richElement('richLinkUrl')?.focus({ preventScroll: true })
                                    }
                                    if (kind === 'social') this.richElement('richSocialPlatform')?.focus({ preventScroll: true })
                                    if (kind === 'constant') panel.querySelector('.fi-select-input-btn')?.click()
                                    if (kind === 'caption') this.richElement('richCaptionInput')?.focus({ preventScroll: true })
                                    if (kind === 'color' || kind === 'spacing') panel.focus({ preventScroll: true })
                                    if (kind === 'image') {
                                        const opening = this.imageOpeningId
                                        const key = panel.dataset.richTextPopoverKey
                                        const ready = await this.$wire.callSchemaComponentMethod(key, 'beginStorageSelection', { opening })
                                        if (ready && this.activeRichPanel === 'image' && this.imageOpeningId === opening) {
                                            panel.querySelector('.fi-select-input-btn')?.click()
                                        }
                                    }
                                })
                            },
                            closeRichPanel(kind = null) {
                                if (kind !== null && kind !== this.activeRichPanel) return
                                if (this.activeRichPanel === null) return
                                this.stopRichPanelGeometry()
                                const panel = this.richElement(this.richPanelRefs()[this.activeRichPanel])
                                if (this.activeRichPanel === 'image') {
                                    const opening = this.imageOpeningId
                                    const key = panel?.dataset.richTextPopoverKey
                                    this.imageOpeningId = null
                                    if (opening && key) this.$wire.callSchemaComponentMethod(key, 'endStorageSelection', { opening })
                                    const picker = panel?.querySelector('.admin-media-picker')
                                    const media = picker ? window.Alpine?.$data(picker) : null
                                    if (media?.isOpen) media.closePicker()
                                    const input = panel?.querySelector('.fi-select-input')
                                    const select = input ? window.Alpine?.$data(input)?.select : null
                                    if (select?.isOpen) select.closeDropdown()
                                }
                                if (this.activeRichPanel === 'constant') {
                                    this.constantOpeningId = null
                                    this.constantSelection = null
                                    const input = panel?.querySelector('.fi-select-input')
                                    const select = input ? window.Alpine?.$data(input)?.select : null
                                    if (select?.isOpen) select.closeDropdown()
                                }
                                if (this.activeRichPanel === 'social') {
                                    this.socialPosition = null
                                    this.socialInsertedPosition = null
                                }
                                if (this.activeRichPanel === 'caption') this.captionImagePosition = null
                                if (panel?.matches(':popover-open')) panel.hidePopover()
                                this.richPanelAnchor = null
                                this.activeRichPanel = null
                            },
                            openColorEditor(event) {
                                const editor = event.detail?.editor
                                if (!editor || editor.isDestroyed) return
                                this.richShell().__artistRichEditor = editor
                                if (this.activeRichPanel === 'color') { this.closeRichPanel('color'); return }
                                const selection = editor.state.selection
                                const current = editor.getAttributes('textColor')['data-color']
                                this.colorSelection = { from: selection.from, to: selection.to }
                                this.colorValue = /^#[0-9a-f]{6}$/i.test(current ?? '') ? current : '#333333'
                                this.colorAppliedValue = /^#[0-9a-f]{6}$/i.test(current ?? '') ? current.toLowerCase() : null
                                this.openRichPanel('color', event.detail?.anchor)
                            },
                            applyTextColor(clear = false) {
                                const editor = this.richShell().__artistRichEditor
                                if (!editor || editor.isDestroyed || !this.colorSelection) return
                                const value = this.colorValue.trim().toLowerCase()
                                if (!clear && !/^#[0-9a-f]{6}$/.test(value)) return
                                if ((clear && this.colorAppliedValue === null)
                                    || (!clear && this.colorAppliedValue === value)) return
                                let chain = editor.chain().focus().setTextSelection(this.colorSelection)
                                if (this.colorSelection.from === this.colorSelection.to) {
                                    chain = chain.extendMarkRange('textColor')
                                }
                                const changed = clear ? chain.unsetTextColor().run()
                                    : chain.setTextColor({ color: value }).run()
                                if (changed) {
                                    this.colorAppliedValue = clear ? null : value
                                    this.commitEditorChange()
                                }
                            },
                            openSpacingEditor(event) {
                                const editor = event.detail?.editor
                                if (!editor || editor.isDestroyed) return
                                this.richShell().__artistRichEditor = editor
                                if (this.activeRichPanel === 'spacing') { this.closeRichPanel('spacing'); return }
                                this.spacingNodeType = editor.isActive('heading') ? 'heading' : 'paragraph'
                                this.spacingSelection = {
                                    from: editor.state.selection.from,
                                    to: editor.state.selection.to,
                                }
                                this.spacingValue = editor.getAttributes(this.spacingNodeType).artistSpacing ?? '1.15'
                                this.openRichPanel('spacing', event.detail?.anchor)
                            },
                            applySpacing() {
                                const editor = this.richShell().__artistRichEditor
                                if (!editor || editor.isDestroyed || !this.spacingSelection) return
                                const { from, to } = this.spacingSelection
                                const changed = editor.chain().focus()
                                    .setTextSelection({ from, to })
                                    .updateAttributes(this.spacingNodeType, {
                                        artistSpacing: this.spacingValue,
                                    }).run()
                                if (changed) {
                                    this.closeRichPanel('spacing')
                                    this.spacingSelection = null
                                    this.commitEditorChange()
                                }
                            },
                            onRichEditorFocusOut(event) {
                                const shell = this.richShell()
                                if (!this.isAutosavingEditor(shell)) return
                                if (event.relatedTarget) {
                                    if (!shell.contains(event.relatedTarget)) this.dispatchEditorCommit(shell)
                                    return
                                }
                                this.$nextTick(() => {
                                    if (!shell.isConnected || shell.contains(document.activeElement)) return
                                    this.dispatchEditorCommit(shell)
                                })
                            },
                            toggleImagePicker(event) {
                                if (this.activeRichPanel === 'image') {
                                    this.closeRichPanel('image')
                                    return
                                }
                                const trigger = event.target.closest('.fi-fo-rich-editor-tool')
                                const editor = event.detail?.editor
                                if (!trigger || !editor || editor.isDestroyed) return
                                this.richShell().__artistRichEditor = editor
                                this.openRichPanel('image', trigger)
                                this.imageOpeningId = crypto.randomUUID()
                                const picker = this.richElement('richImagePicker')?.querySelector('[data-rich-text-media-picker]')
                                const child = picker?.closest('[wire\\:id]')
                                if (!child) { this.closeRichPanel('image'); return }
                                window.Livewire.find(child.getAttribute('wire:id')).$set('openingId', this.imageOpeningId, false)
                            },
                            async insertSelectedImage(event) {
                                const shell = this.richShell()
                                if (this.activeRichPanel !== 'image' || !shell?.isConnected
                                    || event.target.closest('.admin-rich-text-editor-shell') !== shell
                                    || event.detail?.opening !== this.imageOpeningId) return
                                const opening = this.imageOpeningId
                                const key = this.richElement('richImagePicker')?.dataset.richTextPopoverKey
                                if (!key) return
                                const attributes = await this.$wire.callSchemaComponentMethod(key, 'validateStorageImage', {
                                    payload: event.detail.payload, opening,
                                })
                                const editor = shell.__artistRichEditor
                                if (!attributes || !shell.isConnected || this.activeRichPanel !== 'image'
                                    || this.imageOpeningId !== opening || !editor || editor.isDestroyed) return
                                if (editor.chain().focus().insertContent({ type: 'image', attrs: attributes }).run()) {
                                    this.commitEditorChange()
                                    this.closeRichPanel('image')
                                }
                            },
                        }
                        JS,
                    // One shared blur-to-change bridge, including image tools.
                    // A focus change inside the editor/picker never commits.
                    // The focus check runs after Alpine's state update without
                    // a timer, but only when the editor genuinely loses focus.
                    'x-on:focusout' => 'onRichEditorFocusOut($event)',
                    'x-on:artist-rich-link-toggle' => 'openLinkEditor($event)',
                    'x-on:artist-rich-social-toggle' => 'openSocialIconEditor($event)',
                    'x-on:artist-rich-constant-toggle' => 'openConstantPicker($event)',
                    'x-on:artist-rich-constant-selected' => 'insertSelectedConstant($event)',
                    'x-on:artist-rich-color-toggle' => 'openColorEditor($event)',
                    'x-on:artist-rich-spacing-toggle' => 'openSpacingEditor($event)',
                    'x-on:artist-rich-image-changed' => 'commitEditorChange()',
                    'x-on:artist-rich-content-changed' => 'commitEditorChange()',
                    'x-on:artist-rich-caption-toggle' => 'openCaptionEditor($event)',
                    'x-on:artist-rich-image-toggle' => 'toggleImagePicker($event)',
                    'x-on:artist-rich-media-selected' => 'insertSelectedImage($event)',
                    'x-on:keydown.escape.capture.window' => 'if (activeRichPanel !== null) { $event.preventDefault(); $event.stopImmediatePropagation(); closeRichPanel() }',
                    'x-on:scroll.window.capture' => 'if (activeRichPanel !== null) repositionRichPanel()',
                    'x-on:resize.window' => 'if (activeRichPanel !== null) repositionRichPanel()',
                ])
                ->columnSpanFull(),
        ];
    }
}
