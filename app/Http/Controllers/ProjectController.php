<?php

namespace App\Http\Controllers;

use App\Http\Requests\ConfirmClarifyRequest;
use App\Http\Requests\StoreProjectRequest;
use App\Http\Requests\UpdateSectionRequest;
use App\Http\Requests\UpdateSlugRequest;
use App\Http\Requests\UpdateThemeRequest;
use App\Models\Project;
use App\Models\ProjectAsset;
use App\Models\ProjectSource;
use App\Models\SiteSection;
use App\Services\GeminiService;
use App\Services\SourceIngestionService;
use App\Services\WebsiteBuilderService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\View\View;

class ProjectController extends Controller
{
    public function index(): View
    {
        $projects = Project::query()
            ->withCount(['sources', 'photos', 'sections'])
            ->latest()
            ->get();

        return view('projects.index', compact('projects'));
    }

    public function store(
        StoreProjectRequest $request,
        SourceIngestionService $ingestion,
        WebsiteBuilderService $builder
    ): RedirectResponse {
        @set_time_limit(120);

        $validated = $request->validated();

        $businessName = trim((string) ($validated['business_name'] ?? ''));
        $googleUrl = trim((string) ($validated['google_business_url'] ?? ''));
        $socialRaw = trim((string) ($validated['social_links_text'] ?? ''));
        $notes = trim((string) ($validated['notes'] ?? ''));

        $socialLinks = collect(preg_split('/[\r\n,]+/', $socialRaw))
            ->map(fn ($u) => trim((string) $u))
            ->filter()
            ->unique()
            ->values()
            ->all();

        $effectiveName = $businessName !== '' ? $businessName : 'Untitled Business';

        $project = Project::createWithUniqueSlug([
            'business_name' => $effectiveName,
            'city' => trim((string) ($validated['city'] ?? '')) ?: null,
            'status' => 'draft',
            'google_business_url' => $googleUrl !== '' ? $googleUrl : null,
            'social_links' => $socialLinks,
            'notes' => $notes !== '' ? $notes : null,
        ], $effectiveName, $validated['city'] ?? null);

        if ($project->google_business_url) {
            ProjectSource::create([
                'project_id' => $project->id,
                'type' => 'google_business',
                'label' => 'Google Business Listing',
                'url' => $project->google_business_url,
                'status' => 'pending',
            ]);
        }

        foreach ($socialLinks as $url) {
            $isSocial = (bool) preg_match('/(instagram\.com|facebook\.com|fb\.com|linkedin\.com|twitter\.com|x\.com)/i', $url);
            ProjectSource::create([
                'project_id' => $project->id,
                'type' => $isSocial ? 'social' : 'website',
                'label' => parse_url($url, PHP_URL_HOST) ?: $url,
                'url' => $url,
                'status' => 'pending',
            ]);
        }

        try {
            $uploadGroups = [
                'attachments' => null,
                'documents' => 'document_auto',
                'photos' => 'photo',
            ];

            foreach ($uploadGroups as $field => $fixedKind) {
                foreach ($request->file($field, []) as $i => $uploaded) {
                    $kind = match ($fixedKind) {
                        'photo' => 'photo',
                        'document_auto' => strtolower($uploaded->getClientOriginalExtension()) === 'pdf' ? 'pdf' : 'price_list',
                        default => SourceIngestionService::classifyUploadedKind($uploaded),
                    };

                    try {
                        $ingestion->ingestUploadedFile($project, $uploaded, $kind);
                    } catch (\InvalidArgumentException $e) {
                        $project->delete();

                        return back()->withInput()->withErrors(["{$field}.{$i}" => $e->getMessage()]);
                    }
                }
            }
        } catch (\Throwable $e) {
            $project->delete();

            throw $e;
        }

        try {
            $builder->runDiscovery($project);
        } catch (\Throwable $e) {
            return redirect()
                ->route('projects.clarify', $project)
                ->with('error', 'The AI service is busy. Your sources are saved. Try again.');
        }

        return $project->fresh()->status === 'needs_clarification'
            ? redirect()->route('projects.clarify', $project)->with('info', 'Please review a few details below so we never invent facts.')
            : redirect()->route('projects.editor', $project)->with('success', 'Website generated from your verified business facts!');
    }

