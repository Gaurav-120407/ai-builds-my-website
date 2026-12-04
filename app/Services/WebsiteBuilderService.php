<?php

namespace App\Services;

use App\Models\Project;
use App\Models\ProjectSource;
use App\Models\SiteSection;
use Illuminate\Support\Facades\DB;

class WebsiteBuilderService
{
    public function __construct(
        private readonly SourceIngestionService $ingestion,
        private readonly GeminiService $gemini,
    ) {}

    public function runDiscovery(Project $project): void
    {
        foreach ($project->sources()->whereIn('type', ['website', 'social', 'google_business'])->get() as $source) {
            if ($source->status === 'pending') {
                $this->ingestion->ingestUrl($source);
            }
        }

        $research = $this->gemini->researchBusiness($project);
        $project->update(['raw_research' => $research]);

        ProjectSource::updateOrCreate(
            ['project_id' => $project->id, 'type' => 'web_search'],
            [
                'label' => 'Web Search (' . $project->business_name . ($project->city ? ', ' . $project->city : '') . ')',
                'status' => str_starts_with($research, 'Web search unavailable') ? 'failed' : 'fetched',
                'extracted_text' => $research,
            ]
        );

        $analysis = $this->gemini->analyzeAndExtractFacts($project);
        $project->update(['extracted_analysis' => $analysis]);

        if ($this->needsClarification($project, $analysis)) {
            $project->update(['status' => 'needs_clarification']);
            return;
        }

        $verified = $this->extractVerifiedDefaults($project, $analysis);
        $this->generateAndPersistSite($project, $verified);
    }

    public function researchSelectedCandidate(Project $project, array $candidate): void
    {
        $name = trim((string) ($candidate['name'] ?? $project->business_name));
        $address = trim((string) ($candidate['address'] ?? ''));
        $phone = trim((string) ($candidate['phone'] ?? ''));
        $website = trim((string) ($candidate['website'] ?? ''));

        // Keep only facts for the chosen candidate; drop prior multi-candidate research & stale candidate sources.
        $previousCandidates = $project->extracted_analysis['candidate_businesses'] ?? [];
        $candidateWebsitesToDrop = collect($previousCandidates)
            ->pluck('website')
            ->filter()
            ->reject(fn ($u) => $website !== '' && strcasecmp((string) $u, $website) === 0)
            ->values()
            ->all();

        if ($candidateWebsitesToDrop !== []) {
            $project->sources()->whereIn('url', $candidateWebsitesToDrop)->delete();
        }
        $project->sources()->where('type', 'web_search')->delete();

        $baseNotes = preg_replace('/\n*Owner confirmed this exact business match:.*$/s', '', (string) ($project->notes ?? ''));
        $disambiguationNote = trim(implode("\n", array_filter([
            'Owner confirmed this exact business match (ignore all other candidates):',
            "Name: {$name}",
            $address !== '' ? "Address: {$address}" : null,
            $phone !== '' ? "Phone: {$phone}" : null,
            $website !== '' ? "Website: {$website}" : null,
        ])));

        $project->update([
            'business_name' => $name !== '' ? $name : $project->business_name,
            'notes' => trim(($baseNotes !== '' ? trim($baseNotes) . "\n\n" : '') . $disambiguationNote),
            'raw_research' => null,
            'extracted_analysis' => null,
            'verified_facts' => null,
        ]);

        if ($website !== '' && filter_var($website, FILTER_VALIDATE_URL)) {
            $source = $project->sources()->firstOrCreate(
                ['url' => $website],
                [
                    'type' => 'website',
                    'label' => parse_url($website, PHP_URL_HOST) ?: $website,
                    'status' => 'pending',
                ]
            );
            $this->ingestion->ingestUrl($source);
        }

        $research = $this->gemini->researchBusiness($project);
        $project->update(['raw_research' => $research]);

        ProjectSource::updateOrCreate(
            ['project_id' => $project->id, 'type' => 'web_search'],
            [
                'label' => 'Targeted Web Search (' . $project->business_name . ')',
                'status' => str_starts_with($research, 'Web search unavailable') ? 'failed' : 'fetched',
                'extracted_text' => $research,
            ]
        );

        $analysis = $this->gemini->analyzeAndExtractFacts($project);
        $analysis['candidate_businesses'] = [];

        $project->update([
            'extracted_analysis' => $analysis,
            'status' => 'needs_clarification',
        ]);
    }

