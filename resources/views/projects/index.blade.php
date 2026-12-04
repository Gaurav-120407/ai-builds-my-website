@extends('layouts.app')

@section('title', 'Atelier AI — Turn Your Business Materials Into a Flagship Website')

@section('content')
{{-- Editorial Header Strip --}}
<div class="mb-10 text-center max-w-3xl mx-auto space-y-4">
    <div class="inline-flex items-center gap-2 rounded-full border border-[#d4af37]/30 bg-[#14120d] px-4 py-1.5 text-[11px] uppercase tracking-[0.2em] text-[#e5c158] font-semibold">
        <span>01 Input</span>
        <span class="text-[#d4af37]/40">•</span>
        <span>02 Verify Facts</span>
        <span class="text-[#d4af37]/40">•</span>
        <span>03 Edit &amp; Publish</span>
    </div>
    <h1 class="font-display text-4xl sm:text-5xl font-bold tracking-tight text-[#faf6ee] leading-[1.1]">
        Turn What You Have Into a <span class="gold-gradient-text italic">Flagship Website</span>
    </h1>
    <p class="text-sm sm:text-base text-[#b6afa2] leading-relaxed">
        Drop any mix of links, PDFs, price lists, photos, or just your business name and city. We verify every detail directly with you—never inventing a single phone number, price, or claim.
    </p>
</div>