    public function clarify(Project $project, WebsiteBuilderService $builder): View
    {
        $project->load(['sources', 'assets']);
        $analysis = $project->extracted_analysis ?? [];
        $defaults = $project->verified_facts ?: $builder->extractVerifiedDefaults($project, $analysis);

        return view('projects.clarify', compact('project', 'analysis', 'defaults'));
    }

    public function selectCandidate(
        Request $request,
        Project $project,
        WebsiteBuilderService $builder
    ): RedirectResponse {
        @set_time_limit(120);

        $index = (int) $request->input('candidate_index', -1);
        $candidates = $project->extracted_analysis['candidate_businesses'] ?? [];
        if (! isset($candidates[$index]) || ! is_array($candidates[$index])) {
            return back()->with('error', 'Selected business candidate not found.');
        }

        try {
            $builder->researchSelectedCandidate($project, $candidates[$index]);
        } catch (\Throwable $e) {
            return back()->with('error', 'The AI service is busy. Your sources are saved. Try again.');
        }

        return redirect()
            ->route('projects.clarify', $project)
            ->with('success', 'Targeted search completed for "' . ($candidates[$index]['name'] ?? $project->business_name) . '". Please confirm the verified facts below.');
    }

    public function supplementBlocked(
        Request $request,
        Project $project,
        SourceIngestionService $ingestion,
        GeminiService $gemini,
        WebsiteBuilderService $builder
    ): RedirectResponse {
        @set_time_limit(120);

        $validated = $request->validate([
            'supplemental_notes' => ['nullable', 'string', 'max:8000'],
            'screenshots.*' => ['nullable', 'file', 'max:10240', 'mimes:jpg,jpeg,png,webp,gif,pdf,txt,csv,tsv,md,json,docx,xlsx,xml,rtf'],
        ]);

        $hasSupplementalNotes = ! empty(trim((string) ($validated['supplemental_notes'] ?? '')));
        $hasScreenshots = ! empty($request->file('screenshots'));

        if ($hasSupplementalNotes) {
            ProjectSource::create([
                'project_id' => $project->id,
                'type' => 'user_input',
                'label' => 'Owner Pasted Bio / Details',
                'status' => 'fetched',
                'extracted_text' => trim((string) $validated['supplemental_notes']),
            ]);
        }

        foreach ($request->file('screenshots', []) as $i => $file) {
            try {
                $ingestion->ingestUploadedFile($project, $file, 'screenshot');
            } catch (\InvalidArgumentException $e) {
                return back()->withErrors(["screenshots.{$i}" => $e->getMessage()]);
            }
        }

        if ($hasSupplementalNotes || $hasScreenshots) {
            $project->sources()->where('status', 'blocked')->update([
                'status' => 'supplemented',
            ]);
        }

        try {
            $analysis = $gemini->analyzeAndExtractFacts($project);
            $project->update([
                'extracted_analysis' => $analysis,
                'status' => $builder->needsClarification($project, $analysis) ? 'needs_clarification' : 'ready',
            ]);
        } catch (\Throwable $e) {
            return back()->with('error', 'The AI service is busy. Your sources are saved. Try again.');
        }

        return redirect()
            ->route('projects.clarify', $project)
            ->with('success', 'Updated sources analyzed! Review the extracted facts below.');
    }