    public function needsClarification(Project $project, ?array $analysis = null): bool
    {
        $analysis ??= $project->extracted_analysis ?? [];

        if (count($analysis['candidate_businesses'] ?? []) >= 2) {
            return true;
        }

        if (count($analysis['conflicts'] ?? []) > 0) {
            return true;
        }

        if ($this->hasUnresolvedBlockedSources($project)) {
            return true;
        }

        $missingFields = $analysis['missing_fields'] ?? [];
        if (count($missingFields) > 0) {
            return true;
        }

        return false;
    }

    public function hasUnresolvedBlockedSources(Project $project): bool
    {
        $blockedSources = $project->sources()->where('status', 'blocked')->get();
        if ($blockedSources->isEmpty()) {
            return false;
        }

        $resolvedUrls = $project->sources()
            ->whereIn('status', ['fetched', 'supplemented'])
            ->whereNotNull('url')
            ->pluck('url')
            ->map(fn ($u) => strtolower(trim((string) $u)))
            ->all();

        $hasUserSupplement = $project->sources()
            ->where('type', 'user_input')
            ->where('status', 'fetched')
            ->exists();

        if ($hasUserSupplement) {
            return false;
        }

        foreach ($blockedSources as $blocked) {
            $url = strtolower(trim((string) $blocked->url));
            if ($url === '' || ! in_array($url, $resolvedUrls, true)) {
                return true;
            }
        }

        return false;
    }

    public function extractVerifiedDefaults(Project $project, array $analysis): array
    {
        $facts = $analysis['facts'] ?? [];

        $scalar = fn (string $key, mixed $fallback = null) => $facts[$key]['value'] ?? $fallback;

        return [
            'business_name' => $scalar('business_name', $project->business_name) ?: $project->business_name,
            'tagline' => $scalar('tagline'),
            'category' => $scalar('category'),
            'description' => $scalar('description'),
            'address' => $scalar('address'),
            'city' => $scalar('city', $project->city),
            'phone' => $scalar('phone'),
            'email' => $scalar('email'),
            'website' => $scalar('website'),
            'hours' => $scalar('hours'),
            'google_business_url' => $project->google_business_url,
            'social_links' => array_values(array_filter($project->social_links ?? [])),
            'services' => array_values(array_map(fn ($item) => [
                'name' => $item['name'] ?? '',
                'description' => $item['description'] ?? '',
                'price' => $item['price'] ?? '',
                'source' => $item['source'] ?? null,
            ], $facts['services'] ?? [])),
            'highlights' => array_values(array_filter(array_map(
                fn ($h) => is_array($h) ? ($h['text'] ?? '') : (string) $h,
                $facts['highlights'] ?? []
            ))),
        ];
    }

