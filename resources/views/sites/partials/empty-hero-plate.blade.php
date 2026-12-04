@php
    $plateGrainId = 'grain-' . preg_replace('/[^a-z0-9]/i', '', (string) ($project->id ?? '0'));
@endphp
<div class="relative overflow-hidden hairline-all {{ $preset === 'classic' ? 'aspect-[21/9] min-h-[260px]' : 'aspect-[4/3] min-h-[300px]' }} flex flex-col justify-between p-8 sm:p-12"
    style="background-color: var(--surface-alt); border-color: {{ $preset === 'luxury' ? 'var(--hairline-accent)' : 'var(--hairline-strong)' }};">
    {{-- Decorative SVG Paper Grain Texture --}}
    <svg class="pointer-events-none absolute inset-0 h-full w-full opacity-[0.045]" aria-hidden="true" xmlns="http://www.w3.org/2000/svg">
        <filter id="{{ $plateGrainId }}">
            <feTurbulence type="fractalNoise" baseFrequency="0.85" numOctaves="3" stitchTiles="stitch"/>
        </filter>
        <rect width="100%" height="100%" filter="url(#{{ $plateGrainId }})"/>
    </svg>

    {{-- Geometric Architectural Field --}}
    <div class="pointer-events-none absolute inset-4 border" style="border-color: var(--hairline);" aria-hidden="true"></div>
    <div class="pointer-events-none absolute -bottom-6 -right-4 font-display font-semibold select-none leading-none opacity-[0.06]"
        style="font-size: clamp(5rem, 11vw, 11rem); color: var(--text-ink);" aria-hidden="true">
        {{ $project->business_name }}
    </div>

    <div class="relative flex items-center justify-between gap-4">
        <span class="text-[10px] font-semibold uppercase tracking-[0.28em] accent-label">Monogram</span>
        <span class="h-[1px] flex-1 max-w-[96px]" style="background-color: var(--brand-accent); opacity: 0.45;"></span>
    </div>

    <div class="relative my-auto py-6 flex flex-col items-center text-center gap-4">
        <svg class="h-16 w-16" viewBox="0 0 64 64" role="img" aria-hidden="true" xmlns="http://www.w3.org/2000/svg">
            <rect x="2" y="2" width="60" height="60" fill="none" stroke="currentColor" stroke-width="1" opacity="0.35"/>
            <rect x="8" y="8" width="48" height="48" fill="none" stroke="{{ $accentColor }}" stroke-width="1.25"/>
            <text x="32" y="40" text-anchor="middle" fill="currentColor"
                style="font-family: var(--font-display); font-weight: 600; font-size: {{ mb_strlen($initials) > 1 ? '20px' : '26px' }}; letter-spacing: 0.08em;">{{ $initials }}</text>
        </svg>
        <p class="font-display text-2xl sm:text-3xl font-semibold tracking-tight max-w-md" style="color: var(--text-ink);">
            {{ $project->business_name }}
        </p>
        @if (!empty($heroCity))
            <p class="text-[11px] uppercase tracking-[0.26em] ink-muted">{{ $heroCity }}</p>
        @endif
    </div>

    <div class="relative flex items-center justify-between text-[10px] uppercase tracking-[0.24em] ink-muted">
        <span>{{ ucfirst($preset) }} Edition</span>
        @if (!empty($heroCity))
            <span>{{ $heroCity }}</span>
        @endif
    </div>
</div>