    public function confirmClarify(
        ConfirmClarifyRequest $request,
        Project $project,
        WebsiteBuilderService $builder
    ): RedirectResponse {
        @set_time_limit(120);

        $validated = $request->validated();

        $conflictsInput = $validated['conflicts'] ?? [];
        $conflictCustom = $validated['conflict_custom'] ?? [];
        $analysisConflicts = $project->extracted_analysis['conflicts'] ?? [];

        $knownScalarFields = [
            'business_name', 'tagline', 'category', 'description',
            'address', 'city', 'phone', 'email', 'website', 'hours',
        ];

        $resolvedScalars = [];
        foreach ($knownScalarFields as $f) {
            $resolvedScalars[$f] = trim((string) ($validated[$f] ?? '')) ?: null;
        }

        $services = [];
        $names = $validated['services_name'] ?? [];
        $descs = $validated['services_description'] ?? [];
        $prices = $validated['services_price'] ?? [];
        foreach ($names as $idx => $name) {
            $name = trim((string) $name);
            if ($name === '') {
                continue;
            }
            $services[] = [
                'name' => $name,
                'description' => trim((string) ($descs[$idx] ?? '')),
                'price' => trim((string) ($prices[$idx] ?? '')),
            ];
        }

        $extraFacts = [];
        $conflictErrors = [];

        foreach ($analysisConflicts as $conflict) {
            $field = (string) ($conflict['field'] ?? '');
            if ($field === '') {
                continue;
            }
            $label = (string) ($conflict['label'] ?? ucfirst($field));
            $choice = $conflictsInput[$field] ?? null;

            if ($field === 'services') {
                if ($choice === '__clear__') {
                    $services = [];
                    continue;
                }
                if ($choice !== null && $choice !== '' && $choice !== '__custom__' && ctype_digit((string) $choice)) {
                    $optIdx = (int) $choice;
                    $optVal = $conflict['options'][$optIdx]['value'] ?? null;
                    if (is_array($optVal) && $services === []) {
                        foreach ($optVal as $item) {
                            if (! is_array($item) || trim((string) ($item['name'] ?? '')) === '') {
                                continue;
                            }
                            $services[] = [
                                'name' => trim((string) $item['name']),
                                'description' => trim((string) ($item['description'] ?? '')),
                                'price' => trim((string) ($item['price'] ?? '')),
                                'source' => $conflict['options'][$optIdx]['source'] ?? 'source',
                            ];
                        }
                    }
                    continue;
                }
                if ($services !== [] || $choice === '__custom__') {
                    continue;
                }
                $conflictErrors["conflicts.{$field}"] = "Please resolve or clear the conflict for {$label}.";
                continue;
            }

            if (in_array($field, $knownScalarFields, true)) {
                if ($choice === '__clear__') {
                    if ($field === 'business_name') {
                        $conflictErrors["conflicts.{$field}"] = 'Business name is required and cannot be cleared.';
                    } else {
                        $resolvedScalars[$field] = null;
                    }
                    continue;
                }

                $customVal = trim((string) ($conflictCustom[$field] ?? ($resolvedScalars[$field] ?? '')));
                if ($choice === '__custom__') {
                    if ($customVal === '') {
                        $conflictErrors["conflicts.{$field}"] = "Please enter a custom value or clear {$label}.";
                    } else {
                        $resolvedScalars[$field] = $customVal;
                    }
                    continue;
                }

                if ($choice !== null && trim((string) $choice) !== '') {
                    $resolvedScalars[$field] = trim((string) $choice);
                    continue;
                }

                if ($customVal !== '') {
                    $resolvedScalars[$field] = $customVal;
                    continue;
                }

                $conflictErrors["conflicts.{$field}"] = "Please resolve or clear the conflict for {$label}.";
                continue;
            }

            // Unknown conflict field
            if ($choice === '__clear__') {
                continue;
            }
            $customUnknown = trim((string) ($conflictCustom[$field] ?? ''));
            if ($choice === '__custom__') {
                if ($customUnknown === '') {
                    $conflictErrors["conflicts.{$field}"] = "Please enter a value or clear {$label}.";
                } else {
                    $extraFacts[$field] = ['value' => $customUnknown, 'source' => 'user'];
                }
                continue;
            }
            if ($choice !== null && trim((string) $choice) !== '') {
                $extraFacts[$field] = ['value' => trim((string) $choice), 'source' => 'resolved'];
                continue;
            }
            if ($customUnknown !== '') {
                $extraFacts[$field] = ['value' => $customUnknown, 'source' => 'user'];
                continue;
            }

            $conflictErrors["conflicts.{$field}"] = "Please resolve or clear the conflict for {$label}.";
        }

        if ($conflictErrors !== []) {
            return back()->withInput()->withErrors($conflictErrors);
        }

        $highlights = collect(preg_split('/\r\n|\r|\n/', (string) ($validated['highlights_text'] ?? '')))
            ->map(fn ($line) => trim((string) $line))
            ->filter()
            ->values()
            ->all();

        $socialLinks = $request->has('social_links_text')
            ? collect(preg_split('/[\r\n,]+/', (string) ($validated['social_links_text'] ?? '')))
                ->map(fn ($u) => trim((string) $u))
                ->filter()
                ->unique()
                ->values()
                ->all()
            : array_values(array_filter($project->social_links ?? []));

        $verifiedFacts = [
            'business_name' => $resolvedScalars['business_name'] ?: trim($validated['business_name']),
            'tagline' => $resolvedScalars['tagline'],
            'category' => $resolvedScalars['category'],
            'description' => $resolvedScalars['description'],
            'address' => $resolvedScalars['address'],
            'city' => $resolvedScalars['city'],
            'phone' => $resolvedScalars['phone'],
            'email' => $resolvedScalars['email'],
            'website' => $resolvedScalars['website'],
            'hours' => $resolvedScalars['hours'],
            'google_business_url' => $project->google_business_url,
            'social_links' => $socialLinks,
            'services' => $services,
            'highlights' => $highlights,
        ];
        if ($extraFacts !== []) {
            $verifiedFacts['extra'] = $extraFacts;
        }

        try {
            $analysis = $project->extracted_analysis ?? [];
            $analysis['conflicts'] = [];
            $updates = [
                'social_links' => $socialLinks,
                'extracted_analysis' => $analysis,
            ];
            if (empty($project->theme_config['slug_customized'])) {
                $project->updateWithUniqueSlug(
                    $updates,
                    $verifiedFacts['business_name'],
                    $verifiedFacts['city'] ?? null
                );
            } else {
                $project->update($updates);
            }
            $builder->generateAndPersistSite($project, $verifiedFacts);
        } catch (\Throwable $e) {
            return redirect()
                ->route('projects.clarify', $project)
                ->with('error', 'The AI service is busy. Your sources are saved. Try again.');
        }

        return redirect()
            ->route('projects.editor', $project)
            ->with('success', 'Your website has been built strictly from your verified facts!');
    }

