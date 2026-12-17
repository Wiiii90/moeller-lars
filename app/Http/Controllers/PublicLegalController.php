<?php

namespace App\Http\Controllers;

use App\Domain\Content\PublicLegalContent;
use App\Models\PublicContentSetting;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;

final class PublicLegalController extends Controller
{
    public function __invoke(Request $request): View
    {
        $settings = PublicContentSetting::general();
        $preview = $request->routeIs('preview.legal');
        abort_if(! $preview && ! PublicLegalContent::pageIsPublished($settings), 404);

        $complete = PublicLegalContent::pageLocales($settings, preview: $preview);

        $locale = PublicLegalContent::resolvePageLocale($complete, $request->query('lang'));
        $sections = PublicLegalContent::pageSections($settings, $locale);

        return view('pages.legal', [
            'legalLocale' => $locale,
            'legalLocales' => $complete,
            'legalHeading' => PublicLegalContent::label('heading', $locale),
            'legalSections' => $sections,
            'legalEmail' => $settings->public_email,
        ]);
    }
}
