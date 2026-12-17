<?php

namespace App\Domain\Content;

use App\Domain\Media\PublicMedia;
use App\Models\MediaAsset;
use App\Models\MediaVariant;
use App\Models\PublicContentSetting;

final class PublicSiteContext
{
    public function __construct(
        private readonly PublicNavigationService $navigation,
        private readonly PublicMedia $media,
        private readonly SitePreviewContext $preview,
    ) {}

    /** @return array{navigationVisible:bool,navigationFullWidth:bool,pageFullWidth:bool,footerSettings:?PublicContentSetting,navigationItems:list<array<string,mixed>>,faviconVariant:?MediaVariant,isPreview:bool,homeUrl:string,publicFrameStyle:string,publicBackgroundCss:?string,publicMenuBackgroundCss:?string,publicContentBackgroundCss:?string,publicLayoutCss:array{shell:string,art:string,padding:string,paddingRatio:string},publicScrollbarCss:array{width:string,color:string,variant:string,thumb:string,track:string,arrows:bool},publicHeaderVisible:bool,publicHeaderText:string,publicMenuAlignment:string,publicHeaderAlignment:string,publicHeaderMobileAlignment:string,publicHeaderPosition:string,publicHeaderCaps:string,publicHeaderColor:?string,publicHeaderGradientCss:?string,publicHeaderSize:string,publicHeaderMinSize:string,publicHeaderDivider:string,publicHeaderDividerColor:?string,publicHeaderDividerGradientCss:?string,publicHeaderAutoScale:bool,publicPageTransparent:bool} */
    public function layoutData(): array
    {
        $settings = PublicContentSetting::general();
        $asset = $settings->faviconMediaAsset()->first();
        $faviconVariant = null;

        if ($asset instanceof MediaAsset && $asset->getAttribute('state') === 'available') {
            $faviconVariant = $this->media->thumbnailVariantForAsset($asset);
        }

        return [
            'navigationVisible' => $settings->navigation_visible ?? true,
            'navigationFullWidth' => $settings->navigation_width === 'full',
            'pageFullWidth' => $settings->page_width === 'full',
            'footerSettings' => $settings->footer_enabled ? $settings : null,
            'navigationItems' => ($settings->navigation_visible ?? true)
                ? $this->navigation->items()->values()->all()
                : [],
            'faviconVariant' => $faviconVariant,
            'isPreview' => $this->preview->active(),
            'homeUrl' => $this->preview->homeUrl(),
            'publicFrameStyle' => PublicAppearance::frameStyle($settings->getAttribute('frame_style'), fromStorage: true),
            'publicBackgroundCss' => PublicAppearance::backgroundCss($settings),
            'publicMenuBackgroundCss' => PublicAppearance::surfaceCss($settings, 'menu_background'),
            'publicContentBackgroundCss' => PublicAppearance::surfaceCss($settings, 'page_background'),
            'publicLayoutCss' => PublicAppearance::layoutCss($settings),
            'publicScrollbarCss' => PublicAppearance::scrollbarCss($settings),
            'publicHeaderVisible' => $settings->getAttribute('header_name_visible') === null ? true : (bool) $settings->getAttribute('header_name_visible'),
            'publicHeaderText' => PublicAppearance::headerText($settings->getAttribute('header_name_text')),
            'publicMenuAlignment' => PublicAppearance::menuAlignment($settings->getAttribute('menu_alignment')),
            'publicHeaderAlignment' => PublicAppearance::presentedHeaderAlignment($settings->getAttribute('header_name_alignment'), $settings->getAttribute('header_name_position')),
            'publicHeaderMobileAlignment' => PublicAppearance::headerAlignment($settings->getAttribute('header_name_mobile_alignment'), 'header_name_mobile_alignment'),
            'publicHeaderPosition' => PublicAppearance::headerPosition($settings->getAttribute('header_name_position')),
            'publicHeaderCaps' => PublicAppearance::headerCaps($settings->getAttribute('header_name_caps')),
            'publicHeaderColor' => PublicAppearance::solidColorOverride($settings, 'header_name'),
            'publicHeaderGradientCss' => PublicAppearance::titleGradientCss($settings),
            'publicHeaderSize' => PublicAppearance::normalizeTitleSize($settings->getAttribute('header_name_size')).'px',
            'publicHeaderMinSize' => PublicAppearance::normalizeTitleMinSize($settings->getAttribute('header_name_min_size')).'px',
            'publicHeaderDivider' => PublicAppearance::headerDivider($settings->getAttribute('header_divider_mode')),
            'publicHeaderDividerColor' => PublicAppearance::solidColorOverride($settings, 'header_divider_paint'),
            'publicHeaderDividerGradientCss' => PublicAppearance::dividerGradientCss($settings),
            'publicHeaderAutoScale' => $settings->getAttribute('header_name_auto_scale') === null ? true : (bool) $settings->getAttribute('header_name_auto_scale'),
            'publicPageTransparent' => PublicAppearance::normalizeMode($settings->getAttribute('page_background_mode'), 'page_background_mode') === PublicAppearance::MODE_TRANSPARENT,
        ];
    }
}