    public function editor(Project $project): View
    {
        $project->load(['sections', 'photos', 'sources']);
        $photosById = $project->photos->keyBy('id');

        return view('projects.editor', compact('project', 'photosById'));
    }

    public function updateSection(
        UpdateSectionRequest $request,
        Project $project,
        SiteSection $section,
        WebsiteBuilderService $builder
    ): RedirectResponse {
        abort_unless($section->project_id === $project->id, 404);

        $validated = $request->validated();
        $isVisible = $request->boolean('is_visible');
        $title = trim((string) ($validated['title'] ?? $section->title)) ?: $section->title;
        $content = $section->content ?? [];
        $verifiedFacts = $project->verified_facts ?? [];

        switch ($section->section_key) {
            case 'hero':
                $headline = trim((string) ($validated['headline'] ?? ''));
                $subheadline = trim((string) ($validated['subheadline'] ?? ''));
                if ($unverified = $builder->findUnverifiedContactInText($headline, $verifiedFacts)) {
                    return back()
                        ->withInput()
                        ->withErrors(['headline' => "Headline contains an unverified phone number or email ({$unverified}). Please confirm it in the Contact section first."])
                        ->with('error', "Headline contains an unverified phone number or email ({$unverified}). Please confirm it in the Contact section first.");
                }
                if ($unverifiedSub = $builder->findUnverifiedContactInText($subheadline, $verifiedFacts)) {
                    return back()
                        ->withInput()
                        ->withErrors(['subheadline' => "Subheadline contains an unverified phone number or email ({$unverifiedSub}). Please confirm it in the Contact section first."])
                        ->with('error', "Subheadline contains an unverified phone number or email ({$unverifiedSub}). Please confirm it in the Contact section first.");
                }
                $content['badge'] = trim((string) ($validated['badge'] ?? ''));
                $content['headline'] = $headline;
                $content['subheadline'] = $subheadline;
                $content['cta_text'] = trim((string) ($validated['cta_text'] ?? ''));
                $coverId = $validated['cover_photo_id'] ?? null;
                $validIds = $project->photos()->pluck('id')->all();
                $content['cover_photo_id'] = ($coverId && in_array((int) $coverId, $validIds, true)) ? (int) $coverId : null;
                break;

            case 'about':
                $content['heading'] = trim((string) ($validated['heading'] ?? ''));
                $content['story'] = trim((string) ($validated['story'] ?? ''));
                $content['highlights'] = collect(preg_split('/\r\n|\r|\n/', (string) ($validated['highlights_text'] ?? '')))
                    ->map(fn ($l) => trim((string) $l))
                    ->filter()
                    ->values()
                    ->all();
                break;

            case 'services':
                $content['heading'] = trim((string) ($validated['heading'] ?? ''));
                $content['subtitle'] = trim((string) ($validated['subtitle'] ?? ''));
                $items = [];
                $itemDescriptions = $validated['item_description'] ?? [];
                $itemPrices = $validated['item_price'] ?? [];
                foreach ($validated['item_name'] ?? [] as $i => $name) {
                    $name = trim((string) $name);
                    if ($name === '') {
                        continue;
                    }
                    $items[] = [
                        'name' => $name,
                        'description' => trim((string) ($itemDescriptions[$i] ?? '')),
                        'price' => trim((string) ($itemPrices[$i] ?? '')),
                        'source' => 'user',
                    ];
                }
                $content['items'] = $items;
                $verifiedFacts['services'] = $items;

                $analysis = $project->extracted_analysis ?? [];
                $analysis['facts']['services'] = $items;
                $project->update([
                    'verified_facts' => $verifiedFacts,
                    'extracted_analysis' => $analysis,
                ]);
                break;

            case 'gallery':
                $content['heading'] = trim((string) ($validated['heading'] ?? ''));
                $content['subtitle'] = trim((string) ($validated['subtitle'] ?? ''));
                $validIds = $project->photos()->pluck('id')->all();
                $selected = array_map('intval', (array) ($validated['photo_ids'] ?? []));
                $content['photo_ids'] = array_values(array_intersect($selected, $validIds));
                break;

            case 'contact':
                $content['heading'] = trim((string) ($validated['heading'] ?? ''));
                $contactFields = [
                    'phone' => trim((string) ($validated['phone'] ?? '')),
                    'email' => trim((string) ($validated['email'] ?? '')),
                    'address' => trim((string) ($validated['address'] ?? '')),
                    'city' => trim((string) ($validated['city'] ?? '')),
                    'hours' => trim((string) ($validated['hours'] ?? '')),
                    'website' => trim((string) ($validated['website'] ?? '')),
                    'google_business_url' => trim((string) ($validated['google_business_url'] ?? '')),
                ];

                $analysis = $project->extracted_analysis ?? [];
                foreach ($contactFields as $field => $val) {
                    $content[$field] = $val;
                    $verifiedFacts[$field] = $val !== '' ? $val : null;
                    $analysis['facts'][$field] = [
                        'value' => $val !== '' ? $val : null,
                        'source' => 'user',
                    ];
                }

                $project->update([
                    'city' => $verifiedFacts['city'] ?? $project->city,
                    'google_business_url' => $verifiedFacts['google_business_url'] ?? $project->google_business_url,
                    'verified_facts' => $verifiedFacts,
                    'extracted_analysis' => $analysis,
                ]);
                break;
        }

        $section->update([
            'title' => $title,
            'is_visible' => $isVisible,
            'content' => $content,
        ]);
        $project->touch();

        return redirect()
            ->route('projects.editor', $project)
            ->with('success', "Saved changes to '{$title}'.");
    }

