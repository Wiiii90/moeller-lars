<?php

namespace App\Domain\Content;

use App\Domain\Admin\AdminAuditService;
use App\Models\BlogPost;
use App\Models\CustomPageModule;
use App\Models\SiteSection;
use App\Models\User;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use DateTimeInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Throwable;

final class BlogEditorialService
{
    public function __construct(
        private readonly AdminAuditService $audit,
        private readonly SafeRichTextRenderer $richText,
        private readonly JournalEntryOrderService $order,
        private readonly JournalEntryMediaService $media,
    ) {}

    public function create(array $data): BlogPost
    {
        $actor = $this->audit->requireActor();
        $validated = $this->validate($data);

        return DB::transaction(fn (): BlogPost => $this->createValidated($validated, $data, $actor));
    }

    public function createDraft(array $data): BlogPost
    {
        $actor = $this->audit->requireActor();
        $moduleId = $this->moduleId($data['custom_page_module_id'] ?? null);
        $sectionId = $moduleId === null
            ? $this->journalSectionId($data['site_section_id'] ?? null) : null;

        return DB::transaction(function () use ($data, $sectionId, $moduleId, $actor): BlogPost {
            $payload = $data;
            $payload['site_section_id'] = $sectionId;
            $payload['custom_page_module_id'] = $moduleId;
            $payload['state'] = 'draft';
            $payload['position'] = $moduleId === null
                ? $this->order->nextPosition(new BlogPost, $sectionId)
                : ((int) BlogPost::query()->where('custom_page_module_id', $moduleId)->max('position')) + 1;
            $payload['published_at'] = null;
            $payload['scheduled_at'] = null;

            return $this->createValidated($this->validate($payload), $payload, $actor);
        });
    }

    public function update(BlogPost $post, array $data): BlogPost
    {
        $actor = $this->audit->requireActor();
        $data['site_section_id'] = $post->getAttribute('site_section_id');
        $data['custom_page_module_id'] = $post->getAttribute('custom_page_module_id');
        $data['gallery_presentation'] ??= $post->galleryPresentation();
        $data['image_viewer_enabled'] ??= (bool) $post->getAttribute('image_viewer_enabled');
        $validated = $this->validate($data, (int) $post->getKey());

        return DB::transaction(function () use ($post, $data, $validated, $actor): BlogPost {
            /** @var BlogPost $fresh */
            $fresh = BlogPost::query()->whereKey($post->getKey())->lockForUpdate()->firstOrFail();
            if ((int) ($validated['site_section_id'] ?? 0) !== (int) ($fresh->getAttribute('site_section_id') ?? 0)
                || (int) ($validated['custom_page_module_id'] ?? 0) !== (int) ($fresh->getAttribute('custom_page_module_id') ?? 0)) {
                throw ValidationException::withMessages(['site_section_id' => 'Move posts between Journals through an explicit editorial workflow.']);
            }

            $fresh->fill($validated);
            $mediaChanged = $this->hasStructuredMediaInput($data)
                ? $this->media->syncStructuredMedia($fresh, $data)
                : false;
            $this->media->reconcileCarouselPresentation($fresh);
            $this->prepareLifecycle($fresh);
            $rowChanged = $fresh->isDirty();
            if ($rowChanged) {
                $fresh->save();
            }
            if ($rowChanged || $mediaChanged) {
                $this->audit->record($actor, 'blog_post.updated', 'blog_post', $fresh->getKey());
            }

            return $fresh->fresh(['mediaUsages.mediaAsset']);
        });
    }

