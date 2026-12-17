<?php

use App\Http\Controllers\AdminInvitationController;
use App\Http\Controllers\AdminMediaController;
use App\Http\Controllers\AdminResumableMediaUploadController;
use App\Http\Controllers\PublicAnalyticsPreferenceController;
use App\Http\Controllers\PublicArtworkController;
use App\Http\Controllers\PublicContactController;
use App\Http\Controllers\PublicHomeController;
use App\Http\Controllers\PublicLegalController;
use App\Http\Controllers\PublicMediaController;
use App\Http\Controllers\PublicSeoController;
use App\Http\Controllers\PublicSiteSectionController;
use App\Http\Controllers\StagedArtworkPreviewController;
use App\Http\Controllers\StagedJournalPreviewController;
use App\Http\Middleware\AuthenticateAdminSession;
use App\Http\Middleware\EnforcePublicSiteGate;
use App\Http\Middleware\ProtectArtistPreview;
use Illuminate\Support\Facades\Route;
use Livewire\Mechanisms\FrontendAssets\FrontendAssets;

Route::get('/admin/invitations/accept', [AdminInvitationController::class, 'show'])->name('admin.invitation.show');
Route::post('/admin/invitations/accept', [AdminInvitationController::class, 'accept'])
    ->middleware('throttle:10,1')->name('admin.invitation.accept');

Route::get('/', [PublicHomeController::class, 'show'])->name('home');
Route::get('/legal', PublicLegalController::class)->name('legal');
Route::post('/analytics-preference', PublicAnalyticsPreferenceController::class)
    ->middleware('throttle:30,1')
    ->name('analytics.preference');
Route::post('/contact', [PublicContactController::class, 'submit'])
    ->middleware([EnforcePublicSiteGate::class, 'throttle:public-contact'])
    ->name('contact.submit');
Route::get('/sitemap.xml', [PublicSeoController::class, 'sitemap'])->name('seo.sitemap');
Route::get('/robots.txt', [PublicSeoController::class, 'robots'])->name('seo.robots');
Route::get('/.well-known/tdmrep.json', [PublicSeoController::class, 'tdmReservation'])->name('seo.tdm-reservation');

// The public Blade shell has a strict no-unsafe-eval CSP. Livewire's
// ordinary bundle remains unchanged for Filament; only this asset endpoint
// serves Livewire 4's CSP-safe frontend for public wire:navigate.
Route::get('/site-assets/livewire-csp.js', static function () {
    // Do not leak a request-local setting into a long-lived PHP worker or
    // the Admin panel's normal Alpine bundle.
    $previous = config('livewire.csp_safe', false);

    try {
        config()->set('livewire.csp_safe', true);

        return app(FrontendAssets::class)->returnJavaScriptAsFile();
    } finally {
        config()->set('livewire.csp_safe', $previous);
    }
})->name('public.livewire.csp');

Route::middleware([AuthenticateAdminSession::class, ProtectArtistPreview::class])
    ->prefix('preview')
    ->name('preview.')
    ->group(function (): void {
        Route::get('/', [PublicHomeController::class, 'show'])->name('home');
        Route::get('/legal', PublicLegalController::class)->name('legal');
        Route::get('/media/original/{mediaAsset}/{revision?}', [AdminMediaController::class, 'original'])->where('revision', '[a-f0-9]{64}')->name('media.original');
        Route::get('/media/variant/{mediaVariant}/{revision?}', [AdminMediaController::class, 'variant'])->where('revision', '[a-f0-9]{64}')
            ->name('media.variant');
        Route::get('/gallery-stage/{gallery}/{token}', [StagedArtworkPreviewController::class, 'show'])
            ->whereNumber('gallery')->where('token', '[A-Za-z0-9]+')->name('gallery.staged-artwork');
        Route::get('/journal-stage/{section}/{token}', [StagedJournalPreviewController::class, 'show'])
            ->whereNumber('section')->where('token', '[A-Za-z0-9]+')->name('journal.staged-entry');
        Route::get('/custom-page-stage/{section}/{token}', [PublicSiteSectionController::class, 'stagedCustomPage'])
            ->whereNumber('section')->where('token', '[A-Za-z0-9]+')->name('custom-page.staged-component');
        Route::get('/artworks/{slug}', [PublicArtworkController::class, 'show'])->name('artworks.show');
        Route::get('/journal-entries/{slug}', [PublicSiteSectionController::class, 'homeJournalEntry'])
            ->where('slug', '[a-z0-9]+(?:-[a-z0-9]+)*')
            ->name('home.journal.show');
        Route::get('/{section}/{slug}', [PublicSiteSectionController::class, 'journalEntry'])
            ->where(['section' => '[a-z0-9]+(?:-[a-z0-9]+)*', 'slug' => '[a-z0-9]+(?:-[a-z0-9]+)*'])
            ->name('journal.show');
        Route::get('/{section}', [PublicSiteSectionController::class, 'show'])
            ->where('section', '[a-z0-9]+(?:-[a-z0-9]+)*')
            ->name('site.section');
    });