    public function updateTheme(UpdateThemeRequest $request, Project $project, WebsiteBuilderService $builder): RedirectResponse
    {
        $validated = array_filter($request->validated(), static fn ($v) => $v !== null && $v !== '');
        $existing = $project->theme_config ?? [];

        // If the user switches presets (e.g., luxury dark -> modern light), drop stale surface/text
        // overrides unless explicitly submitted in the same request so dark/light flips cleanly.
        $base = $existing;
        if (isset($validated['preset'], $existing['preset']) && $validated['preset'] !== $existing['preset']) {
            foreach (['surface_color', 'surface_alt_color', 'card_color', 'text_color', 'muted_color'] as $surfaceKey) {
                if (! array_key_exists($surfaceKey, $validated)) {
                    unset($base[$surfaceKey]);
                }
            }
        }

        // Preserve backwards compatibility when only preset/primary/accent are submitted,
        // while keeping extended color-theory & layout tokens synchronized.
        $merged = array_merge($base, $validated);
        $hasExtendedInput = array_key_exists('layout_style', $validated)
            || array_key_exists('font_pairing', $validated)
            || array_key_exists('surface_color', $validated)
            || (isset($validated['preset'], $existing['preset']) && $validated['preset'] !== $existing['preset']);

        if ($hasExtendedInput) {
            $merged = $builder->buildHarmonicTheme($merged, $project->verified_facts ?? [], $base);
        } elseif (! empty($existing['slug_customized'])) {
            $merged['slug_customized'] = true;
        }

        $project->update(['theme_config' => $merged]);

        return redirect()
            ->route('projects.editor', $project)
            ->with('success', 'Theme updated.');
    }