    public function generateAndPersistSite(Project $project, array $verifiedFacts): void
    {
        $project->update([
            'business_name' => $verifiedFacts['business_name'] ?: $project->business_name,
            'city' => $verifiedFacts['city'] ?? $project->city,
            'verified_facts' => $verifiedFacts,
        ]);

        $generated = $this->gemini->generateWebsiteSections($project);
        $rawTheme = is_array($generated['theme'] ?? null) ? $generated['theme'] : [];
        $allowedPresets = ['luxury', 'modern', 'warm', 'bold', 'classic'];
        $hexRegex = '/^#([0-9a-fA-F]{3}|[0-9a-fA-F]{6})$/';
        $existingCustomSlug = ! empty($project->theme_config['slug_customized']);
        $theme = [
            'preset' => in_array($rawTheme['preset'] ?? '', $allowedPresets, true) ? $rawTheme['preset'] : 'luxury',
            'primary_color' => preg_match($hexRegex, (string) ($rawTheme['primary_color'] ?? '')) ? $rawTheme['primary_color'] : '#09090b',
            'accent_color' => preg_match($hexRegex, (string) ($rawTheme['accent_color'] ?? '')) ? $rawTheme['accent_color'] : '#d4af37',
        ];
        if ($existingCustomSlug) {
            $theme['slug_customized'] = true;
        }

        $sectionsData = $generated['sections'] ?? [];
        $validPhotoIds = $project->photos()->pluck('id')->all();

        $defaults = [
            'hero' => [
                'title' => 'Hero',
                'is_visible' => true,
                'content' => [
                    'badge' => $verifiedFacts['category'] ?? '',
                    'headline' => $verifiedFacts['business_name'],
                    'subheadline' => $verifiedFacts['tagline'] ?: ($verifiedFacts['description'] ?? ''),
                    'cta_text' => ! empty($verifiedFacts['phone']) ? 'Call or Contact Us' : 'Get in Touch',
                    'cta_target' => '#contact',
                    'cover_photo_id' => $validPhotoIds[0] ?? null,
                ],
            ],
            'about' => [
                'title' => 'About Us',
                'is_visible' => true,
                'content' => [
                    'heading' => 'About ' . $verifiedFacts['business_name'],
                    'story' => $verifiedFacts['description'] ?? trim($verifiedFacts['business_name'] . (! empty($verifiedFacts['city']) ? ', ' . $verifiedFacts['city'] : '')),
                    'highlights' => $verifiedFacts['highlights'] ?? [],
                ],
            ],
            'services' => [
                'title' => 'Services & Pricing',
                'is_visible' => ! empty($verifiedFacts['services']),
                'content' => [
                    'heading' => 'What We Offer',
                    'subtitle' => '',
                    'items' => $verifiedFacts['services'] ?? [],
                ],
            ],
            'gallery' => [
                'title' => 'Gallery',
                'is_visible' => ! empty($validPhotoIds),
                'content' => [
                    'heading' => 'Photos',
                    'subtitle' => '',
                    'photo_ids' => $validPhotoIds,
                ],
            ],
            'contact' => [
                'title' => 'Contact & Hours',
                'is_visible' => true,
                'content' => [
                    'heading' => 'Visit or Contact Us',
                    'phone' => $verifiedFacts['phone'] ?? '',
                    'email' => $verifiedFacts['email'] ?? '',
                    'address' => $verifiedFacts['address'] ?? '',
                    'city' => $verifiedFacts['city'] ?? '',
                    'hours' => $verifiedFacts['hours'] ?? '',
                    'website' => $verifiedFacts['website'] ?? '',
                    'google_business_url' => $verifiedFacts['google_business_url'] ?? '',
                    'social_links' => $verifiedFacts['social_links'] ?? [],
                ],
            ],
        ];

        DB::transaction(function () use ($project, $theme, $sectionsData, $defaults, $verifiedFacts, $validPhotoIds) {
            $project->update([
                'theme_config' => $theme,
                'status' => $project->status === 'published' ? 'published' : 'ready',
            ]);

            $order = 1;
            foreach ($defaults as $key => $fallback) {
                $incoming = $sectionsData[$key] ?? [];
                $content = array_merge($fallback['content'], is_array($incoming['content'] ?? null) ? $incoming['content'] : []);
                $content = $this->enforceVerifiedSectionContent($key, $content, $verifiedFacts, $validPhotoIds, $project->notes);

                if ($key === 'gallery') {
                    $isVisible = ! empty($content['photo_ids']);
                } elseif ($key === 'services') {
                    $isVisible = ! empty($content['items']);
                } else {
                    $isVisible = (bool) ($incoming['is_visible'] ?? $fallback['is_visible']);
                }

                SiteSection::updateOrCreate(
                    ['project_id' => $project->id, 'section_key' => $key],
                    [
                        'title' => $this->stripUnverifiedContactPatterns((string) ($incoming['title'] ?? $fallback['title']), $verifiedFacts),
                        'content' => $content,
                        'is_visible' => $isVisible,
                        'sort_order' => $order++,
                    ]
                );
            }
        });
    }