    public function publish(BlogPost $post): BlogPost
    {
        $actor = $this->audit->requireActor();

        return DB::transaction(function () use ($post, $actor): BlogPost {
            $fresh = $this->locked($post);
            $state = (string) $fresh->getAttribute('state');
            if ($state === 'published') {
                return $fresh;
            }
            if (! in_array($state, ['draft', 'scheduled', 'unpublished'], true)) {
                throw ValidationException::withMessages(['state' => 'Restore this post to draft before publishing it again.']);
            }
            $fresh->setAttribute('state', 'published');
            $fresh->setAttribute('scheduled_at', null);
            $this->prepareLifecycle($fresh);
            $fresh->save();
            $this->audit->record($actor, 'blog_post.published', 'blog_post', $fresh->getKey());

            return $fresh->fresh(['mediaUsages.mediaAsset']);
        });
    }

    public function schedule(BlogPost $post, mixed $scheduledAt): BlogPost
    {
        $actor = $this->audit->requireActor();
        $date = $this->dateTime($scheduledAt, 'scheduled_at');
        if (! $date instanceof CarbonImmutable || ! $date->isFuture()) {
            throw ValidationException::withMessages(['scheduled_at' => 'Scheduled publication must be in the future.']);
        }

        return DB::transaction(function () use ($post, $date, $actor): BlogPost {
            $fresh = $this->locked($post);
            $state = (string) $fresh->getAttribute('state');
            if (! in_array($state, ['draft', 'scheduled', 'unpublished'], true)) {
                throw ValidationException::withMessages(['state' => 'Only draft, scheduled or unpublished posts can be scheduled.']);
            }
            $fresh->setAttribute('state', 'scheduled');
            $fresh->setAttribute('scheduled_at', $date);
            $this->prepareLifecycle($fresh);
            $fresh->save();
            $this->audit->record($actor, 'blog_post.scheduled', 'blog_post', $fresh->getKey());

            return $fresh->fresh(['mediaUsages.mediaAsset']);
        });
    }

    public function unpublish(BlogPost $post): BlogPost
    {
        return $this->transition($post, 'unpublished', 'unpublished', onlyFrom: 'published');
    }

    public function archive(BlogPost $post): BlogPost
    {
        return $this->transition($post, 'archived', 'archived');
    }

    public function restoreDraft(BlogPost $post): BlogPost
    {
        return $this->transition($post, 'draft', 'restored_to_draft', onlyFrom: ['scheduled', 'unpublished', 'archived']);
    }

    public function canMove(BlogPost $post, string $direction): bool
    {
        return $this->order->canMove($post, $direction);
    }

    public function move(BlogPost $post, string $direction): bool
    {
        return $this->order->move($post, $direction);
    }

    public function delete(BlogPost $post): void
    {
        $actor = $this->audit->requireActor();
        DB::transaction(function () use ($post, $actor): void {
            $fresh = $this->locked($post);
            if (in_array((string) $fresh->getAttribute('state'), ['published', 'scheduled'], true)) {
                throw ValidationException::withMessages(['post' => 'Unpublish or cancel the schedule before deleting this Blog post.']);
            }
            $postId = (int) $fresh->getKey();
            $sectionId = $fresh->getAttribute('site_section_id');
            $fresh->delete();
            if ($fresh->getAttribute('custom_page_module_id') === null) {
                $this->order->compactAfterDeletion($fresh);
            }
            $this->audit->record(
                $actor, 'blog_post.deleted', 'blog_post', $postId,
                $sectionId === null ? [] : ['site_section_id' => (int) $sectionId],
            );
        });
    }

    /** @return Builder<BlogPost> */
    public static function publicQuery(): Builder
    {
        return BlogPost::query()->publiclyVisible();
    }

    private function createValidated(array $validated, array $editorData, User $actor): BlogPost
    {
        $post = new BlogPost;
        $post->fill($validated);
        $this->prepareLifecycle($post, validateMedia: false);
        $post->save();
        if ($this->hasStructuredMediaInput($editorData)) {
            $this->media->syncStructuredMedia($post, $editorData);
        }
        if ($this->media->reconcileCarouselPresentation($post)) {
            $post->save();
        }
        if (in_array((string) $post->getAttribute('state'), ['published', 'scheduled'], true)) {
            $this->media->assertPublicReady($post);
        }
        $sectionId = $post->getAttribute('site_section_id');
        $this->audit->record(
            $actor, 'blog_post.created', 'blog_post', $post->getKey(),
            $sectionId === null ? [] : ['site_section_id' => (int) $sectionId],
        );

        return $post->fresh(['mediaUsages.mediaAsset']);
    }