    public function regenerateSection(
        Request $request,
        Project $project,
        SiteSection $section,
        GeminiService $gemini,
        WebsiteBuilderService $builder
    ): RedirectResponse {
        @set_time_limit(120);
        abort_unless($section->project_id === $project->id, 404);

        $instruction = trim((string) $request->input('instruction', '')) ?: null;

        try {
            $newContent = $gemini->regenerateSection($project, $section, $instruction);
            $merged = array_merge($section->content ?? [], $newContent);
            $validIds = $project->photos()->pluck('id')->all();
            $enforced = $builder->enforceVerifiedSectionContent(
                $section->section_key,
                $merged,
                $project->verified_facts ?? [],
                $validIds,
                $project->notes
            );

            $section->update(['content' => $enforced]);
            $project->touch();
        } catch (\Throwable $e) {
            return redirect()
                ->route('projects.editor', $project)
                ->with('error', 'The AI service is busy. Your sources are saved. Try again.');
        }

        return redirect()
            ->route('projects.editor', $project)
            ->with('success', "Regenerated '{$section->title}' section from verified facts.");
    }

    public function moveSection(Request $request, Project $project, SiteSection $section): RedirectResponse
    {
        abort_unless($section->project_id === $project->id, 404);

        $direction = $request->input('direction');
        if (! in_array($direction, ['up', 'down'], true)) {
            return redirect()->route('projects.editor', $project);
        }

        $moved = DB::transaction(function () use ($project, $section, $direction): bool {
            $sections = $project->sections()->orderBy('sort_order')->orderBy('id')->lockForUpdate()->get()->values();
            $idx = $sections->search(fn ($s) => $s->id === $section->id);
            if ($idx === false) {
                return false;
            }

            $swapIdx = $direction === 'up' ? $idx - 1 : $idx + 1;
            if (! isset($sections[$swapIdx])) {
                return false;
            }

            foreach ($sections as $i => $item) {
                $expectedOrder = $i + 1;
                if ((int) $item->sort_order !== $expectedOrder) {
                    $item->update(['sort_order' => $expectedOrder]);
                } else {
                    $item->sort_order = $expectedOrder;
                }
            }

            $current = $sections[$idx];
            $other = $sections[$swapIdx];
            $currentOrder = $current->sort_order;
            $current->update(['sort_order' => $other->sort_order]);
            $other->update(['sort_order' => $currentOrder]);

            $project->touch();

            return true;
        });

        return $moved
            ? redirect()->route('projects.editor', $project)->with('success', 'Section order updated.')
            : redirect()->route('projects.editor', $project);
    }