    public function enforceVerifiedSectionContent(
        string $sectionKey,
        array $content,
        array $verifiedFacts,
        array $validPhotoIds,
        ?string $userNotes = null
    ): array {
        $businessName = trim((string) ($verifiedFacts['business_name'] ?? ''));
        $city = trim((string) ($verifiedFacts['city'] ?? ''));
        $confirmedDesc = trim((string) ($verifiedFacts['description'] ?? ''));
        $rawNotes = trim((string) preg_replace('/\n*Owner confirmed this exact business match.*$/s', '', (string) ($userNotes ?? '')));
        $hasConfirmedDescription = $confirmedDesc !== '' || $rawNotes !== '';

        switch ($sectionKey) {
            case 'hero':
                $coverId = isset($content['cover_photo_id']) ? (int) $content['cover_photo_id'] : null;
                $content['cover_photo_id'] = ($coverId && in_array($coverId, $validPhotoIds, true))
                    ? $coverId
                    : ($validPhotoIds[0] ?? null);
                $content['badge'] = $this->stripUnverifiedContactPatterns((string) ($content['badge'] ?? ''), $verifiedFacts);
                $headline = $this->stripUnverifiedContactPatterns((string) ($content['headline'] ?? ''), $verifiedFacts);
                $content['headline'] = $headline !== '' ? $headline : $businessName;
                $subheadline = $hasConfirmedDescription
                    ? $this->stripUnverifiedContactPatterns((string) ($content['subheadline'] ?? ''), $verifiedFacts)
                    : trim((string) ($verifiedFacts['tagline'] ?? $city));
                $content['subheadline'] = $subheadline;
                $content['cta_text'] = $this->stripUnverifiedContactPatterns((string) ($content['cta_text'] ?? ''), $verifiedFacts);
                break;

            case 'about':
                $content['heading'] = $this->stripUnverifiedContactPatterns((string) ($content['heading'] ?? 'About ' . $businessName), $verifiedFacts);
                if ($hasConfirmedDescription) {
                    $content['story'] = $this->stripUnverifiedContactPatterns((string) ($content['story'] ?? $confirmedDesc), $verifiedFacts);
                } else {
                    $content['story'] = trim($businessName . ($city !== '' ? ', ' . $city : ''));
                }
                $content['highlights'] = array_values(array_filter(array_map(
                    fn ($h) => is_string($h) ? $this->stripUnverifiedContactPatterns($h, $verifiedFacts) : '',
                    is_array($content['highlights'] ?? null) ? $content['highlights'] : []
                )));
                break;

            case 'services':
                $content['heading'] = $this->stripUnverifiedContactPatterns((string) ($content['heading'] ?? 'What We Offer'), $verifiedFacts);
                $content['subtitle'] = $this->stripUnverifiedContactPatterns((string) ($content['subtitle'] ?? ''), $verifiedFacts);

                // Strictly lock services items to the user-confirmed verified list so AI cannot invent dishes, prices, or descriptions.
                $verifiedServices = is_array($verifiedFacts['services'] ?? null) ? $verifiedFacts['services'] : [];
                $cleanItems = [];
                foreach ($verifiedServices as $item) {
                    if (! is_array($item)) {
                        continue;
                    }
                    $name = trim((string) ($item['name'] ?? ''));
                    if ($name === '') {
                        continue;
                    }
                    $cleanItems[] = [
                        'name' => $this->stripUnverifiedContactPatterns($name, $verifiedFacts),
                        'description' => $this->stripUnverifiedContactPatterns(trim((string) ($item['description'] ?? '')), $verifiedFacts),
                        'price' => trim((string) ($item['price'] ?? '')),
                    ];
                }
                $content['items'] = $cleanItems;
                break;

            case 'gallery':
                $content['heading'] = $this->stripUnverifiedContactPatterns((string) ($content['heading'] ?? 'Gallery'), $verifiedFacts);
                $content['subtitle'] = $this->stripUnverifiedContactPatterns((string) ($content['subtitle'] ?? ''), $verifiedFacts);
                $chosen = array_values(array_intersect(
                    array_map('intval', is_array($content['photo_ids'] ?? null) ? $content['photo_ids'] : []),
                    $validPhotoIds
                ));
                $content['photo_ids'] = ! empty($chosen) ? $chosen : $validPhotoIds;
                break;

            case 'contact':
                $content['heading'] = $this->stripUnverifiedContactPatterns((string) ($content['heading'] ?? 'Visit or Contact Us'), $verifiedFacts);
                $content['phone'] = (string) ($verifiedFacts['phone'] ?? '');
                $content['email'] = (string) ($verifiedFacts['email'] ?? '');
                $content['address'] = (string) ($verifiedFacts['address'] ?? '');
                $content['city'] = (string) ($verifiedFacts['city'] ?? '');
                $content['hours'] = (string) ($verifiedFacts['hours'] ?? '');
                $content['website'] = (string) ($verifiedFacts['website'] ?? '');
                $content['google_business_url'] = (string) ($verifiedFacts['google_business_url'] ?? '');
                $content['social_links'] = array_values(array_filter($verifiedFacts['social_links'] ?? []));
                break;
        }

        return $content;
    }

