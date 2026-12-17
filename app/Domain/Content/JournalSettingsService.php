<?php

namespace App\Domain\Content;

use App\Domain\Admin\AdminAuditService;
use App\Models\BlogPost;
use App\Models\JournalSetting;
use App\Models\SiteSection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

final class JournalSettingsService
{
    public function __construct(
        private readonly SiteSectionIdentityService $identity,
        private readonly SiteSectionEditorialService $sections,
        private readonly AdminAuditService $audit,
    ) {}

    /** @param array<string, mixed> $data */
    public function update(SiteSection $section, array $data, ?array $expectedOriginal = null): SiteSection
    {
        if ($section->nodeType() !== SiteSectionType::Journal) {
            throw ValidationException::withMessages(['section' => 'Only Journal pages have Journal settings.']);
        }

        $templateValue = $data['template'] ?? $section->getAttribute('template');
        if (! is_string($templateValue) || JournalTemplate::tryFrom($templateValue) === null) {
            throw ValidationException::withMessages(['template' => 'Choose Blog or Exhibitions.']);
        }
        $title = $this->requiredText($data['title'] ?? null, 'title', 160, 'A Journal title is required.');
        $navigationLabel = $data['navigation_label'] ?? $section->getAttribute('navigation_label');
        if ($navigationLabel !== null && ! is_string($navigationLabel)) {
            throw ValidationException::withMessages(['navigation_label' => 'The navigation label must be text.']);
        }
        // If the original label just repeated the old title, changing the
        // title updates that label too. Explicitly customized labels remain.
        $currentTitle = trim((string) $section->getAttribute('title'));
        $currentLabel = trim((string) $section->getAttribute('navigation_label'));
        if ($navigationLabel === null || trim($navigationLabel) === '' || (
            $currentLabel === $currentTitle && trim($navigationLabel) === $currentLabel
        )) {
            $navigationLabel = $title;
        }

        // Keep the mounted-dialog snapshot check and all canonical identity /
        // template mutations under the same row lock and transaction.
        return DB::transaction(function () use ($section, $templateValue, $title, $navigationLabel, $data, $expectedOriginal): SiteSection {
            /** @var SiteSection $fresh */
            $fresh = SiteSection::query()->whereKey($section->getKey())->lockForUpdate()->firstOrFail();
            if ($fresh->nodeType() !== SiteSectionType::Journal) {
                throw ValidationException::withMessages(['section' => 'This page is no longer a Journal.']);
            }
            if ($expectedOriginal !== null && $fresh->only(array_keys($expectedOriginal)) !== $expectedOriginal) {
                throw ValidationException::withMessages(['title' => 'This Journal changed. Reopen the settings dialog.']);
            }

            $updated = $this->identity->update(
                $fresh,
                $title,
                is_string($data['slug'] ?? null) ? $data['slug'] : (string) $fresh->getAttribute('slug'),
                $navigationLabel,
            );
            if ((string) $updated->getAttribute('template') !== $templateValue) {
                $updated = $this->sections->updateJournalTemplate($updated, $templateValue);
            }

            return $updated;
        });
    }

    /** @return array<string, bool|string> */
    public function displayValues(SiteSection $section): array
    {
        return $this->valuesFor(JournalSetting::forSection($section));
    }

    /** @return array<string, bool|string|int> */
    public function editorDefaults(SiteSection $section): array
    {
        $values = $this->displayValues($section);

        // Every entry owns its Gallery presentation. No Journal setting is
        // consulted to decide the type of an individual Blog/Exhibition Gallery.
        $defaults = [
            'gallery_presentation' => $section->journalTemplate() === JournalTemplate::Blog ? 'sequence' : 'grid',
        ];
        if ($section->journalTemplate() === JournalTemplate::Exhibitions) {
            $defaults['image_viewer_enabled'] = $values['default_settings_enabled']
                ? $values['default_image_viewer_enabled'] : false;
            $defaults['gallery_enabled'] = false;
        } else {
            $defaults['excerpt_enabled'] = false;
            $defaults['text_enabled'] = true;
            $defaults['gallery_enabled'] = false;
            $defaults['schedule_enabled'] = false;
            $defaults['cover_alignment'] = 'left';
            $defaults['cover_scale_percent'] = BlogPost::DEFAULT_COVER_SCALE_PERCENT;
        }

        return $defaults;
    }

    /** @param array<string, mixed> $data */
    public function updateDisplay(SiteSection $section, array $data): bool
    {
        if ($section->nodeType() !== SiteSectionType::Journal) {
            throw ValidationException::withMessages(['section' => 'Only Journals have Journal presentation settings.']);
        }

        return DB::transaction(function () use ($section, $data): bool {
            $setting = JournalSetting::query()->where('site_section_id', $section->getKey())->lockForUpdate()->firstOrFail();
            $source = $this->valuesFor($setting);
            $values = Validator::make([...$source, ...array_intersect_key($data, $source)], [
                'default_settings_enabled' => ['required', 'boolean'],
                'default_image_viewer_enabled' => ['required', 'boolean'],
                'default_video_controls_enabled' => ['required', 'boolean'],
                'video_autoplay_enabled' => ['required', 'boolean'],
                'video_sound_on_start' => ['required', 'boolean'],
            ])->validate();

            $setting->fill($values);
            if (! $setting->isDirty()) {
                return false;
            }

            $setting->save();
            $this->audit->record($this->audit->requireActor(), 'journal_setting.updated', 'journal_setting', (int) $setting->getKey());

            return true;
        });
    }

    /** @return array<string, bool> */
    private function valuesFor(JournalSetting $setting): array
    {
        return [
            ...VideoPlaybackPolicy::values($setting),
            'default_settings_enabled' => (bool) $setting->getAttribute('default_settings_enabled'),
            'default_image_viewer_enabled' => (bool) $setting->getAttribute('default_image_viewer_enabled'),
            'default_video_controls_enabled' => (bool) ($setting->getAttribute('default_video_controls_enabled') ?? true),
        ];
    }

    private function requiredText(mixed $value, string $field, int $maxLength, string $message): string
    {
        if (! is_string($value)) {
            throw ValidationException::withMessages([$field => $message]);
        }
        $value = trim($value);
        if ($value === '' || mb_strlen($value) > $maxLength) {
            throw ValidationException::withMessages([$field => $message]);
        }

        return $value;
    }
}