    public function uploadPhotos(
        Request $request,
        Project $project,
        SourceIngestionService $ingestion
    ): RedirectResponse {
        $request->validate([
            'photos' => ['required', 'array'],
            'photos.*' => ['file', 'mimes:jpg,jpeg,png,webp,gif', 'max:10240'],
        ]);

        foreach ($request->file('photos', []) as $i => $photo) {
            try {
                $ingestion->ingestUploadedFile($project, $photo, 'photo');
            } catch (\InvalidArgumentException $e) {
                return back()->withErrors(["photos.{$i}" => $e->getMessage()]);
            }
        }

        $allPhotoIds = $project->photos()->pluck('id')->all();
        $gallery = $project->sections()->where('section_key', 'gallery')->first();
        if ($gallery) {
            $content = $gallery->content ?? [];
            $content['photo_ids'] = $allPhotoIds;
            $gallery->update(['content' => $content, 'is_visible' => ! empty($allPhotoIds)]);
        }
        $project->touch();

        return redirect()
            ->route('projects.editor', $project)
            ->with('success', 'Uploaded new photos to your gallery.');
    }

    public function deletePhoto(Project $project, ProjectAsset $asset): RedirectResponse
    {
        abort_unless($asset->project_id === $project->id, 404);

        $filePath = $asset->file_path;
        $deletedId = (int) $asset->id;

        DB::transaction(function () use ($project, $asset, $deletedId): void {
            foreach ($project->sections()->whereIn('section_key', ['hero', 'gallery'])->lockForUpdate()->get() as $section) {
                $content = $section->content ?? [];

                if ($section->section_key === 'hero' && (int) ($content['cover_photo_id'] ?? 0) === $deletedId) {
                    $content['cover_photo_id'] = null;
                    $section->update(['content' => $content]);
                }

                if ($section->section_key === 'gallery' && is_array($content['photo_ids'] ?? null)) {
                    $filtered = array_values(array_filter(
                        $content['photo_ids'],
                        fn ($id) => (int) $id !== $deletedId
                    ));
                    $content['photo_ids'] = $filtered;
                    $section->update([
                        'content' => $content,
                        'is_visible' => ! empty($filtered),
                    ]);
                }
            }

            $asset->delete();
            $project->touch();
        });

        if ($filePath && Storage::disk('local')->exists($filePath)) {
            Storage::disk('local')->delete($filePath);
        }

        return redirect()
            ->route('projects.editor', $project)
            ->with('success', 'Photo removed.');
    }

    public function updateSlug(UpdateSlugRequest $request, Project $project): RedirectResponse
    {
        $validated = $request->validated();

        $theme = $project->theme_config ?? [
            'preset' => 'luxury',
            'primary_color' => '#09090b',
            'accent_color' => '#d4af37',
        ];
        $theme['slug_customized'] = true;

        $project->update([
            'slug' => $validated['slug'],
            'theme_config' => $theme,
        ]);

        return redirect()
            ->route('projects.editor', $project)
            ->with('success', 'Public URL slug updated to /site/' . $project->slug);
    }

    public function publish(Project $project): RedirectResponse
    {
        if (empty($project->slug)) {
            $project->updateWithUniqueSlug([
                'status' => 'published',
                'published_at' => now(),
            ], $project->business_name, $project->city);
        } else {
            $project->update([
                'status' => 'published',
                'published_at' => now(),
            ]);
        }

        return redirect()
            ->route('projects.editor', $project)
            ->with('success', 'Website published! Live URL: ' . route('sites.show', $project->slug));
    }

    public function unpublish(Project $project): RedirectResponse
    {
        $project->update(['status' => 'ready']);

        return redirect()
            ->route('projects.editor', $project)
            ->with('info', 'Website unpublished (still saved as draft).');
    }

    public function destroy(Project $project): RedirectResponse
    {
        $project->delete();

        return redirect()->route('projects.index')->with('success', 'Project deleted.');
    }
}
