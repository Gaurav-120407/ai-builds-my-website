@extends('layouts.app')

@section('title', 'Verify Facts — ' . $project->business_name)

@php
    $candidates = $analysis['candidate_businesses'] ?? [];
    $conflicts = $analysis['conflicts'] ?? [];
    $missingFields = $analysis['missing_fields'] ?? [];
    $factsMeta = $analysis['facts'] ?? [];
    $blockedSources = $project->sources->where('status', 'blocked');
    $knownScalarKeys = ['business_name', 'tagline', 'category', 'description', 'address', 'city', 'phone', 'email', 'website', 'hours'];
    $conflictingFields = collect($conflicts)->pluck('field')->filter()->all();

    $sourceTag = static function (string $field) use ($factsMeta): ?string {
        $src = trim((string) ($factsMeta[$field]['source'] ?? ''));
        return $src !== '' ? $src : null;
    };

    $initialServices = old('services_name')
        ? collect(old('services_name'))->map(fn ($name, $i) => [
            'name' => $name,
            'description' => old('services_description.' . $i, ''),
            'price' => old('services_price.' . $i, ''),
        ])->values()->all()
        : ($defaults['services'] ?? []);
@endphp

@section('content')
<div class="max-w-5xl mx-auto space-y-6"
    x-data="{
        services: @js($initialServices),
        selectedCandidateIdx: null,
        showResearch: false,
        addService() { this.services.push({ name: '', description: '', price: '' }); },
        removeService(idx) { this.services.splice(idx, 1); },
        setFieldValue(field, val) {
            const el = document.getElementById('fact_' + field);
            if (el) { el.value = val ?? ''; }
        },
        applyCandidate(c, idx) {
            this.selectedCandidateIdx = idx;
            if (c.name) this.setFieldValue('business_name', c.name);
            if (c.category) this.setFieldValue('category', c.category);
            if (c.address) this.setFieldValue('address', c.address);
            if (c.phone) this.setFieldValue('phone', c.phone);
            if (c.website) this.setFieldValue('website', c.website);
            if (c.summary) this.setFieldValue('description', c.summary);
        }
    }">

    <div class="flex flex-wrap items-center justify-between gap-4">
        <div>
            <p class="text-[11px] font-bold uppercase tracking-[0.22em] text-[#e5c158]">Step 02 · Golden Rule Verification</p>
            <div class="flex flex-wrap items-center gap-3 mt-1">
                <h1 class="font-display text-3xl sm:text-4xl font-bold text-[#faf6ee]">Verify Facts for {{ $project->business_name }}</h1>
                @php
                    $clarifyBadgeClasses = match ($project->status) {
                        'published' => 'bg-emerald-500/15 text-emerald-300 border-emerald-500/35',
                        'needs_clarification' => 'bg-amber-500/15 text-amber-300 border-amber-500/35',
                        'ready' => 'bg-[#d4af37]/15 text-[#f3dfb0] border-[#d4af37]/40',
                        default => 'bg-white/5 text-[#b6afa2] border-white/10',
                    };
                @endphp
                <span class="rounded-full px-3 py-0.5 text-[11px] font-semibold border {{ $clarifyBadgeClasses }}">
                    {{ str_replace('_', ' ', ucfirst($project->status)) }}
                </span>
            </div>
            <p class="text-sm text-[#a8a092] mt-1">Every field shows its exact source. Leave anything empty to omit it—we never invent facts.</p>
        </div>
        @if ($project->sections()->exists())
            <a href="{{ route('projects.editor', $project) }}" class="rounded-xl border border-[#d4af37]/35 bg-[#d4af37]/10 px-4 py-2 text-xs font-semibold text-[#f3dfb0] hover:bg-[#d4af37]/20 transition focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[#e5c158]">
                Back to Studio Editor →
            </a>
        @endif
    </div>

    {{-- Sources Status Summary + Raw Research Drawer --}}
    <div class="obsidian-card rounded-2xl p-6 space-y-4">
        <div class="flex flex-wrap items-center justify-between gap-3">
            <h2 class="text-xs font-bold uppercase tracking-[0.18em] text-[#e5c158]">Sources Inspected ({{ $project->sources->count() }})</h2>
            @if ($project->raw_research)
                <button type="button" @click="showResearch = !showResearch" class="rounded-lg px-2 py-1 text-xs font-semibold text-[#e5c158] hover:underline cursor-pointer focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[#e5c158]">
                    <span x-text="showResearch ? 'Hide Raw Research ▲' : 'View Raw Research ▼'"></span>
                </button>
            @endif
        </div>

        <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
            @foreach ($project->sources as $source)
                @php
                    $isBlocked = $source->status === 'blocked';
                    $statusStyle = match ($source->status) {
                        'fetched', 'supplemented' => 'bg-emerald-500/15 text-emerald-300 border-emerald-500/35',
                        'ready_for_ai' => 'bg-[#d4af37]/15 text-[#f3dfb0] border-[#d4af37]/40',
                        'blocked' => 'bg-amber-500/15 text-amber-300 border-amber-500/40',
                        default => 'bg-rose-500/15 text-rose-300 border-rose-500/40',
                    };
                @endphp
                <div class="{{ $isBlocked ? 'sm:col-span-2 rounded-xl border border-amber-500/40 bg-amber-950/20 p-4 sm:p-5 grid grid-cols-1 lg:grid-cols-12 gap-4 items-start' : 'rounded-xl border border-white/10 bg-[#0b0b0e] p-3.5 flex items-start justify-between gap-3' }}">
                    <div class="{{ $isBlocked ? 'lg:col-span-5 flex items-start justify-between gap-3' : 'contents' }}">
                        <div class="min-w-0">
                            <p class="text-xs font-semibold text-[#f4efe6] truncate">{{ $source->label ?: $source->type }}</p>
                            <p class="text-[10px] text-[#8f887b] uppercase tracking-wider mt-0.5">{{ str_replace('_', ' ', $source->type) }}</p>
                            @if ($source->error_message)
                                <p class="text-xs text-amber-300/90 mt-1.5">{{ $source->error_message }}</p>
                            @endif
                            @if ($isBlocked)
                                <p class="text-xs text-amber-100/80 mt-2 leading-relaxed">
                                    Paste bio, address, phone, prices, or hours from this page or upload a screenshot—we never guess blocked profiles.
                                </p>
                            @endif
                        </div>
                        <span class="shrink-0 rounded-full border px-2.5 py-0.5 text-[10px] font-semibold uppercase tracking-wide {{ $statusStyle }}">
                            {{ str_replace('_', ' ', $source->status) }}
                        </span>
                    </div>

                    @if ($isBlocked)
                        <form action="{{ route('projects.supplement', $project) }}" method="POST" enctype="multipart/form-data"
                            class="lg:col-span-7 space-y-3 rounded-xl border border-amber-500/25 bg-[#0b0b0e] p-3.5"
                            x-data="{ reanalyzing: false }" @submit="reanalyzing = true">
                            @csrf
                            <div>
                                <label for="supplemental_notes_{{ $source->id }}" class="block text-[11px] font-semibold uppercase tracking-wider text-amber-200 mb-1">
                                    Paste Bio, Hours, Prices, or Contact Info
                                </label>
                                <textarea id="supplemental_notes_{{ $source->id }}" name="supplemental_notes" rows="3"
                                    placeholder="Paste text from {{ $source->label ?: 'this blocked page' }} here..."
                                    class="w-full rounded-xl border border-amber-500/30 bg-[#121217] px-3.5 py-2.5 text-sm text-[#f7f2e8] placeholder-[#6e6659] focus:border-amber-400 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-amber-300"></textarea>
                            </div>
                            <div class="flex flex-wrap items-end justify-between gap-3" x-data="multiFileUploader()">
                                <div class="min-w-0 flex-1 space-y-2">
                                    <div class="flex flex-wrap items-center justify-between gap-2">
                                        <label for="screenshots_{{ $source->id }}" class="block text-[11px] font-semibold uppercase tracking-wider text-amber-200">
                                            Screenshots, PDFs or Files (Optional)
                                        </label>
                                        <label for="screenshots_{{ $source->id }}" class="rounded-lg border border-amber-400/40 bg-amber-500/20 px-2.5 py-1 text-[11px] font-semibold text-amber-100 hover:bg-amber-500/30 cursor-pointer">
                                            + Add Files
                                        </label>
                                    </div>
                                    <input id="screenshots_{{ $source->id }}" type="file" name="screenshots[]" x-ref="fileInput" multiple
                                        accept=".jpg,.jpeg,.png,.webp,.gif,.pdf,.txt,.csv,.tsv,.md,.json,.docx,.xlsx,.xml,.rtf"
                                        @change="addFiles($event.target.files)"
                                        class="visually-hidden">
                                    <template x-if="files.length > 0">
                                        <div class="flex flex-wrap gap-1.5 pt-1">
                                            <template x-for="item in files" :key="item.id">
                                                <span class="inline-flex items-center gap-1.5 rounded-lg border border-amber-400/30 bg-amber-500/10 px-2 py-1 text-[11px] text-amber-100">
                                                    <span class="max-w-[140px] truncate" x-text="item.name"></span>
                                                    <button type="button" @click="removeFile(item.id)" :aria-label="'Remove ' + item.name"
                                                        class="h-5 w-5 rounded hover:bg-rose-500/30 text-amber-200 hover:text-rose-200 font-bold flex items-center justify-center cursor-pointer">×</button>
                                                </span>
                                            </template>
                                        </div>
                                    </template>
                                    <p class="sr-only" role="status" aria-live="polite" x-text="statusMessage"></p>
                                </div>
                                <button type="submit" :disabled="reanalyzing"
                                    class="gold-btn shrink-0 rounded-xl px-4 py-2 text-xs font-bold disabled:opacity-60 cursor-pointer focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[#f7e3a1]">
                                    <span x-text="reanalyzing ? 'Re-analyzing...' : 'Re-analyze with Pasted Info / Screenshots'"></span>
                                </button>
                            </div>
                        </form>
                    @endif
                </div>
            @endforeach
        </div>

        @if ($project->raw_research)
            <div x-show="showResearch" x-cloak class="rounded-xl border border-[#d4af37]/25 bg-[#08080a] p-4 text-xs text-[#cfc8ba] whitespace-pre-wrap max-h-64 overflow-y-auto font-mono leading-relaxed">{{ $project->raw_research }}</div>
        @endif
    </div>

    {{-- Edge Case: Multiple Businesses With Same Name --}}
    @if (count($candidates) >= 2)
        <div class="rounded-2xl border border-[#d4af37]/40 bg-[#15120a] p-6 space-y-4">
            <div>
                <h2 class="font-display text-2xl font-bold text-[#f7e3a1]">Multiple Businesses Found for "{{ $project->business_name }}"</h2>
                <p class="text-sm text-[#cfc8ba] mt-1">Pick your exact business to fill the form instantly, or run a targeted web search for that specific listing:</p>
            </div>
            <div class="grid grid-cols-1 md:grid-cols-2 gap-3.5">
                @foreach ($candidates as $idx => $candidate)
                    <div :class="selectedCandidateIdx === {{ $idx }} ? 'ring-2 ring-[#d4af37] border-[#d4af37]' : 'border-white/10'"
                        class="rounded-xl border bg-[#0b0b0e] p-4 flex flex-col justify-between gap-3 transition">
                        <div class="space-y-1 text-xs">
                            <p class="text-sm font-bold text-[#faf6ee]">{{ $candidate['name'] ?? $project->business_name }}</p>
                            @if (!empty($candidate['category']))<p class="text-[#e5c158] font-medium">{{ $candidate['category'] }}</p>@endif
                            @if (!empty($candidate['address']))<p class="text-[#b6afa2]">Address: {{ $candidate['address'] }}</p>@endif
                            @if (!empty($candidate['phone']))<p class="text-[#b6afa2]">Phone: {{ $candidate['phone'] }}</p>@endif
                            @if (!empty($candidate['website']))<p class="text-[#9c9588] truncate">Web: {{ $candidate['website'] }}</p>@endif
                            @if (!empty($candidate['summary']))<p class="text-[#9c9588] mt-1">{{ $candidate['summary'] }}</p>@endif
                            @if (!empty($candidate['source']))<p class="text-[11px] text-[#767065]">Source: {{ $candidate['source'] }}</p>@endif
                        </div>
                        <div class="flex flex-col sm:flex-row gap-2">
                            <button type="button" @click="applyCandidate(@js($candidate), {{ $idx }})"
                                :class="selectedCandidateIdx === {{ $idx }} ? 'bg-emerald-500 text-zinc-950' : 'border border-[#d4af37]/40 bg-[#d4af37]/10 text-[#f3dfb0] hover:bg-[#d4af37]/20'"
                                class="flex-1 rounded-lg px-3 py-2 text-xs font-bold cursor-pointer focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[#e5c158]">
                                <span x-text="selectedCandidateIdx === {{ $idx }} ? '✓ Filled Below' : 'Fill Form'"></span>
                            </button>
                            <form action="{{ route('projects.select_candidate', $project) }}" method="POST" class="flex-1" x-data="{ fetching: false }" @submit="fetching = true">
                                @csrf
                                <input type="hidden" name="candidate_index" value="{{ $idx }}">
                                <button type="submit" :disabled="fetching" class="w-full gold-btn rounded-lg px-3 py-2 text-xs font-bold disabled:opacity-60 cursor-pointer focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[#f7e3a1]">
                                    <span x-text="fetching ? 'Researching...' : 'Select & Research'"></span>
                                </button>
                            </form>
                        </div>
                    </div>
                @endforeach
            </div>
        </div>
    @endif

    {{-- Main Verification & Conflict Resolution Form --}}
    <form action="{{ route('projects.clarify.confirm', $project) }}" method="POST" class="space-y-6" x-data="{ building: false }" @submit="building = true">
        @csrf

        {{-- Edge Case: Conflicting Sources --}}
        @if (count($conflicts) > 0)
            <div class="rounded-2xl border border-rose-500/40 bg-rose-950/25 p-6 space-y-4">
                <div>
                    <h2 class="font-display text-2xl font-bold text-rose-200">Sources Disagree on Some Facts</h2>
                    <p class="text-sm text-rose-100/80 mt-1">Choose the accurate option for each conflict—or explicitly clear/enter a custom value:</p>
                </div>
                <div class="space-y-4">
                    @foreach ($conflicts as $conflict)
                        @php $field = (string) ($conflict['field'] ?? 'unknown'); @endphp
                        <div class="rounded-xl border border-rose-500/25 bg-[#0b0b0e] p-4 space-y-2.5">
                            <p class="text-sm font-bold text-[#faf6ee]">{{ $conflict['label'] ?? ucfirst(str_replace('_', ' ', $field)) }}</p>

                            @if ($field === 'services')
                                <div class="space-y-3">
                                    @foreach ($conflict['options'] ?? [] as $idx => $opt)
                                        @php $optItems = is_array($opt['value'] ?? null) ? $opt['value'] : []; @endphp
                                        <label class="block rounded-lg border border-white/10 bg-[#141419] p-3 cursor-pointer hover:border-[#d4af37]/50">
                                            <div class="flex items-center gap-2.5 text-sm text-[#e7e1d5]">
                                                <input type="radio" name="conflicts[services]" value="{{ $idx }}"
                                                    @checked(old('conflicts.services') === (string) $idx)
                                                    @change="services = @js(array_map(fn ($s) => ['name' => $s['name'] ?? '', 'description' => $s['description'] ?? '', 'price' => $s['price'] ?? ''], $optItems))"
                                                    class="accent-[#d4af37]">
                                                <span class="font-semibold">Use this list</span>
                                                <span class="text-xs text-[#8f887b]">({{ $opt['source'] ?? 'Source' }})</span>
                                            </div>
                                            @if ($optItems !== [])
                                                <ul class="mt-2 pl-6 space-y-1 text-xs text-[#b6afa2] list-disc">
                                                    @foreach ($optItems as $sItem)
                                                        <li>{{ $sItem['name'] ?? '' }}{{ !empty($sItem['price']) ? ' — ' . $sItem['price'] : '' }}</li>
                                                    @endforeach
                                                </ul>
                                            @endif
                                        </label>
                                    @endforeach
                                    <label class="flex items-center gap-2.5 text-sm text-[#cfc8ba] cursor-pointer">
                                        <input type="radio" name="conflicts[services]" value="__custom__" @checked(old('conflicts.services') === '__custom__') class="accent-[#d4af37]">
                                        <span>Edit custom services list below</span>
                                    </label>
                                    <label class="flex items-center gap-2.5 text-sm text-[#9c9588] cursor-pointer">
                                        <input type="radio" name="conflicts[services]" value="__clear__" @checked(old('conflicts.services') === '__clear__') @change="services = []" class="accent-[#d4af37]">
                                        <span>Clear &amp; omit services section</span>
                                    </label>
                                </div>
                            @else
                                <div class="space-y-2">
                                    @foreach ($conflict['options'] ?? [] as $idx => $opt)
                                        @php $optVal = is_array($opt['value'] ?? null) ? json_encode($opt['value']) : (string) ($opt['value'] ?? ''); @endphp
                                        <label class="flex items-center gap-2.5 text-sm text-[#e7e1d5] cursor-pointer">
                                            <input type="radio" name="conflicts[{{ $field }}]" value="{{ $optVal }}"
                                                @checked(old("conflicts.{$field}") === $optVal)
                                                @change="setFieldValue('{{ $field }}', @js($optVal))"
                                                class="accent-[#d4af37]">
                                            <span class="font-medium">{{ $optVal }}</span>
                                            <span class="text-xs text-[#8f887b]">({{ $opt['source'] ?? 'Source' }})</span>
                                        </label>
                                    @endforeach
                                    <label class="flex items-center gap-2.5 text-sm text-[#cfc8ba] cursor-pointer">
                                        <input type="radio" name="conflicts[{{ $field }}]" value="__custom__" @checked(old("conflicts.{$field}") === '__custom__') class="accent-[#d4af37]">
                                        <span>Use custom value</span>
                                    </label>
                                    @if (! in_array($field, $knownScalarKeys, true))
                                        <label for="conflict_custom_{{ $field }}" class="sr-only">Custom value for {{ $conflict['label'] ?? $field }}</label>
                                        <input id="conflict_custom_{{ $field }}" type="text" name="conflict_custom[{{ $field }}]" value="{{ old("conflict_custom.{$field}") }}"
                                            placeholder="Enter custom value for {{ $conflict['label'] ?? $field }}"
                                            class="w-full rounded-lg border border-white/10 bg-[#141419] px-3 py-1.5 text-xs text-[#f7f2e8] focus:border-[#d4af37] focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[#e5c158]">
                                    @endif
                                    @if ($field !== 'business_name')
                                        <label class="flex items-center gap-2.5 text-sm text-[#9c9588] cursor-pointer">
                                            <input type="radio" name="conflicts[{{ $field }}]" value="__clear__" @checked(old("conflicts.{$field}") === '__clear__') @change="setFieldValue('{{ $field }}', '')" class="accent-[#d4af37]">
                                            <span>Clear / leave blank on website</span>
                                        </label>
                                    @endif
                                </div>
                            @endif
                        </div>
                    @endforeach
                </div>
            </div>
        @endif

        {{-- Missing Info Questions --}}
        @if (count($missingFields) > 0)
            <div class="obsidian-card rounded-2xl p-5">
                <h2 class="text-xs font-bold uppercase tracking-[0.18em] text-[#e5c158] mb-2">Information Not Found in Any Source</h2>
                <p class="text-xs text-[#9c9588] mb-3">Fill these in below if applicable, or leave blank to omit them from the generated website:</p>
                <ul class="space-y-1.5 text-xs text-[#d6cfc2] list-disc list-inside">
                    @foreach ($missingFields as $mf)
                        <li><span class="font-semibold text-[#faf6ee]">{{ $mf['label'] ?? $mf['field'] }}:</span> {{ $mf['question'] ?? '' }}</li>
                    @endforeach
                </ul>
            </div>
        @endif

        {{-- Confirmed Business Facts with Provenance Badges --}}
        <div class="obsidian-card rounded-2xl p-6 sm:p-8 space-y-6">
            <div class="flex flex-wrap items-center justify-between gap-2">
                <h2 class="font-display text-2xl font-bold text-[#faf6ee]">Verified Facts</h2>
                <span class="text-[11px] text-[#9c9588]">Provenance tags show where each fact came from</span>
            </div>

            <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                @php
                    $fieldsMeta = [
                        ['name' => 'business_name', 'label' => 'Business Name *', 'type' => 'text', 'required' => true, 'val' => $defaults['business_name'] ?? $project->business_name],
                        ['name' => 'category', 'label' => 'Category', 'type' => 'text', 'required' => false, 'val' => $defaults['category'] ?? ''],
                    ];
                @endphp

                @foreach ($fieldsMeta as $fm)
                    <div>
                        <div class="flex items-center justify-between gap-2 mb-1.5">
                            <label for="fact_{{ $fm['name'] }}" class="text-xs font-semibold uppercase tracking-wider text-[#cfc8ba]">{{ $fm['label'] }}</label>
                            @if ($src = $sourceTag($fm['name']))
                                <span class="text-[10px] text-emerald-300/90 bg-emerald-500/10 border border-emerald-500/25 rounded px-1.5 py-0.5 truncate max-w-[160px]" title="{{ $src }}">{{ $src }}</span>
                            @endif
                        </div>
                        <input id="fact_{{ $fm['name'] }}" type="{{ $fm['type'] }}" name="{{ $fm['name'] }}" {{ $fm['required'] ? 'required' : '' }} value="{{ old($fm['name'], $fm['val']) }}"
                            class="w-full rounded-xl border border-white/10 bg-[#0b0b0e] px-3.5 py-2.5 text-sm text-[#f7f2e8] focus:border-[#d4af37] focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[#e5c158]">
                    </div>
                @endforeach

                <div class="sm:col-span-2">
                    <div class="flex items-center justify-between gap-2 mb-1.5">
                        <label for="fact_tagline" class="text-xs font-semibold uppercase tracking-wider text-[#cfc8ba]">Tagline (leave blank if none)</label>
                        @if ($src = $sourceTag('tagline'))
                            <span class="text-[10px] text-emerald-300/90 bg-emerald-500/10 border border-emerald-500/25 rounded px-1.5 py-0.5">{{ $src }}</span>
                        @endif
                    </div>
                    <input id="fact_tagline" type="text" name="tagline" value="{{ old('tagline', $defaults['tagline'] ?? '') }}"
                        class="w-full rounded-xl border border-white/10 bg-[#0b0b0e] px-3.5 py-2.5 text-sm text-[#f7f2e8] focus:border-[#d4af37] focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[#e5c158]">
                </div>

                <div class="sm:col-span-2">
                    <div class="flex items-center justify-between gap-2 mb-1.5">
                        <label for="fact_description" class="text-xs font-semibold uppercase tracking-wider text-[#cfc8ba]">About / Factual Description</label>
                        @if ($src = $sourceTag('description'))
                            <span class="text-[10px] text-emerald-300/90 bg-emerald-500/10 border border-emerald-500/25 rounded px-1.5 py-0.5">{{ $src }}</span>
                        @endif
                    </div>
                    <textarea id="fact_description" name="description" rows="3"
                        class="w-full rounded-xl border border-white/10 bg-[#0b0b0e] px-3.5 py-2.5 text-sm text-[#f7f2e8] focus:border-[#d4af37] focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[#e5c158]">{{ old('description', $defaults['description'] ?? '') }}</textarea>
                </div>

                @foreach ([
                    ['name' => 'phone', 'label' => 'Phone', 'type' => 'text', 'val' => in_array('phone', $conflictingFields, true) ? '' : ($defaults['phone'] ?? ''), 'ph' => ''],
                    ['name' => 'email', 'label' => 'Email', 'type' => 'email', 'val' => in_array('email', $conflictingFields, true) ? '' : ($defaults['email'] ?? ''), 'ph' => ''],
                    ['name' => 'address', 'label' => 'Street Address', 'type' => 'text', 'val' => in_array('address', $conflictingFields, true) ? '' : ($defaults['address'] ?? ''), 'ph' => ''],
                    ['name' => 'city', 'label' => 'City', 'type' => 'text', 'val' => in_array('city', $conflictingFields, true) ? '' : ($defaults['city'] ?? $project->city), 'ph' => ''],
                    ['name' => 'hours', 'label' => 'Opening Hours', 'type' => 'text', 'val' => in_array('hours', $conflictingFields, true) ? '' : ($defaults['hours'] ?? ''), 'ph' => 'e.g., Mon–Sat 10 AM – 8 PM'],
                    ['name' => 'website', 'label' => 'Website URL', 'type' => 'text', 'val' => in_array('website', $conflictingFields, true) ? '' : ($defaults['website'] ?? ''), 'ph' => ''],
                ] as $field)
                    <div>
                        <div class="flex items-center justify-between gap-2 mb-1.5">
                            <label for="fact_{{ $field['name'] }}" class="text-xs font-semibold uppercase tracking-wider text-[#cfc8ba]">{{ $field['label'] }}</label>
                            @if ($src = $sourceTag($field['name']))
                                <span class="text-[10px] text-emerald-300/90 bg-emerald-500/10 border border-emerald-500/25 rounded px-1.5 py-0.5 truncate max-w-[160px]" title="{{ $src }}">{{ $src }}</span>
                            @elseif (empty($field['val']))
                                <span class="text-[10px] text-amber-300/80 bg-amber-500/10 border border-amber-500/20 rounded px-1.5 py-0.5">Not found</span>
                            @endif
                        </div>
                        <input id="fact_{{ $field['name'] }}" type="{{ $field['type'] }}" name="{{ $field['name'] }}" value="{{ old($field['name'], $field['val']) }}" placeholder="{{ $field['ph'] }}"
                            class="w-full rounded-xl border border-white/10 bg-[#0b0b0e] px-3.5 py-2.5 text-sm text-[#f7f2e8] placeholder-[#635e54] focus:border-[#d4af37] focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[#e5c158]">
                    </div>
                @endforeach
            </div>

            {{-- Services & Pricing --}}
            <div class="pt-4 border-t border-white/10">
                <div class="flex items-center justify-between mb-3">
                    <div>
                        <h3 class="text-sm font-bold text-[#faf6ee]">Verified Services / Menu / Pricing</h3>
                        <p class="text-xs text-[#9c9588]">Extracted from your PDFs, price lists, and web sources.</p>
                    </div>
                    <button type="button" @click="addService()" class="rounded-lg border border-[#d4af37]/40 bg-[#d4af37]/15 px-3 py-1.5 text-xs font-semibold text-[#f3dfb0] hover:bg-[#d4af37]/25 cursor-pointer focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[#e5c158]">
                        + Add Item
                    </button>
                </div>

                <div class="space-y-2.5">
                    <template x-for="(item, idx) in services" :key="idx">
                        <div class="grid grid-cols-1 sm:grid-cols-12 gap-2 items-center bg-[#0b0b0e] p-2.5 rounded-xl border border-white/10">
                            <div class="sm:col-span-4">
                                <label :for="'service_name_' + idx" class="sr-only">Service or item name</label>
                                <input :id="'service_name_' + idx" type="text" name="services_name[]" x-model="item.name" placeholder="Service / Item name"
                                    class="w-full rounded-lg border border-white/10 bg-[#141419] px-3 py-1.5 text-xs text-[#f7f2e8] focus:border-[#d4af37] focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[#e5c158]">
                            </div>
                            <div class="sm:col-span-5">
                                <label :for="'service_desc_' + idx" class="sr-only">Short factual description</label>
                                <input :id="'service_desc_' + idx" type="text" name="services_description[]" x-model="item.description" placeholder="Short factual description"
                                    class="w-full rounded-lg border border-white/10 bg-[#141419] px-3 py-1.5 text-xs text-[#f7f2e8] focus:border-[#d4af37] focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[#e5c158]">
                            </div>
                            <div class="sm:col-span-2">
                                <label :for="'service_price_' + idx" class="sr-only">Price (optional)</label>
                                <input :id="'service_price_' + idx" type="text" name="services_price[]" x-model="item.price" placeholder="Price (optional)"
                                    class="w-full rounded-lg border border-white/10 bg-[#141419] px-3 py-1.5 text-xs text-[#e5c158] focus:border-[#d4af37] focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[#e5c158]">
                            </div>
                            <button type="button" @click="removeService(idx)" class="sm:col-span-1 rounded-lg px-2 py-1 text-xs font-semibold text-rose-400 hover:text-rose-300 cursor-pointer focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-rose-400">Remove</button>
                        </div>
                    </template>
                    <p x-show="services.length === 0" class="text-xs text-[#8f887b] italic">No services extracted. Leave empty to omit the Services section, or click "+ Add Item".</p>
                </div>
            </div>

            <div class="pt-4 border-t border-white/10 space-y-4">
                <div>
                    <label for="fact_social_links_text" class="block text-xs font-semibold uppercase tracking-wider text-[#cfc8ba] mb-1.5">Social Links (one per line, leave blank to omit)</label>
                    <textarea id="fact_social_links_text" name="social_links_text" rows="2" class="w-full rounded-xl border border-white/10 bg-[#0b0b0e] px-3.5 py-2.5 text-sm text-[#f7f2e8] focus:border-[#d4af37] focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[#e5c158]">{{ old('social_links_text', implode("\n", $defaults['social_links'] ?? [])) }}</textarea>
                </div>
                <div>
                    <label for="fact_highlights_text" class="block text-xs font-semibold uppercase tracking-wider text-[#cfc8ba] mb-1.5">Factual Highlights (one per line, optional)</label>
                    <textarea id="fact_highlights_text" name="highlights_text" rows="3" class="w-full rounded-xl border border-white/10 bg-[#0b0b0e] px-3.5 py-2.5 text-sm text-[#f7f2e8] focus:border-[#d4af37] focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[#e5c158]">{{ old('highlights_text', implode("\n", $defaults['highlights'] ?? [])) }}</textarea>
                </div>
            </div>
        </div>

        <div class="flex items-center justify-end gap-3">
            <button type="submit" :disabled="building"
                class="gold-btn inline-flex items-center gap-2 rounded-xl px-7 py-3.5 text-sm font-bold disabled:opacity-60 cursor-pointer focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[#f7e3a1] focus-visible:ring-offset-2 focus-visible:ring-offset-[#0b0b0e]">
                <svg x-show="building" class="animate-spin h-4 w-4 text-zinc-950" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24">
                    <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
                    <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8v4a4 4 0 00-4 4H4z"></path>
                </svg>
                <span x-text="building ? 'Crafting Your Website...' : 'Confirm Verified Facts & Generate Website'"></span>
            </button>
        </div>
    </form>
</div>
@endsection