    private function transition(BlogPost $post, string $state, string $action, string|array|null $onlyFrom = null): BlogPost
    {
        $actor = $this->audit->requireActor();

        return DB::transaction(function () use ($post, $state, $action, $onlyFrom, $actor): BlogPost {
            $fresh = $this->locked($post);
            $current = (string) $fresh->getAttribute('state');
            $allowed = $onlyFrom === null ? null : (array) $onlyFrom;
            if ($current === $state || ($allowed !== null && ! in_array($current, $allowed, true))) {
                return $fresh;
            }
            $fresh->setAttribute('state', $state);
            if ($state !== 'scheduled') {
                $fresh->setAttribute('scheduled_at', null);
            }
            $fresh->save();
            $this->audit->record($actor, 'blog_post.'.$action, 'blog_post', $fresh->getKey());

            return $fresh->fresh(['mediaUsages.mediaAsset']);
        });
    }

    private function locked(BlogPost $post): BlogPost
    {
        /** @var BlogPost $fresh */
        $fresh = BlogPost::query()->whereKey($post->getKey())->lockForUpdate()->firstOrFail();

        return $fresh;
    }

    private function prepareLifecycle(BlogPost $post, bool $validateMedia = true): void
    {
        if ($post->getAttribute('custom_page_module_id') !== null) {
            $this->moduleId($post->getAttribute('custom_page_module_id'));
        } else {
            $this->journalSectionId($post->getAttribute('site_section_id'));
        }
        $state = (string) $post->getAttribute('state');
        $body = $post->getAttribute('body');
        if (in_array($state, ['published', 'scheduled'], true)) {
            // Text is optional even for a published Blog. Present media must
            // still be public-ready; nonempty rich text must still validate.
            if ($validateMedia) {
                $this->media->assertPublicReady($post);
            } elseif (is_string($body) && trim($body) !== '') {
                $this->richText->assertValid($body, allowEmbeddedMedia: true, requirePublicMedia: true);
            }
        } elseif (is_string($body) && trim($body) !== '') {
            $this->richText->assertValid($body, allowEmbeddedMedia: true);
        }
        if ($state === 'published' && $post->getAttribute('published_at') === null) {
            $post->setAttribute('published_at', now());
        }
        if ($state === 'scheduled' && ! $post->getAttribute('scheduled_at') instanceof CarbonInterface) {
            throw ValidationException::withMessages(['scheduled_at' => 'Scheduled posts require a publication time.']);
        }
    }