<div class="grid grid-cols-1 lg:grid-cols-12 gap-8 items-start">
    {{-- Left: Luxury Intake Form --}}
    <div class="lg:col-span-7 obsidian-card rounded-2xl p-6 sm:p-8 relative overflow-hidden"
        x-data="{
            submitting: false,
            docNames: [],
            photoNames: []
        }">
        <div class="absolute inset-x-0 top-0 h-[2px] bg-gradient-to-r from-transparent via-[#d4af37] to-transparent"></div>

        <div class="flex items-center justify-between gap-4 mb-6">
            <div>
                <h2 class="font-display text-2xl font-bold text-[#faf6ee]">New Business Dossier</h2>
                <p class="text-xs text-[#9c9588] mt-0.5">Provide whatever materials you have—every field is optional as long as you share at least one source.</p>
            </div>
            <span class="hidden sm:inline-flex rounded-lg border border-[#d4af37]/25 bg-[#d4af37]/5 px-2.5 py-1 text-[11px] font-semibold text-[#e5c158]">
                MySQL + Gemini AI
            </span>
        </div>

        <form action="{{ route('projects.store') }}" method="POST" enctype="multipart/form-data" class="space-y-5" @submit="submitting = true">
            @csrf

            <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                <div>
                    <label for="business_name" class="block text-xs font-semibold uppercase tracking-wider text-[#cfc8ba] mb-1.5">Business Name</label>
                    <input type="text" id="business_name" name="business_name" value="{{ old('business_name') }}"
                        placeholder="e.g., Blue Tokai Coffee Roasters"
                        class="w-full rounded-xl border border-white/10 bg-[#0b0b0e] px-4 py-3 text-sm text-[#f7f2e8] placeholder-[#635e54] focus:border-[#d4af37] focus:ring-1 focus:ring-[#d4af37]/50 outline-none transition">
                </div>
                <div>
                    <label for="city" class="block text-xs font-semibold uppercase tracking-wider text-[#cfc8ba] mb-1.5">City / Neighborhood</label>
                    <input type="text" id="city" name="city" value="{{ old('city') }}"
                        placeholder="e.g., Bandra, Mumbai"
                        class="w-full rounded-xl border border-white/10 bg-[#0b0b0e] px-4 py-3 text-sm text-[#f7f2e8] placeholder-[#635e54] focus:border-[#d4af37] focus:ring-1 focus:ring-[#d4af37]/50 outline-none transition">
                </div>
            </div>

            <div>
                <label for="google_business_url" class="block text-xs font-semibold uppercase tracking-wider text-[#cfc8ba] mb-1.5">Google Business / Maps Listing URL</label>
                <input type="url" id="google_business_url" name="google_business_url" value="{{ old('google_business_url') }}"
                    placeholder="https://maps.app.goo.gl/... or https://www.google.com/maps/place/..."
                    class="w-full rounded-xl border border-white/10 bg-[#0b0b0e] px-4 py-3 text-sm text-[#f7f2e8] placeholder-[#635e54] focus:border-[#d4af37] focus:ring-1 focus:ring-[#d4af37]/50 outline-none transition">
            </div>

            <div>
                <label for="social_links_text" class="block text-xs font-semibold uppercase tracking-wider text-[#cfc8ba] mb-1.5">Social Media &amp; Website Links</label>
                <textarea id="social_links_text" name="social_links_text" rows="3"
                    placeholder="Paste one URL per line (Instagram, Facebook, LinkedIn, existing website...)"
                    class="w-full rounded-xl border border-white/10 bg-[#0b0b0e] px-4 py-3 text-sm text-[#f7f2e8] placeholder-[#635e54] focus:border-[#d4af37] focus:ring-1 focus:ring-[#d4af37]/50 outline-none transition">{{ old('social_links_text') }}</textarea>
                <p class="mt-1.5 text-[11px] text-[#8f887b]">If Instagram/Facebook blocks scraping, we pause and ask you directly rather than guessing.</p>
            </div>

            <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                <label for="documents" class="block rounded-xl border border-dashed border-[#d4af37]/35 bg-[#0e0e13] hover:border-[#e5c158]/70 hover:bg-[#13120e] p-4 cursor-pointer transition focus-within:ring-2 focus-within:ring-[#e5c158]">
                    <span class="block text-xs font-semibold uppercase tracking-wider text-[#e5c158] mb-1">PDFs &amp; Price Lists</span>
                    <span class="block text-[11px] text-[#9c9588] mb-3">Menus, brochures, CSV/TXT/MD/JSON rates (max 10MB per file)</span>
                    <input type="file" id="documents" name="documents[]" multiple accept=".pdf,.txt,.csv,.tsv,.md,.json,.jpg,.jpeg,.png,.webp,.gif"
                        @change="docNames = Array.from($event.target.files).map(f => f.name)"
                        class="block w-full text-xs text-[#cfc8ba] file:mr-3 file:py-1.5 file:px-3 file:rounded-lg file:border file:border-[#d4af37]/40 file:text-xs file:font-semibold file:bg-[#d4af37]/15 file:text-[#f3dfb0] hover:file:bg-[#d4af37]/25 cursor-pointer focus-visible:outline-none">
                    <template x-if="docNames.length > 0">
                        <p class="mt-2 text-[11px] text-emerald-300 truncate" x-text="docNames.length + ' file(s): ' + docNames.join(', ')"></p>
                    </template>
                </label>

                <label for="photos" class="block rounded-xl border border-dashed border-[#d4af37]/35 bg-[#0e0e13] hover:border-[#e5c158]/70 hover:bg-[#13120e] p-4 cursor-pointer transition focus-within:ring-2 focus-within:ring-[#e5c158]">
                    <span class="block text-xs font-semibold uppercase tracking-wider text-[#e5c158] mb-1">Business Photos</span>
                    <span class="block text-[11px] text-[#9c9588] mb-3">JPG, PNG, WEBP, GIF — storefront &amp; products (max 10MB per file)</span>
                    <input type="file" id="photos" name="photos[]" multiple accept=".jpg,.jpeg,.png,.webp,.gif"
                        @change="photoNames = Array.from($event.target.files).map(f => f.name)"
                        class="block w-full text-xs text-[#cfc8ba] file:mr-3 file:py-1.5 file:px-3 file:rounded-lg file:border file:border-[#d4af37]/40 file:text-xs file:font-semibold file:bg-[#d4af37]/15 file:text-[#f3dfb0] hover:file:bg-[#d4af37]/25 cursor-pointer focus-visible:outline-none">
                    <template x-if="photoNames.length > 0">
                        <p class="mt-2 text-[11px] text-emerald-300 truncate" x-text="photoNames.length + ' photo(s): ' + photoNames.join(', ')"></p>
                    </template>
                </label>
            </div>

            <div>
                <label for="notes" class="block text-xs font-semibold uppercase tracking-wider text-[#cfc8ba] mb-1.5">Owner Notes (Optional)</label>
                <textarea id="notes" name="notes" rows="2"
                    placeholder="e.g., Specialize in bespoke bridal couture, open Tue–Sun 11 AM–8 PM, booking phone +91..."
                    class="w-full rounded-xl border border-white/10 bg-[#0b0b0e] px-4 py-3 text-sm text-[#f7f2e8] placeholder-[#635e54] focus:border-[#d4af37] focus:ring-1 focus:ring-[#d4af37]/50 outline-none transition">{{ old('notes') }}</textarea>
            </div>

            <button type="submit" :disabled="submitting"
                class="w-full gold-btn inline-flex items-center justify-center gap-2.5 rounded-xl px-6 py-3.5 text-sm font-bold tracking-wide disabled:opacity-60 transition cursor-pointer focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[#f7e3a1] focus-visible:ring-offset-2 focus-visible:ring-offset-[#0b0b0e]">
                <svg x-show="submitting" class="animate-spin h-4 w-4 text-zinc-950" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24">
                    <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
                    <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8v4a4 4 0 00-4 4H4z"></path>
                </svg>
                <span x-text="submitting ? 'Reading sources and checking facts…' : 'Analyze Sources & Craft Website'"></span>
            </button>
        </form>
    </div>

    {{-- Right: Saved Projects + Trust Guarantees --}}
    <div class="lg:col-span-5 space-y-5">
        <div class="obsidian-card rounded-2xl p-5 space-y-3">
            <h3 class="text-xs font-bold uppercase tracking-[0.18em] text-[#e5c158]">Built-In Safeguards</h3>
            <div class="grid grid-cols-1 gap-2.5 text-xs text-[#b9b2a4]">
                <div class="flex items-start gap-2.5">
                    <span class="text-[#d4af37] font-bold">01</span>
                    <p><strong class="text-[#f4efe6]">Disambiguation:</strong> If multiple businesses match your name &amp; city, you select the exact one.</p>
                </div>
                <div class="flex items-start gap-2.5">
                    <span class="text-[#d4af37] font-bold">02</span>
                    <p><strong class="text-[#f4efe6]">Conflict Detection:</strong> Disagreeing phone numbers or hours are flagged for your choice.</p>
                </div>
                <div class="flex items-start gap-2.5">
                    <span class="text-[#d4af37] font-bold">03</span>
                    <p><strong class="text-[#f4efe6]">Blocked-Social Fallback:</strong> Login walls never crash the build—paste bio text or upload a screenshot.</p>
                </div>
            </div>
        </div>

        <div class="flex items-center justify-between px-1">
            <h2 class="font-display text-2xl font-bold text-[#faf6ee]">Saved Websites</h2>
            <span class="rounded-full border border-white/10 bg-white/5 px-2.5 py-0.5 text-[11px] font-medium text-[#b6afa2]">
                {{ $projects->count() }} in MySQL
            </span>
        </div>

        @forelse ($projects as $project)
            <div class="obsidian-card rounded-2xl p-5 hover:border-[#d4af37]/45 transition">
                <div class="flex items-start justify-between gap-3">
                    <div>
                        <h3 class="font-display text-xl font-bold text-[#faf6ee]">{{ $project->business_name }}</h3>
                        <p class="text-xs text-[#9c9588] mt-0.5">
                            {{ $project->city ?: 'Location not set' }} · {{ $project->sources_count }} sources · {{ $project->photos_count }} photos
                        </p>
                    </div>
                    @php
                        $badgeClasses = match ($project->status) {
                            'published' => 'bg-emerald-500/15 text-emerald-300 border-emerald-500/35',
                            'needs_clarification' => 'bg-amber-500/15 text-amber-300 border-amber-500/35',
                            'ready' => 'bg-[#d4af37]/15 text-[#f3dfb0] border-[#d4af37]/40',
                            default => 'bg-white/5 text-[#b6afa2] border-white/10',
                        };
                    @endphp
                    <span class="inline-flex items-center rounded-full border px-2.5 py-0.5 text-[11px] font-semibold {{ $badgeClasses }}">
                        {{ str_replace('_', ' ', ucfirst($project->status)) }}
                    </span>
                </div>

                <div class="mt-4 pt-3 border-t border-white/10 flex flex-wrap items-center gap-2">
                    @if ($project->status === 'needs_clarification' || $project->sections_count === 0)
                        <a href="{{ route('projects.clarify', $project) }}"
                            class="inline-flex items-center rounded-lg bg-amber-500/20 border border-amber-400/40 px-3 py-1.5 text-xs font-semibold text-amber-200 hover:bg-amber-500/30 transition focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-amber-300">
                            Review &amp; Clarify
                        </a>
                    @endif

                    @if ($project->sections_count > 0)
                        <a href="{{ route('projects.editor', $project) }}"
                            class="inline-flex items-center rounded-lg border border-[#d4af37]/40 bg-[#d4af37]/15 px-3 py-1.5 text-xs font-semibold text-[#f3dfb0] hover:bg-[#d4af37]/25 transition focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[#e5c158]">
                            Open Studio Editor
                        </a>
                    @endif

                    @if ($project->status === 'published')
                        <a href="{{ route('sites.show', $project->slug) }}" target="_blank"
                            class="inline-flex items-center rounded-lg border border-emerald-500/40 bg-emerald-500/15 px-3 py-1.5 text-xs font-semibold text-emerald-200 hover:bg-emerald-500/25 transition focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-emerald-300">
                            View Live Site ↗
                        </a>
                    @endif

                    <form action="{{ route('projects.destroy', $project) }}" method="POST" class="ml-auto" onsubmit="return confirm('Delete this website project permanently?')">
                        @csrf
                        @method('DELETE')
                        <button type="submit" class="rounded-lg text-xs text-rose-400 hover:text-rose-300 font-medium px-2 py-1 cursor-pointer focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-rose-400">Delete</button>
                    </form>
                </div>
            </div>
        @empty
            <div class="obsidian-card rounded-2xl p-8 text-center text-sm text-[#9c9588] border-dashed">
                No websites created yet. Submit your first business dossier on the left.
            </div>
        @endforelse
    </div>
</div>
@endsection
