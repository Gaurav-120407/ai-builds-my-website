@php
    $previewItems = collect($services?->content['items'] ?? [])->take(3)->values();
    $previewHighlights = collect($about?->content['highlights'] ?? [])->take(2)->values();
@endphp
<div class="space-y-3.5">
    {{-- Primary Brand Spotlight Bento Card --}}
    <div class="rounded-3xl p-6 sm:p-7 primary-panel shadow-xl border relative overflow-hidden"
        style="border-color: color-mix(in oklab, var(--brand-accent) 35%, transparent);">
        <div class="flex items-center justify-between gap-4 mb-6">
            <svg class="h-11 w-11 shrink-0" viewBox="0 0 48 48" role="img" aria-hidden="true" xmlns="http://www.w3.org/2000/svg">
                <rect x="2" y="2" width="44" height="44" rx="12" fill="none" stroke="currentColor" stroke-width="1.25" opacity="0.35"/>
                <rect x="6" y="6" width="36" height="36" rx="9" fill="none" stroke="{{ $accentColor }}" stroke-width="1.5"/>
                <text x="24" y="30" text-anchor="middle" fill="currentColor"
                    style="font-family: var(--font-display); font-weight: 700; font-size: {{ mb_strlen($initials) > 1 ? '15px' : '19px' }}; letter-spacing: 0.06em;">{{ $initials }}</text>
            </svg>
            @if (!empty($heroCity))
                <span class="inline-flex items-center gap-1.5 rounded-full px-3 py-1 text-[11px] font-semibold tracking-wide"
                    style="background-color: color-mix(in oklab, var(--primary-ink) 12%, transparent); color: var(--primary-ink);">
                    <span class="h-1.5 w-1.5 rounded-full" style="background-color: var(--brand-accent);"></span>
                    {{ $heroCity }}
                </span>
            @endif
        </div>

        <p class="font-display text-2xl sm:text-3xl font-bold tracking-tight leading-tight">{{ $project->business_name }}</p>
        @if (!empty($ccGlobal['phone']))
            <p class="mt-2 text-sm font-medium opacity-85">{{ $ccGlobal['phone'] }}</p>
        @elseif (!empty($ccGlobal['hours']))
            <p class="mt-2 text-sm font-medium opacity-85">{{ $ccGlobal['hours'] }}</p>
        @endif
    </div>

    {{-- Verified Offerings / Highlights Bento Stack --}}
    @if ($previewItems->isNotEmpty())
        <div class="space-y-2.5">
            @foreach ($previewItems as $idx => $item)
                <a href="#services" class="group surface-card rounded-2xl p-4 flex items-center justify-between gap-4 shadow-sm hover:-translate-y-0.5 transition">
                    <div class="flex items-center gap-3 min-w-0">
                        <span class="h-7 w-7 shrink-0 rounded-lg text-[11px] font-bold flex items-center justify-center tabular-nums"
                            style="background-color: var(--tint-surface); color: var(--accent-readable);">
                            {{ str_pad((string) ($idx + 1), 2, '0', STR_PAD_LEFT) }}
                        </span>
                        <span class="text-sm font-semibold truncate" style="color: var(--text-ink);">{{ $item['name'] ?? '' }}</span>
                    </div>
                    @if (!empty($item['price']))
                        <span class="shrink-0 rounded-full px-3 py-1 text-xs font-bold accent-btn tabular-nums">
                            {{ $item['price'] }}
                        </span>
                    @endif
                </a>
            @endforeach
        </div>
    @elseif ($previewHighlights->isNotEmpty())
        <div class="grid grid-cols-1 gap-2.5">
            @foreach ($previewHighlights as $idx => $hl)
                <div class="surface-card rounded-2xl p-4 flex items-start gap-3 shadow-sm">
                    <span class="h-6 w-6 shrink-0 rounded-lg text-[11px] font-bold flex items-center justify-center accent-btn">0{{ $idx + 1 }}</span>
                    <p class="text-xs font-medium leading-relaxed">{{ $hl }}</p>
                </div>
            @endforeach
        </div>
    @elseif (!empty($ccGlobal['address']) || !empty($ccGlobal['email']))
        <div class="surface-card rounded-2xl p-4 shadow-sm flex items-center justify-between gap-3">
            <span class="text-xs font-medium ink-muted truncate">{{ $ccGlobal['address'] ?: $ccGlobal['email'] }}</span>
            <a href="#contact" class="shrink-0 text-xs font-bold accent-label hover:underline">Contact →</a>
        </div>
    @endif
</div>
