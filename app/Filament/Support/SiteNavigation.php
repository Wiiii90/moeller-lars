<?php

namespace App\Filament\Support;

use App\Models\SiteSection;
use Filament\Navigation\NavigationItem;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;

use function Filament\Support\original_request;

final class SiteNavigation
{
    public function __construct(
        private readonly SiteNodePresentation $presentation,
    ) {}

    /** @return array<NavigationItem> */
    public function items(): array
    {
        /** @var EloquentCollection<int, SiteSection> $sections */
        // The admin tree is an editorial workspace, not the public menu.
        // Newly created drafts and pages excluded from public navigation must
        // remain accessible here immediately after their Pages mutation.
        $sections = SiteSection::query()
            ->with('customPageSetting')
            ->orderBy('position')
            ->orderBy('id')
            ->get();

        /** @var array<int, list<SiteSection>> $childrenByParent */
        $childrenByParent = [];
        foreach ($sections as $section) {
            $parentId = $section->getAttribute('parent_id');
            if (is_numeric($parentId)) {
                $childrenByParent[(int) $parentId][] = $section;
            }
        }

        // The module's Page is a real SiteSection, so the existing Admin
        // navigation hierarchy is the single source of its editor position.
        // Only component-owned child Pages use dotted connector geometry.
        $componentPageIds = [];
        foreach ($sections as $owner) {
            $settings = $owner->getRelationValue('customPageSetting');
            if (! $settings instanceof \App\Models\CustomPageSetting) {
                continue;
            }
            foreach ($settings->components() as $block) {
                if (in_array($block['type'] ?? null, \App\Models\CustomPageSetting::EMBEDDED_COMPONENT_TYPES, true)
                    && is_numeric($block['page_id'] ?? null)) {
                    $componentPageIds[(int) $block['page_id']] = (int) $owner->getKey();
                }
            }
        }

        $items = [];
        foreach ($sections as $section) {
            if ($section->getAttribute('parent_id') === null) {
                $items[] = $this->item($section, $childrenByParent, $componentPageIds, 0);
            }
        }

        return $items;
    }

    /** @param array<int, list<SiteSection>> $childrenByParent */
    private function item(SiteSection $section, array $childrenByParent, array $componentPageIds, int $depth): NavigationItem
    {
        $type = $section->nodeType();
        $label = trim((string) ($section->getAttribute('navigation_label') ?: $section->getAttribute('title')));
        $children = $childrenByParent[(int) $section->getKey()] ?? [];
        $url = $this->presentation->workspaceUrl($section);

        $item = NavigationItem::make($label)
            ->key('site-section-'.$section->getKey())
            ->icon($section->isHome() ? AdminIcon::Home : $this->presentation->icon($type))
            ->url($url)
            ->isActiveWhen(fn (): bool => $this->branchIsActive($section, $childrenByParent))
            ->extraAttributes([
                'data-admin-site-section' => (string) $section->getKey(),
                'data-admin-site-section-depth' => (string) $depth,
                'data-admin-site-section-type' => $type->value,
                'data-admin-component-page' => isset($componentPageIds[(int) $section->getKey()])
                    && $componentPageIds[(int) $section->getKey()]
                        === (int) $section->getAttribute('parent_id') ? 'true' : 'false',
                'data-admin-tree-branch' => $children === [] ? 'false' : 'true',
            ]);

        if ($children !== []) {
            $item->childItems(array_map(
                fn (SiteSection $child): NavigationItem => $this->item($child, $childrenByParent, $componentPageIds, $depth + 1),
                $children,
            ));
        }

        return $item;
    }

    /** @param array<int, list<SiteSection>> $childrenByParent */
    private function branchIsActive(SiteSection $section, array $childrenByParent): bool
    {
        if ($this->urlIsActive($this->presentation->workspaceUrl($section))) {
            return true;
        }

        foreach ($childrenByParent[(int) $section->getKey()] ?? [] as $child) {
            if ($this->branchIsActive($child, $childrenByParent)) {
                return true;
            }
        }

        return false;
    }

    private function urlIsActive(?string $url): bool
    {
        if ($url === null) {
            return false;
        }

        $target = parse_url($url);
        $targetPath = $target['path'] ?? null;
        if (! is_string($targetPath) || $targetPath === '') {
            return false;
        }

        $request = original_request();
        $requestPath = '/'.ltrim($request->path(), '/');
        if (rtrim($requestPath, '/') !== rtrim($targetPath, '/')) {
            return false;
        }

        $query = [];
        if (isset($target['query'])) {
            parse_str($target['query'], $query);
        }

        foreach ($query as $key => $value) {
            if ((string) $request->query((string) $key) !== (string) $value) {
                return false;
            }
        }

        return true;
    }
}
