@extends('layouts.app')

@section('title', 'Studio Editor — ' . $project->business_name)

@php
    $theme = $project->theme_config ?? ['preset' => 'luxury', 'primary_color' => '#09090b', 'accent_color' => '#d4af37'];
@endphp

@section('content')
<div class="space-y-6" x-data="{ previewMode: 'desktop', urlCopied: false }">
    {{-- Top Studio Action Bar --}}
    <div class="obsidian-card rounded-2xl p-5 flex flex-wrap items-center justify-between gap-4">
        <div class="space-y-1">
            <div class="flex flex-wrap items-center gap-3">
                <h1 class="font-display text-2xl sm:text-3xl font-bold text-[#faf6ee]">{{ $project->business_name }}</h1>
                @php
                    $editorBadgeClasses = match ($project->status) {
                        'published' => 'bg-emerald-500/15 text-emerald-300 border-emerald-500/35',
                        'needs_clarification' => 'bg-amber-500/15 text-amber-300 border-amber-500/35',
                        'ready' => 'bg-[#d4af37]/15 text-[#f3dfb0] border-[#d4af37]/40',
                        default => 'bg-white/5 text-[#b6afa2] border-white/10',
                    };
                @endphp
                <span class="rounded-full px-3 py-0.5 text-[11px] font-semibold border {{ $editorBadgeClasses }}">
                    {{ str_replace('_', ' ', ucfirst($project->status)) }}
                </span>
                <span class="rounded-full border border-white/10 bg-white/5 px-2.5 py-0.5 text-[11px] text-[#9c9588]">
                    {{ $project->sources->count() }} sources
                </span>
            </div>

            @if ($project->status === 'published')
                <div class="flex flex-wrap items-center gap-2 text-xs text-[#b6afa2]">
                    <span>Public URL:</span>
                    <span class="font-mono text-[#e5c158]">/site/{{ $project->slug }}</span>
                    <button type="button" @click="navigator.clipboard?.writeText(@js(route('sites.show', $project->slug))); urlCopied = true; setTimeout(() => urlCopied = false, 1800)"
                        class="rounded border border-white/15 px-2 py-0.5 text-[10px] font-semibold text-[#cfc8ba] hover:border-[#d4af37]/50 cursor-pointer focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[#e5c158]">
                        <span x-text="urlCopied ? 'Copied!' : 'Copy URL'"></span>
                    </button>
                </div>
            @else
                <p class="text-xs text-[#9c9588]">Saved in MySQL. Reorder, edit copy, regenerate any section with AI, or publish to a live URL.</p>
            @endif
        </div>

        <div class="flex flex-wrap items-center gap-2.5">
            <a href="{{ route('projects.clarify', $project) }}" class="rounded-xl border border-white/15 bg-white/5 px-3.5 py-2 text-xs font-semibold text-[#e7e1d5] hover:bg-white/10 transition focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[#e5c158]">
                Edit Verified Facts
            </a>
            <a href="{{ route('projects.preview', $project) }}" target="_blank" class="rounded-xl border border-[#d4af37]/35 bg-[#d4af37]/10 px-3.5 py-2 text-xs font-semibold text-[#f3dfb0] hover:bg-[#d4af37]/20 transition focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[#e5c158]">
                Full Preview ↗
            </a>

            @if ($project->status === 'published')
                <form action="{{ route('projects.unpublish', $project) }}" method="POST">
                    @csrf
                    <button type="submit" class="rounded-xl border border-amber-400/40 bg-amber-500/15 px-3.5 py-2 text-xs font-semibold text-amber-200 hover:bg-amber-500/25 cursor-pointer focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-amber-300">
                        Unpublish
                    </button>
                </form>
                <a href="{{ route('sites.show', $project->slug) }}" target="_blank" class="gold-btn rounded-xl px-4 py-2 text-xs font-bold focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[#f7e3a1]">
                    View Live Site ↗
                </a>
            @else
                <form action="{{ route('projects.publish', $project) }}" method="POST">
                    @csrf
                    <button type="submit" class="gold-btn rounded-xl px-5 py-2 text-xs font-bold cursor-pointer focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[#f7e3a1]">
                        Publish to Public URL
                    </button>
                </form>
            @endif
        </div>
    </div>

    <div class="grid grid-cols-1 xl:grid-cols-12 gap-6 items-start">
        {{-- Left: Theme, Custom Slug & Section Editors --}}
        <div class="xl:col-span-5 space-y-4">
            {{-- Theme & URL Card --}}
            <div class="obsidian-card rounded-2xl p-5 space-y-4">
                <div>
                    <h2 class="text-xs font-bold uppercase tracking-[0.18em] text-[#e5c158] mb-3">Visual Theme, Layout &amp; Palette</h2>
                    <form action="{{ route('projects.theme.update', $project) }}" method="POST" class="space-y-3">
                        @csrf
                        @method('PUT')
                        <div class="grid grid-cols-1 sm:grid-cols-3 gap-3">
                            <div>
                                <label for="theme_preset" class="block text-[11px] font-semibold text-[#cfc8ba] mb-1">Tone Preset</label>
                                <select id="theme_preset" name="preset" class="w-full rounded-lg border border-white/15 bg-[#0b0b0e] px-2.5 py-2 text-xs text-[#f7f2e8] focus:border-[#d4af37] focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[#e5c158]">
                                    @foreach (['modern' => 'Modern Clean', 'bold' => 'Bold Tech Dark', 'warm' => 'Warm Ivory', 'classic' => 'Classic Editorial', 'luxury' => 'Luxury Dark'] as $val => $label)
                                        <option value="{{ $val }}" @selected(($theme['preset'] ?? 'modern') === $val)>{{ $label }}</option>
                                    @endforeach
                                </select>
                            </div>
                            <div>
                                <label for="theme_layout_style" class="block text-[11px] font-semibold text-[#cfc8ba] mb-1">Layout Architecture</label>
                                <select id="theme_layout_style" name="layout_style" class="w-full rounded-lg border border-white/15 bg-[#0b0b0e] px-2.5 py-2 text-xs text-[#f7f2e8] focus:border-[#d4af37] focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[#e5c158]">
                                    @foreach (['bento_tech' => 'Bento Tech / Fintech', 'catalog_grid' => 'Catalog & Retail Grid', 'menu_atelier' => 'Menu & Hospitality', 'editorial_split' => 'Editorial Split', 'bold_studio' => 'Bold Studio'] as $val => $label)
                                        <option value="{{ $val }}" @selected(($theme['layout_style'] ?? 'editorial_split') === $val)>{{ $label }}</option>
                                    @endforeach
                                </select>
                            </div>
                            <div>
                                <label for="theme_font_pairing" class="block text-[11px] font-semibold text-[#cfc8ba] mb-1">Typography</label>
                                <select id="theme_font_pairing" name="font_pairing" class="w-full rounded-lg border border-white/15 bg-[#0b0b0e] px-2.5 py-2 text-xs text-[#f7f2e8] focus:border-[#d4af37] focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[#e5c158]">
                                    @foreach (['modern' => 'Outfit + Sans', 'geometric' => 'Space Grotesk + Inter', 'warm_serif' => 'Fraunces + DM Sans', 'editorial' => 'Cormorant + Sans', 'bold_display' => 'Syne + Sans'] as $val => $label)
                                        <option value="{{ $val }}" @selected(($theme['font_pairing'] ?? 'modern') === $val)>{{ $label }}</option>
                                    @endforeach
                                </select>
                            </div>
                        </div>
                        <div class="grid grid-cols-2 sm:grid-cols-4 gap-3 items-end">
                            <div>
                                <label for="theme_primary_color" class="block text-[11px] font-semibold text-[#cfc8ba] mb-1">Primary Brand</label>
                                <input id="theme_primary_color" type="color" name="primary_color" value="{{ $theme['primary_color'] ?? '#0f172a' }}" class="h-8 w-full rounded border border-white/15 bg-[#0b0b0e] cursor-pointer focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[#e5c158]">
                            </div>
                            <div>
                                <label for="theme_accent_color" class="block text-[11px] font-semibold text-[#cfc8ba] mb-1">Accent CTA</label>
                                <input id="theme_accent_color" type="color" name="accent_color" value="{{ $theme['accent_color'] ?? '#0284c7' }}" class="h-8 w-full rounded border border-white/15 bg-[#0b0b0e] cursor-pointer focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[#e5c158]">
                            </div>
                            <div>
                                <label for="theme_surface_color" class="block text-[11px] font-semibold text-[#cfc8ba] mb-1">Surface BG</label>
                                <input id="theme_surface_color" type="color" name="surface_color" value="{{ $theme['surface_color'] ?? '#ffffff' }}" class="h-8 w-full rounded border border-white/15 bg-[#0b0b0e] cursor-pointer focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[#e5c158]">
                            </div>
                            <button type="submit" class="gold-btn h-8 rounded-lg px-3 text-xs font-bold cursor-pointer focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[#f7e3a1]">Apply Style</button>
                        </div>
                    </form>
                </div>

                <div class="pt-3 border-t border-white/10">
                    <form action="{{ route('projects.slug.update', $project) }}" method="POST" class="flex items-center gap-2">
                        @csrf
                        @method('PUT')
                        <label for="project_slug" class="text-[11px] text-[#9c9588] shrink-0">/site/</label>
                        <input id="project_slug" type="text" name="slug" value="{{ $project->slug }}" required
                            class="flex-1 rounded-lg border border-white/10 bg-[#0b0b0e] px-2.5 py-1.5 text-xs font-mono text-[#f7f2e8] focus:border-[#d4af37] focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[#e5c158]">
                        <button type="submit" class="rounded-lg border border-white/15 bg-white/5 px-3 py-1.5 text-xs font-semibold text-[#e7e1d5] hover:bg-white/10 cursor-pointer focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[#e5c158]">Save URL</button>
                    </form>
                </div>
            </div>

            {{-- Sections --}}
            @foreach ($project->sections as $section)
                @php
                    $c = $section->content ?? [];
                    $sid = $section->id;
                @endphp
                <div class="obsidian-card rounded-2xl overflow-hidden" x-data="{ open: {{ $loop->first ? 'true' : 'false' }}, regen: false }">
                    <div class="px-5 py-3.5 flex items-center justify-between bg-white/[0.02] border-b border-white/10">
                        <button type="button" @click="open = !open" :aria-expanded="open.toString()" class="flex-1 flex items-center justify-between gap-2.5 text-left cursor-pointer rounded-lg pr-2 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[#e5c158]">
                            <span class="flex items-center gap-2.5">
                                <span class="text-[11px] font-bold uppercase tracking-widest text-[#e5c158]">{{ $section->section_key }}</span>
                                <span class="text-sm font-semibold text-[#faf6ee]">{{ $section->title }}</span>
                            </span>
                            <span class="text-[#9c9588] text-xs" x-text="open ? '▲' : '▼'"></span>
                        </button>
                        <div class="flex items-center gap-1.5">
                            @if (! $loop->first)
                                <form action="{{ route('projects.sections.move', [$project, $section]) }}" method="POST">
                                    @csrf
                                    <input type="hidden" name="direction" value="up">
                                    <button type="submit" title="Move Up" aria-label="Move {{ $section->title }} up" class="rounded border border-white/10 px-1.5 py-0.5 text-[10px] text-[#cfc8ba] hover:border-[#d4af37]/50 cursor-pointer focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[#e5c158]">↑</button>
                                </form>
                            @endif
                            @if (! $loop->last)
                                <form action="{{ route('projects.sections.move', [$project, $section]) }}" method="POST">
                                    @csrf
                                    <input type="hidden" name="direction" value="down">
                                    <button type="submit" title="Move Down" aria-label="Move {{ $section->title }} down" class="rounded border border-white/10 px-1.5 py-0.5 text-[10px] text-[#cfc8ba] hover:border-[#d4af37]/50 cursor-pointer focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[#e5c158]">↓</button>
                                </form>
                            @endif
                            <span class="ml-1 text-[11px] font-medium {{ $section->is_visible ? 'text-emerald-300' : 'text-[#767065]' }}">
                                {{ $section->is_visible ? 'Visible' : 'Hidden' }}
                            </span>
                        </div>
                    </div>

                    <div x-show="open" class="p-5 space-y-4">
                        <form action="{{ route('projects.sections.update', [$project, $section]) }}" method="POST" class="space-y-3">
                            @csrf
                            @method('PUT')

                            <div class="flex items-center justify-between gap-3">
                                <label for="sec_{{ $sid }}_title" class="sr-only">Section title</label>
                                <input id="sec_{{ $sid }}_title" type="text" name="title" value="{{ $section->title }}" class="flex-1 rounded-lg border border-white/10 bg-[#0b0b0e] px-3 py-1.5 text-xs font-semibold text-[#faf6ee] focus:border-[#d4af37] focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[#e5c158]">
                                <label for="sec_{{ $sid }}_visible" class="inline-flex items-center gap-1.5 text-xs font-medium text-[#cfc8ba] cursor-pointer">
                                    <input id="sec_{{ $sid }}_visible" type="checkbox" name="is_visible" value="1" @checked($section->is_visible) class="accent-[#d4af37]">
                                    Show section
                                </label>
                            </div>

                            @if ($section->section_key === 'hero')
                                <div>
                                    <label for="sec_{{ $sid }}_badge" class="sr-only">Badge (e.g., Category)</label>
                                    <input id="sec_{{ $sid }}_badge" type="text" name="badge" value="{{ $c['badge'] ?? '' }}" placeholder="Badge (e.g., Category)" class="w-full rounded-lg border border-white/10 bg-[#0b0b0e] px-3 py-2 text-xs text-[#f7f2e8] focus:border-[#d4af37] focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[#e5c158]">
                                </div>
                                <div>
                                    <label for="sec_{{ $sid }}_headline" class="sr-only">Headline</label>
                                    <input id="sec_{{ $sid }}_headline" type="text" name="headline" value="{{ $c['headline'] ?? '' }}" placeholder="Headline" class="w-full rounded-lg border border-white/10 bg-[#0b0b0e] px-3 py-2 text-sm font-semibold text-[#faf6ee] focus:border-[#d4af37] focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[#e5c158]">
                                </div>
                                <div>
                                    <label for="sec_{{ $sid }}_subheadline" class="sr-only">Subheadline</label>
                                    <textarea id="sec_{{ $sid }}_subheadline" name="subheadline" rows="2" placeholder="Subheadline" class="w-full rounded-lg border border-white/10 bg-[#0b0b0e] px-3 py-2 text-xs text-[#f7f2e8] focus:border-[#d4af37] focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[#e5c158]">{{ $c['subheadline'] ?? '' }}</textarea>
                                </div>
                                <div class="grid grid-cols-2 gap-2">
                                    <div>
                                        <label for="sec_{{ $sid }}_cta_text" class="sr-only">Button text</label>
                                        <input id="sec_{{ $sid }}_cta_text" type="text" name="cta_text" value="{{ $c['cta_text'] ?? '' }}" placeholder="Button text" class="w-full rounded-lg border border-white/10 bg-[#0b0b0e] px-3 py-2 text-xs text-[#f7f2e8] focus:border-[#d4af37] focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[#e5c158]">
                                    </div>
                                    <div>
                                        <label for="sec_{{ $sid }}_cover_photo_id" class="sr-only">Cover photo</label>
                                        <select id="sec_{{ $sid }}_cover_photo_id" name="cover_photo_id" class="w-full rounded-lg border border-white/10 bg-[#0b0b0e] px-2.5 py-2 text-xs text-[#f7f2e8] focus:border-[#d4af37] focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[#e5c158]">
                                            <option value="">No cover photo</option>
                                            @foreach ($project->photos as $photo)
                                                <option value="{{ $photo->id }}" @selected(($c['cover_photo_id'] ?? null) == $photo->id)>{{ $photo->original_name }}</option>
                                            @endforeach
                                        </select>
                                    </div>
                                </div>
                            @elseif ($section->section_key === 'about')
                                <div>
                                    <label for="sec_{{ $sid }}_about_heading" class="sr-only">About heading</label>
                                    <input id="sec_{{ $sid }}_about_heading" type="text" name="heading" value="{{ $c['heading'] ?? '' }}" placeholder="Heading" class="w-full rounded-lg border border-white/10 bg-[#0b0b0e] px-3 py-2 text-xs font-semibold text-[#faf6ee] focus:border-[#d4af37] focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[#e5c158]">
                                </div>
                                <div>
                                    <label for="sec_{{ $sid }}_story" class="sr-only">About story</label>
                                    <textarea id="sec_{{ $sid }}_story" name="story" rows="4" placeholder="About story" class="w-full rounded-lg border border-white/10 bg-[#0b0b0e] px-3 py-2 text-xs text-[#f7f2e8] focus:border-[#d4af37] focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[#e5c158]">{{ $c['story'] ?? '' }}</textarea>
                                </div>
                                <div>
                                    <label for="sec_{{ $sid }}_highlights" class="sr-only">Highlights (one per line)</label>
                                    <textarea id="sec_{{ $sid }}_highlights" name="highlights_text" rows="3" placeholder="Highlights (one per line)" class="w-full rounded-lg border border-white/10 bg-[#0b0b0e] px-3 py-2 text-xs text-[#f7f2e8] focus:border-[#d4af37] focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[#e5c158]">{{ implode("\n", $c['highlights'] ?? []) }}</textarea>
                                </div>
                            @elseif ($section->section_key === 'services')
                                @php $items = $c['items'] ?? []; @endphp
                                <div x-data="{ items: @js($items) }" class="space-y-2.5">
                                    <div>
                                        <label for="sec_{{ $sid }}_services_heading" class="sr-only">Services heading</label>
                                        <input id="sec_{{ $sid }}_services_heading" type="text" name="heading" value="{{ $c['heading'] ?? '' }}" placeholder="Heading" class="w-full rounded-lg border border-white/10 bg-[#0b0b0e] px-3 py-2 text-xs font-semibold text-[#faf6ee] focus:border-[#d4af37] focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[#e5c158]">
                                    </div>
                                    <div>
                                        <label for="sec_{{ $sid }}_services_subtitle" class="sr-only">Services subtitle</label>
                                        <input id="sec_{{ $sid }}_services_subtitle" type="text" name="subtitle" value="{{ $c['subtitle'] ?? '' }}" placeholder="Subtitle (optional)" class="w-full rounded-lg border border-white/10 bg-[#0b0b0e] px-3 py-2 text-xs text-[#f7f2e8] focus:border-[#d4af37] focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[#e5c158]">
                                    </div>

                                    <template x-for="(item, idx) in items" :key="idx">
                                        <div class="rounded-xl border border-white/10 bg-[#0b0b0e] p-2.5 space-y-1.5">
                                            <div class="flex gap-2">
                                                <label :for="'sec_{{ $sid }}_item_name_' + idx" class="sr-only">Item name</label>
                                                <input :id="'sec_{{ $sid }}_item_name_' + idx" type="text" name="item_name[]" x-model="item.name" placeholder="Name" class="flex-1 rounded border border-white/10 bg-[#141419] px-2.5 py-1 text-xs text-[#f7f2e8] focus:border-[#d4af37] focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[#e5c158]">
                                                <label :for="'sec_{{ $sid }}_item_price_' + idx" class="sr-only">Item price</label>
                                                <input :id="'sec_{{ $sid }}_item_price_' + idx" type="text" name="item_price[]" x-model="item.price" placeholder="Price" class="w-24 rounded border border-white/10 bg-[#141419] px-2.5 py-1 text-xs text-[#e5c158] focus:border-[#d4af37] focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[#e5c158]">
                                                <button type="button" @click="items.splice(idx, 1)" aria-label="Remove item" class="rounded text-xs text-rose-400 font-semibold px-1 cursor-pointer focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-rose-400">×</button>
                                            </div>
                                            <div>
                                                <label :for="'sec_{{ $sid }}_item_desc_' + idx" class="sr-only">Item description</label>
                                                <input :id="'sec_{{ $sid }}_item_desc_' + idx" type="text" name="item_description[]" x-model="item.description" placeholder="Description" class="w-full rounded border border-white/10 bg-[#141419] px-2.5 py-1 text-xs text-[#d6cfc2] focus:border-[#d4af37] focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[#e5c158]">
                                            </div>
                                        </div>
                                    </template>
                                    <button type="button" @click="items.push({name:'', description:'', price:''})" class="rounded text-xs font-semibold text-[#e5c158] hover:underline cursor-pointer focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[#e5c158]">+ Add Service / Item</button>
                                </div>
                            @elseif ($section->section_key === 'gallery')
                                <div>
                                    <label for="sec_{{ $sid }}_gallery_heading" class="sr-only">Gallery heading</label>
                                    <input id="sec_{{ $sid }}_gallery_heading" type="text" name="heading" value="{{ $c['heading'] ?? '' }}" placeholder="Heading" class="w-full rounded-lg border border-white/10 bg-[#0b0b0e] px-3 py-2 text-xs font-semibold text-[#faf6ee] focus:border-[#d4af37] focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[#e5c158]">
                                </div>
                                <div>
                                    <label for="sec_{{ $sid }}_gallery_subtitle" class="sr-only">Gallery subtitle</label>
                                    <input id="sec_{{ $sid }}_gallery_subtitle" type="text" name="subtitle" value="{{ $c['subtitle'] ?? '' }}" placeholder="Subtitle" class="w-full rounded-lg border border-white/10 bg-[#0b0b0e] px-3 py-2 text-xs text-[#f7f2e8] focus:border-[#d4af37] focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[#e5c158]">
                                </div>
                                @if ($project->photos->isNotEmpty())
                                    <div class="grid grid-cols-3 gap-2">
                                        @foreach ($project->photos as $photo)
                                            <label class="relative block rounded-lg overflow-hidden border border-white/15 cursor-pointer">
                                                <input type="checkbox" name="photo_ids[]" value="{{ $photo->id }}" @checked(in_array($photo->id, $c['photo_ids'] ?? [])) class="accent-[#d4af37] absolute top-1.5 left-1.5 z-10">
                                                <img src="{{ route('assets.show', $photo) }}" alt="{{ $photo->original_name }}" class="h-20 w-full object-cover">
                                            </label>
                                        @endforeach
                                    </div>
                                @else
                                    <p class="text-xs text-[#8f887b]">No photos uploaded yet. Use the upload box below to add photos.</p>
                                @endif
                            @elseif ($section->section_key === 'contact')
                                <div>
                                    <label for="sec_{{ $sid }}_contact_heading" class="sr-only">Contact heading</label>
                                    <input id="sec_{{ $sid }}_contact_heading" type="text" name="heading" value="{{ $c['heading'] ?? '' }}" placeholder="Heading" class="w-full rounded-lg border border-white/10 bg-[#0b0b0e] px-3 py-2 text-xs font-semibold text-[#faf6ee] focus:border-[#d4af37] focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[#e5c158]">
                                </div>
                                <div class="grid grid-cols-2 gap-2">
                                    <div>
                                        <label for="sec_{{ $sid }}_phone" class="sr-only">Phone</label>
                                        <input id="sec_{{ $sid }}_phone" type="text" name="phone" value="{{ $c['phone'] ?? '' }}" placeholder="Phone" class="w-full rounded-lg border border-white/10 bg-[#0b0b0e] px-2.5 py-2 text-xs text-[#f7f2e8] focus:border-[#d4af37] focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[#e5c158]">
                                    </div>
                                    <div>
                                        <label for="sec_{{ $sid }}_email" class="sr-only">Email</label>
                                        <input id="sec_{{ $sid }}_email" type="text" name="email" value="{{ $c['email'] ?? '' }}" placeholder="Email" class="w-full rounded-lg border border-white/10 bg-[#0b0b0e] px-2.5 py-2 text-xs text-[#f7f2e8] focus:border-[#d4af37] focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[#e5c158]">
                                    </div>
                                    <div>
                                        <label for="sec_{{ $sid }}_address" class="sr-only">Address</label>
                                        <input id="sec_{{ $sid }}_address" type="text" name="address" value="{{ $c['address'] ?? '' }}" placeholder="Address" class="w-full rounded-lg border border-white/10 bg-[#0b0b0e] px-2.5 py-2 text-xs text-[#f7f2e8] focus:border-[#d4af37] focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[#e5c158]">
                                    </div>
                                    <div>
                                        <label for="sec_{{ $sid }}_city" class="sr-only">City</label>
                                        <input id="sec_{{ $sid }}_city" type="text" name="city" value="{{ $c['city'] ?? '' }}" placeholder="City" class="w-full rounded-lg border border-white/10 bg-[#0b0b0e] px-2.5 py-2 text-xs text-[#f7f2e8] focus:border-[#d4af37] focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[#e5c158]">
                                    </div>
                                    <div class="col-span-2">
                                        <label for="sec_{{ $sid }}_hours" class="sr-only">Opening Hours</label>
                                        <input id="sec_{{ $sid }}_hours" type="text" name="hours" value="{{ $c['hours'] ?? '' }}" placeholder="Opening Hours" class="w-full rounded-lg border border-white/10 bg-[#0b0b0e] px-2.5 py-2 text-xs text-[#f7f2e8] focus:border-[#d4af37] focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[#e5c158]">
                                    </div>
                                    <div>
                                        <label for="sec_{{ $sid }}_website" class="sr-only">Website URL</label>
                                        <input id="sec_{{ $sid }}_website" type="text" name="website" value="{{ $c['website'] ?? '' }}" placeholder="Website URL" class="w-full rounded-lg border border-white/10 bg-[#0b0b0e] px-2.5 py-2 text-xs text-[#f7f2e8] focus:border-[#d4af37] focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[#e5c158]">
                                    </div>
                                    <div>
                                        <label for="sec_{{ $sid }}_gbp" class="sr-only">Google Business URL</label>
                                        <input id="sec_{{ $sid }}_gbp" type="text" name="google_business_url" value="{{ $c['google_business_url'] ?? '' }}" placeholder="Google Business URL" class="w-full rounded-lg border border-white/10 bg-[#0b0b0e] px-2.5 py-2 text-xs text-[#f7f2e8] focus:border-[#d4af37] focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[#e5c158]">
                                    </div>
                                </div>
                            @endif

                            <button type="submit" class="w-full rounded-xl border border-white/15 bg-white/10 hover:bg-white/15 px-4 py-2 text-xs font-semibold text-[#faf6ee] cursor-pointer transition focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[#e5c158]">
                                Save Section Changes
                            </button>
                        </form>

                        {{-- Regenerate Single Section with AI --}}
                        <form action="{{ route('projects.sections.regenerate', [$project, $section]) }}" method="POST" @submit="regen = true" class="pt-3 border-t border-white/10 flex gap-2">
                            @csrf
                            <label for="sec_{{ $sid }}_instruction" class="sr-only">Optional AI direction</label>
                            <input id="sec_{{ $sid }}_instruction" type="text" name="instruction" placeholder="Optional AI direction (e.g., refined luxury tone)"
                                class="flex-1 rounded-lg border border-[#d4af37]/30 bg-[#0b0b0e] px-2.5 py-1.5 text-xs text-[#f7f2e8] placeholder-[#635e54] focus:border-[#d4af37] focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[#e5c158]">
                            <button type="submit" :disabled="regen" class="gold-btn shrink-0 rounded-lg px-3.5 py-1.5 text-xs font-bold disabled:opacity-60 cursor-pointer focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[#f7e3a1]">
                                <span x-text="regen ? 'Refining...' : '↻ Regenerate'"></span>
                            </button>
                        </form>

                        @if ($section->section_key === 'gallery')
                            <div class="pt-3 border-t border-white/10 space-y-3">
                                <form action="{{ route('projects.photos.upload', $project) }}" method="POST" enctype="multipart/form-data" class="space-y-2.5" x-data="multiFileUploader()">
                                    @csrf
                                    <div class="flex flex-wrap items-center justify-between gap-2">
                                        <div class="flex items-center gap-2">
                                            <label for="sec_{{ $sid }}_upload_photos" class="rounded-lg border border-[#d4af37]/40 bg-[#d4af37]/15 px-3 py-1.5 text-xs font-semibold text-[#f3dfb0] hover:bg-[#d4af37]/25 cursor-pointer">
                                                + Select Photos
                                            </label>
                                            <input id="sec_{{ $sid }}_upload_photos" type="file" name="photos[]" x-ref="fileInput" multiple accept=".jpg,.jpeg,.png,.webp,.gif"
                                                @change="addFiles($event.target.files)"
                                                class="visually-hidden">
                                            <span class="text-[11px] text-[#9c9588]" x-text="files.length ? files.length + ' selected' : 'Add gallery images'"></span>
                                        </div>
                                        <button type="submit" class="shrink-0 rounded-lg border border-emerald-500/40 bg-emerald-500/20 px-3 py-1.5 text-xs font-semibold text-emerald-200 hover:bg-emerald-500/30 cursor-pointer focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-emerald-300">
                                            Upload Photos
                                        </button>
                                    </div>
                                    <template x-if="files.length > 0">
                                        <div class="flex flex-wrap gap-2">
                                            <template x-for="item in files" :key="item.id">
                                                <span class="inline-flex items-center gap-1.5 rounded-lg border border-white/15 bg-[#0e0e13] px-2 py-1 text-[11px] text-[#e8e1d3]">
                                                    <span class="max-w-[140px] truncate" x-text="item.name"></span>
                                                    <button type="button" @click="removeFile(item.id)" :aria-label="'Remove ' + item.name"
                                                        class="h-5 w-5 rounded hover:bg-rose-500/30 text-[#cfc8ba] hover:text-rose-200 font-bold flex items-center justify-center cursor-pointer">×</button>
                                                </span>
                                            </template>
                                        </div>
                                    </template>
                                    <p class="sr-only" role="status" aria-live="polite" x-text="statusMessage"></p>
                                </form>
                                @if ($project->photos->isNotEmpty())
                                    <div class="flex flex-wrap gap-2">
                                        @foreach ($project->photos as $photo)
                                            <form action="{{ route('projects.photos.delete', [$project, $photo]) }}" method="POST" onsubmit="return confirm('Remove this photo?')">
                                                @csrf
                                                @method('DELETE')
                                                <button type="submit" class="inline-flex items-center gap-1 rounded border border-rose-500/30 bg-rose-950/30 px-2 py-0.5 text-[10px] text-rose-300 hover:bg-rose-900/40 cursor-pointer focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-rose-400">
                                                    <span>Remove {{ Str::limit($photo->original_name, 14) }}</span>
                                                    <span>×</span>
                                                </button>
                                            </form>
                                        @endforeach
                                    </div>
                                @endif
                            </div>
                        @endif
                    </div>
                </div>
            @endforeach
        </div>

        {{-- Right: Live Website Preview --}}
        <div class="xl:col-span-7 obsidian-card rounded-2xl overflow-hidden">
            <div class="px-4 py-3 bg-[#101015] border-b border-white/10 flex items-center justify-between">
                <div class="flex items-center gap-2">
                    <span class="h-2.5 w-2.5 rounded-full bg-rose-500/70"></span>
                    <span class="h-2.5 w-2.5 rounded-full bg-amber-400/70"></span>
                    <span class="h-2.5 w-2.5 rounded-full bg-emerald-400/70"></span>
                    <span class="ml-2 text-xs font-mono text-[#9c9588] truncate max-w-[300px]">
                        {{ $project->status === 'published' ? route('sites.show', $project->slug) : 'Live Draft Preview' }}
                    </span>
                </div>
                <div class="inline-flex rounded-lg bg-[#08080a] border border-white/10 p-0.5 text-xs">
                    <button type="button" @click="previewMode = 'desktop'" :class="previewMode === 'desktop' ? 'bg-[#d4af37] text-zinc-950 font-bold' : 'text-[#9c9588]'" class="px-3 py-1 rounded-md transition cursor-pointer focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[#e5c158]">Desktop</button>
                    <button type="button" @click="previewMode = 'mobile'" :class="previewMode === 'mobile' ? 'bg-[#d4af37] text-zinc-950 font-bold' : 'text-[#9c9588]'" class="px-3 py-1 rounded-md transition cursor-pointer focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[#e5c158]">Mobile</button>
                </div>
            </div>
            <div class="bg-[#060608] p-3 flex justify-center">
                <iframe src="{{ route('projects.preview', $project) }}?v={{ $project->updated_at?->timestamp }}"
                    :class="previewMode === 'mobile' ? 'w-[390px]' : 'w-full'"
                    class="h-[780px] bg-[#08080a] rounded-xl shadow-2xl border border-[#d4af37]/25 transition-all duration-200"></iframe>
            </div>
        </div>
    </div>
</div>
@endsection
