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
        $theme = $this->buildHarmonicTheme($rawTheme, $verifiedFacts, $project->theme_config ?? []);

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
                $content['badge'] = $this->sanitizeSectionCopy((string) ($content['badge'] ?? ''), $verifiedFacts, $rawNotes);
                $headline = $this->sanitizeSectionCopy((string) ($content['headline'] ?? ''), $verifiedFacts, $rawNotes);
                $content['headline'] = $headline !== '' ? $headline : $businessName;
                $subheadline = $hasConfirmedDescription
                    ? $this->sanitizeSectionCopy((string) ($content['subheadline'] ?? ''), $verifiedFacts, $rawNotes)
                    : trim((string) ($verifiedFacts['tagline'] ?? $city));
                $content['subheadline'] = $subheadline;
                $content['cta_text'] = $this->sanitizeSectionCopy((string) ($content['cta_text'] ?? ''), $verifiedFacts, $rawNotes);
                break;

            case 'about':
                $content['heading'] = $this->sanitizeSectionCopy((string) ($content['heading'] ?? 'About ' . $businessName), $verifiedFacts, $rawNotes);
                if ($hasConfirmedDescription) {
                    $content['story'] = $this->sanitizeSectionCopy((string) ($content['story'] ?? $confirmedDesc), $verifiedFacts, $rawNotes);
                } else {
                    $content['story'] = trim($businessName . ($city !== '' ? ', ' . $city : ''));
                }
                $content['highlights'] = array_values(array_filter(array_map(
                    fn ($h) => is_string($h) ? $this->sanitizeSectionCopy($h, $verifiedFacts, $rawNotes) : '',
                    is_array($content['highlights'] ?? null) ? $content['highlights'] : []
                )));
                break;

            case 'services':
                $content['heading'] = $this->sanitizeSectionCopy((string) ($content['heading'] ?? 'What We Offer'), $verifiedFacts, $rawNotes);
                $content['subtitle'] = $this->sanitizeSectionCopy((string) ($content['subtitle'] ?? ''), $verifiedFacts, $rawNotes);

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
                $content['heading'] = $this->sanitizeSectionCopy((string) ($content['heading'] ?? 'Gallery'), $verifiedFacts, $rawNotes);
                $content['subtitle'] = $this->sanitizeSectionCopy((string) ($content['subtitle'] ?? ''), $verifiedFacts, $rawNotes);
                $chosen = array_values(array_intersect(
                    array_map('intval', is_array($content['photo_ids'] ?? null) ? $content['photo_ids'] : []),
                    $validPhotoIds
                ));
                $content['photo_ids'] = ! empty($chosen) ? $chosen : $validPhotoIds;
                break;

            case 'contact':
                $content['heading'] = $this->sanitizeSectionCopy((string) ($content['heading'] ?? 'Visit or Contact Us'), $verifiedFacts, $rawNotes);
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

    /**
     * Strip unverified contact patterns, unverified external URLs, and invented promotional clichés not grounded in verified facts.
     */
    private function sanitizeSectionCopy(string $text, array $verifiedFacts, string $rawNotes = ''): string
    {
        $cleaned = $this->stripUnverifiedContactPatterns($text, $verifiedFacts);
        if ($cleaned === '') {
            return '';
        }

        // Remove any unverified http/https URLs (prevents model-invented stock image or external links in copy)
        $verifiedWebsiteHost = strtolower((string) parse_url((string) ($verifiedFacts['website'] ?? ''), PHP_URL_HOST));
        $cleaned = preg_replace_callback('/https?:\/\/[^\s<>"\'\)]+/i', function (array $m) use ($verifiedWebsiteHost): string {
            $host = strtolower((string) parse_url($m[0], PHP_URL_HOST));
            return ($verifiedWebsiteHost !== '' && $host === $verifiedWebsiteHost) ? $m[0] : '';
        }, $cleaned) ?? $cleaned;

        // Strip fabricated editorial clichés if they were never stated in the confirmed description or owner notes
        $groundingText = strtolower(trim((string) ($verifiedFacts['description'] ?? '') . ' ' . $rawNotes . ' ' . ($verifiedFacts['tagline'] ?? '')));
        $clichePatterns = [
            '/\baward[- ]winning\b/i',
            '/\btrusted by thousands\b/i',
            '/\b(?:family[- ]owned|established|serving(?:\s+\w+){0,2})\s+since\s+\d{4}\b/i',
            '/\b(?:\d+(?:\.\d+)?[- ]star\s+(?:rated|reviews?)|rated\s+#?1)\b/i',
            '/\bour famous\b/i',
        ];
        foreach ($clichePatterns as $pattern) {
            $cleaned = preg_replace_callback($pattern, function (array $m) use ($groundingText): string {
                return str_contains($groundingText, strtolower($m[0])) ? $m[0] : '';
            }, $cleaned) ?? $cleaned;
        }

        $cleaned = preg_replace('/\s{2,}/', ' ', $cleaned) ?? $cleaned;
        return trim($cleaned, " \t\n\r\0\x0B,:|-");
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

    /**
     * Build a WCAG-compliant, domain-aware color-theory theme with layout and font pairings.
     */
    public function buildHarmonicTheme(array $rawTheme, array $verifiedFacts, array $existingTheme = []): array
    {
        $allowedPresets = ['luxury', 'modern', 'warm', 'bold', 'classic'];
        $allowedLayouts = ['bento_tech', 'menu_atelier', 'catalog_grid', 'editorial_split', 'bold_studio'];
        $allowedFonts = ['geometric', 'warm_serif', 'editorial', 'modern', 'bold_display'];
        $hexRegex = '/^#([0-9a-fA-F]{3}|[0-9a-fA-F]{6})$/';

        $fallback = $this->inferDomainPalette($verifiedFacts);
        $preset = in_array($rawTheme['preset'] ?? '', $allowedPresets, true) ? $rawTheme['preset'] : $fallback['preset'];
        $layoutStyle = in_array($rawTheme['layout_style'] ?? '', $allowedLayouts, true) ? $rawTheme['layout_style'] : $fallback['layout_style'];
        $fontPairing = in_array($rawTheme['font_pairing'] ?? '', $allowedFonts, true) ? $rawTheme['font_pairing'] : $fallback['font_pairing'];

        $pickHex = static function (mixed $candidate, string $default) use ($hexRegex): string {
            $val = trim((string) $candidate);
            return preg_match($hexRegex, $val) ? strtolower($val) : $default;
        };

        $primary = $pickHex($rawTheme['primary_color'] ?? null, $fallback['primary_color']);
        $accent = $pickHex($rawTheme['accent_color'] ?? null, $fallback['accent_color']);
        $secondary = $pickHex($rawTheme['secondary_color'] ?? null, $fallback['secondary_color']);
        $surface = $pickHex($rawTheme['surface_color'] ?? null, $fallback['surface_color']);
        $surfaceAlt = $pickHex($rawTheme['surface_alt_color'] ?? null, $fallback['surface_alt_color']);
        $card = $pickHex($rawTheme['card_color'] ?? null, $fallback['card_color']);
        $text = $pickHex($rawTheme['text_color'] ?? null, $fallback['text_color']);
        $muted = $pickHex($rawTheme['muted_color'] ?? null, $fallback['muted_color']);

        $surfaceIsDark = $this->relativeLuminance($surface) < 0.35;
        $presetSuggestsLight = in_array($preset, ['classic', 'warm', 'modern'], true);
        $presetSuggestsDark = in_array($preset, ['luxury', 'bold'], true);

        // Keep surface brightness coherent with the selected preset
        if ($presetSuggestsLight && $surfaceIsDark) {
            $surface = match ($preset) {
                'warm' => '#f8f1e7',
                'classic' => '#faf7f1',
                default => '#f8fafc',
            };
            $surfaceAlt = match ($preset) {
                'warm' => '#efe3d2',
                'classic' => '#f2ede3',
                default => '#ffffff',
            };
            $card = $surfaceAlt;
            $surfaceIsDark = false;
        } elseif ($presetSuggestsDark && ! $surfaceIsDark) {
            $surface = $preset === 'bold' ? '#09090b' : '#09090b';
            $surfaceAlt = $preset === 'bold' ? '#111318' : '#111115';
            $card = $preset === 'bold' ? '#14161d' : '#141418';
            $surfaceIsDark = true;
        }

        if ($this->contrastRatio($text, $surface) < 4.5) {
            $text = $surfaceIsDark ? '#f8fafc' : '#0f172a';
        }
        if ($this->contrastRatio($muted, $surface) < 4.0) {
            $muted = $surfaceIsDark ? '#cbd5e1' : '#475569';
        }

        $theme = [
            'preset' => $preset,
            'layout_style' => $layoutStyle,
            'font_pairing' => $fontPairing,
            'primary_color' => $primary,
            'accent_color' => $accent,
            'secondary_color' => $secondary,
            'surface_color' => $surface,
            'surface_alt_color' => $surfaceAlt,
            'card_color' => $card,
            'text_color' => $text,
            'muted_color' => $muted,
        ];

        if (! empty($existingTheme['slug_customized'])) {
            $theme['slug_customized'] = true;
        }

        return $theme;
    }

    private function inferDomainPalette(array $verifiedFacts): array
    {
        $haystack = strtolower(implode(' ', array_filter([
            $verifiedFacts['business_name'] ?? '',
            $verifiedFacts['category'] ?? '',
            $verifiedFacts['tagline'] ?? '',
            $verifiedFacts['description'] ?? '',
        ])));

        if (preg_match('/\b(fintech|banking|bank|payments?|pay|finance|saas|software|tech|technology|analytics?|cloud|ai|cybersecurity|crypto|ledger)\b/i', $haystack)) {
            return [
                'preset' => 'modern',
                'layout_style' => 'bento_tech',
                'font_pairing' => 'geometric',
                'primary_color' => '#0a192f',
                'accent_color' => '#0ea5e9',
                'secondary_color' => '#1e293b',
                'surface_color' => '#f8fafc',
                'surface_alt_color' => '#eff6ff',
                'card_color' => '#ffffff',
                'text_color' => '#0f172a',
                'muted_color' => '#475569',
            ];
        }

        if (preg_match('/\b(lenskart|optical|optometry|eyewear|glasses|dental|clinic|healthcare|health|medical|pharmacy|hospital|doctor|wellness|spa)\b/i', $haystack)) {
            return [
                'preset' => 'modern',
                'layout_style' => 'catalog_grid',
                'font_pairing' => 'geometric',
                'primary_color' => '#000042',
                'accent_color' => '#00b4d8',
                'secondary_color' => '#0f766e',
                'surface_color' => '#f8fafc',
                'surface_alt_color' => '#ecfeff',
                'card_color' => '#ffffff',
                'text_color' => '#0f172a',
                'muted_color' => '#475569',
            ];
        }

        if (preg_match('/\b(food|delivery|restaurant|cafe|coffee|bakery|bistro|kitchen|sweets?|pizza|burger|tea|dining|catering|caterer)\b/i', $haystack)) {
            return [
                'preset' => 'warm',
                'layout_style' => 'menu_atelier',
                'font_pairing' => 'warm_serif',
                'primary_color' => '#3b1f14',
                'accent_color' => '#9a3412',
                'secondary_color' => '#7c2d12',
                'surface_color' => '#f8f1e7',
                'surface_alt_color' => '#efe3d2',
                'card_color' => '#f3e8d8',
                'text_color' => '#241914',
                'muted_color' => '#5c4b43',
            ];
        }

        if (preg_match('/\b(shop|store|mart|ecommerce|e-commerce|retail|fashion|apparel|boutique|furniture|decor|shoes)\b/i', $haystack)) {
            return [
                'preset' => 'classic',
                'layout_style' => 'editorial_split',
                'font_pairing' => 'editorial',
                'primary_color' => '#1a1917',
                'accent_color' => '#7c2d12',
                'secondary_color' => '#44403c',
                'surface_color' => '#faf7f1',
                'surface_alt_color' => '#f2ede3',
                'card_color' => '#f5f1e8',
                'text_color' => '#1a1917',
                'muted_color' => '#57534e',
            ];
        }

        if (preg_match('/\b(gym|fitness|sport|sports|crossfit|yoga|auto|automotive|motor|garage|studio|agency|events?|music)\b/i', $haystack)) {
            return [
                'preset' => 'bold',
                'layout_style' => 'bold_studio',
                'font_pairing' => 'bold_display',
                'primary_color' => '#09090b',
                'accent_color' => '#ef4444',
                'secondary_color' => '#27272a',
                'surface_color' => '#09090b',
                'surface_alt_color' => '#111318',
                'card_color' => '#14161d',
                'text_color' => '#fafafa',
                'muted_color' => '#d4d4d8',
            ];
        }

        return [
            'preset' => 'classic',
            'layout_style' => 'editorial_split',
            'font_pairing' => 'editorial',
            'primary_color' => '#1a1917',
            'accent_color' => '#1e293b',
            'secondary_color' => '#44403c',
            'surface_color' => '#faf7f1',
            'surface_alt_color' => '#f2ede3',
            'card_color' => '#f5f1e8',
            'text_color' => '#1a1917',
            'muted_color' => '#57534e',
        ];
    }

    private function relativeLuminance(string $hex): float
    {
        $clean = ltrim($hex, '#');
        if (strlen($clean) === 3) {
            $clean = $clean[0] . $clean[0] . $clean[1] . $clean[1] . $clean[2] . $clean[2];
        }
        $channels = [
            hexdec(substr($clean, 0, 2)) / 255,
            hexdec(substr($clean, 2, 2)) / 255,
            hexdec(substr($clean, 4, 2)) / 255,
        ];
        $linear = array_map(
            static fn (float $c): float => $c <= 0.03928 ? $c / 12.92 : (($c + 0.055) / 1.055) ** 2.4,
            $channels
        );

        return 0.2126 * $linear[0] + 0.7152 * $linear[1] + 0.0722 * $linear[2];
    }

    public function contrastRatio(string $hexA, string $hexB): float
    {
        $l1 = $this->relativeLuminance($hexA);
        $l2 = $this->relativeLuminance($hexB);
        [$bright, $dark] = $l1 >= $l2 ? [$l1, $l2] : [$l2, $l1];

        return ($bright + 0.05) / ($dark + 0.05);
    }
}