    public function stripUnverifiedContactPatterns(string $text, array $verifiedFacts): string
    {
        if ($text === '') {
            return '';
        }

        $verifiedEmail = strtolower(trim((string) ($verifiedFacts['email'] ?? '')));
        $verifiedPhone = trim((string) ($verifiedFacts['phone'] ?? ''));
        $verifiedPhoneDigits = preg_replace('/\D/', '', $verifiedPhone) ?? '';

        $cleaned = preg_replace_callback('/[a-zA-Z0-9._%+\-]+@[a-zA-Z0-9.\-]+\.[a-zA-Z]{2,}/', function (array $m) use ($verifiedEmail) {
            return ($verifiedEmail !== '' && strtolower($m[0]) === $verifiedEmail) ? $m[0] : '';
        }, $text) ?? $text;

        $cleaned = preg_replace_callback('/(?<!\d)(?:\+?\d[\d\s().\-]{5,}\d)(?!\d)/', function (array $m) use ($verifiedPhone, $verifiedPhoneDigits) {
            $digits = preg_replace('/\D/', '', $m[0]) ?? '';
            if (strlen($digits) < 7 || strlen($digits) > 15) {
                return $m[0];
            }
            if ($verifiedPhone !== '' && (trim($m[0]) === $verifiedPhone || ($verifiedPhoneDigits !== '' && $digits === $verifiedPhoneDigits))) {
                return $m[0];
            }
            return '';
        }, $cleaned) ?? $cleaned;

        $cleaned = preg_replace('/\s{2,}/', ' ', $cleaned) ?? $cleaned;
        return trim($cleaned, " \t\n\r\0\x0B,:|-");
    }

    public function findUnverifiedContactInText(string $text, array $verifiedFacts): ?string
    {
        $verifiedEmail = strtolower(trim((string) ($verifiedFacts['email'] ?? '')));
        $verifiedPhone = trim((string) ($verifiedFacts['phone'] ?? ''));
        $verifiedPhoneDigits = preg_replace('/\D/', '', $verifiedPhone) ?? '';

        if (preg_match_all('/[a-zA-Z0-9._%+\-]+@[a-zA-Z0-9.\-]+\.[a-zA-Z]{2,}/', $text, $emails)) {
            foreach ($emails[0] as $email) {
                if ($verifiedEmail === '' || strtolower($email) !== $verifiedEmail) {
                    return $email;
                }
            }
        }

        if (preg_match_all('/(?<!\d)(?:\+?\d[\d\s().\-]{5,}\d)(?!\d)/', $text, $phones)) {
            foreach ($phones[0] as $phone) {
                $digits = preg_replace('/\D/', '', $phone) ?? '';
                if (strlen($digits) < 7 || strlen($digits) > 15) {
                    continue;
                }
                if ($verifiedPhone === '' || (trim($phone) !== $verifiedPhone && ($verifiedPhoneDigits === '' || $digits !== $verifiedPhoneDigits))) {
                    return $phone;
                }
            }
        }

        return null;
    }
}