// Authenticated, CSRF-protected private staging. Each request contains at most
// one 16 MiB chunk. Durable identity, offset and quota checks live in the service.
Route::prefix('admin/media-upload')
    ->middleware(['auth', AuthenticateAdminSession::class])
    ->name('admin.media-upload.')
    ->group(function (): void {
        Route::post('/start', [AdminResumableMediaUploadController::class, 'start'])->name('start');
        Route::post('/failure', [AdminResumableMediaUploadController::class, 'reportFailure'])
            ->middleware('throttle:30,1')->name('failure');
        Route::post('/{id}/chunk', [AdminResumableMediaUploadController::class, 'chunk'])
            ->whereUuid('id')->name('chunk');
        Route::post('/{id}/finish', [AdminResumableMediaUploadController::class, 'finish'])
            ->whereUuid('id')->name('finish');
        Route::get('/{id}/status', [AdminResumableMediaUploadController::class, 'status'])
            ->whereUuid('id')->name('status');
        Route::post('/{id}/cancel', [AdminResumableMediaUploadController::class, 'cancel'])
            ->whereUuid('id')->name('cancel');
    });

Route::middleware(AuthenticateAdminSession::class)->group(function (): void {
    Route::get('/admin/media-preview/original/{mediaAsset}', [AdminMediaController::class, 'original'])
        ->name('admin.media.original');
    Route::get('/admin/media-preview/variant/{mediaVariant}', [AdminMediaController::class, 'variant'])
        ->name('admin.media.variant');
    Route::get('/admin/media-download/original/{mediaAsset}', [AdminMediaController::class, 'download'])
        ->name('admin.media.download');
    Route::get('/admin/media-download/selected', [AdminMediaController::class, 'downloadSelected'])
        ->name('admin.media.download-selected');
});

Route::get('/media/original/{mediaAsset}/{revision?}', [PublicMediaController::class, 'original'])->where('revision', '[a-f0-9]{64}')->name('media.original');
Route::get('/media/variant/{mediaVariant}/{revision?}', [PublicMediaController::class, 'variant'])->where('revision', '[a-f0-9]{64}')
    ->name('media.variant');

Route::middleware(EnforcePublicSiteGate::class)->group(function (): void {
    Route::get('/artworks/{slug}', [PublicArtworkController::class, 'show'])->name('artworks.show');
    Route::get('/journal-entries/{slug}', [PublicSiteSectionController::class, 'homeJournalEntry'])
        ->where('slug', '[a-z0-9]+(?:-[a-z0-9]+)*')
        ->name('home.journal.show');
    Route::get('/{section}/{slug}', [PublicSiteSectionController::class, 'journalEntry'])
        ->where(['section' => '[a-z0-9]+(?:-[a-z0-9]+)*', 'slug' => '[a-z0-9]+(?:-[a-z0-9]+)*'])
        ->name('journal.show');
    Route::get('/{section}', [PublicSiteSectionController::class, 'show'])
        ->where('section', '[a-z0-9]+(?:-[a-z0-9]+)*')
        ->name('site.section');
});