    private function validate(array $data, ?int $ignoreId = null): array
    {
        foreach (['title', 'state', 'position'] as $required) {
            if (! array_key_exists($required, $data)) {
                throw ValidationException::withMessages([$required => 'Required Blog Journal form data is missing.']);
            }
        }
        $moduleId = $this->moduleId($data['custom_page_module_id'] ?? null);
        $sectionId = $moduleId === null
            ? $this->journalSectionId($data['site_section_id'] ?? null) : null;
        $title = is_string($data['title']) ? trim($data['title']) : '';
        if ($title === '' || mb_strlen($title) > 240) {
            throw ValidationException::withMessages(['title' => 'The blog title is invalid.']);
        }
        $state = $data['state'];
        if (! is_string($state) || ! in_array($state, ['draft', 'scheduled', 'published', 'unpublished', 'archived'], true)) {
            throw ValidationException::withMessages(['state' => 'The blog state is invalid.']);
        }
        $position = filter_var($data['position'], FILTER_VALIDATE_INT);
        if ($position === false || $position < 0) {
            throw ValidationException::withMessages(['position' => 'The blog position is invalid.']);
        }
        $body = $data['body'] ?? null;
        if ($body !== null && ! is_string($body)) {
            throw ValidationException::withMessages(['body' => 'The blog content must be text.']);
        }
        $presentation = $data['gallery_presentation'] ?? null;
        if ($presentation !== null && (! is_string($presentation) || ! in_array($presentation, ['sequence', 'grid', 'mosaic', 'slideshow', 'carousel'], true))) {
            throw ValidationException::withMessages(['gallery_presentation' => 'Choose a supported Gallery presentation.']);
        }
        $viewer = $data['image_viewer_enabled'] ?? false;
        if (! is_bool($viewer) && ! in_array($viewer, [0, 1, '0', '1'], true)) {
            throw ValidationException::withMessages(['image_viewer_enabled' => 'Choose whether Journal images can be enlarged.']);
        }
        $excerpt = $data['excerpt'] ?? null;
        if ($excerpt !== null && ! is_string($excerpt)) {
            throw ValidationException::withMessages(['excerpt' => 'The blog excerpt is invalid.']);
        }
        if (is_string($excerpt) && trim($excerpt) !== '') {
            $this->richText->assertValid($excerpt, allowEmbeddedMedia: false);
        }

        return [
            'site_section_id' => $sectionId,
            'custom_page_module_id' => $moduleId,
            'title' => $title,
            'body' => is_string($body) && trim($body) !== '' ? trim($body) : null,
            'state' => $state,
            'position' => (int) $position,
            'excerpt' => is_string($excerpt) && trim($excerpt) !== '' ? trim($excerpt) : null,
            'gallery_presentation' => $presentation ?? 'sequence',
            'image_viewer_enabled' => (bool) $viewer,
            'published_at' => $this->dateTime($data['published_at'] ?? null, 'published_at'),
            'scheduled_at' => $this->dateTime($data['scheduled_at'] ?? null, 'scheduled_at'),
        ];
    }

    private function moduleId(mixed $value): ?int
    {
        if ($value === null || $value === '') {
            return null;
        }
        $id = filter_var($value, FILTER_VALIDATE_INT);
        if ($id === false || $id < 1
            || ! CustomPageModule::query()->whereKey($id)->where('type', 'blog')->exists()) {
            throw ValidationException::withMessages([
                'custom_page_module_id' => 'Choose an existing Blog component.',
            ]);
        }

        return (int) $id;
    }

    private function journalSectionId(mixed $value): int
    {
        $sectionId = filter_var($value, FILTER_VALIDATE_INT);
        if ($sectionId === false || $sectionId <= 0) {
            throw ValidationException::withMessages(['site_section_id' => 'Choose a Blog Journal page.']);
        }
        $exists = SiteSection::query()->whereKey($sectionId)->where('type', SiteSectionType::Journal->value)->where('template', JournalTemplate::Blog->value)->exists();
        if (! $exists) {
            throw ValidationException::withMessages(['site_section_id' => 'The selected page is not a Blog Journal.']);
        }

        return (int) $sectionId;
    }

    private function dateTime(mixed $value, string $field): ?CarbonImmutable
    {
        if ($value === null || $value === '') {
            return null;
        }
        if ($value instanceof DateTimeInterface) {
            return CarbonImmutable::instance($value);
        }
        if (! is_string($value)) {
            throw ValidationException::withMessages([$field => 'The publication time is invalid.']);
        }
        try {
            return CarbonImmutable::parse($value);
        } catch (Throwable) {
            throw ValidationException::withMessages([$field => 'The publication time is invalid.']);
        }
    }

    private function hasStructuredMediaInput(array $data): bool
    {
        return array_key_exists('cover_media_asset_id', $data)
            || array_key_exists('cover_alt_text_override', $data)
            || array_key_exists('cover_video_controls_enabled', $data)
            || array_key_exists('gallery_images', $data);
    }
}
