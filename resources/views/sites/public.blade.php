<!DOCTYPE html>
<html lang="en" class="scroll-smooth">
@php
    $vf = $project->verified_facts ?? [];
    $verifiedName = $vf['business_name'] ?? $project->business_name;
    $verifiedCity = $vf['city'] ?? $project->city;
    $metaDescription = !empty($vf['description']) ? (string) $vf['description'] : null;
    $firstPhoto = $photosById->first();

    $hexPattern = '/^#([0-9a-fA-F]{3}|[0-9a-fA-F]{6})$/';
    $primaryColor = preg_match($hexPattern, (string) ($theme['primary_color'] ?? '')) ? $theme['primary_color'] : '#09090b';
    $accentColor = preg_match($hexPattern, (string) ($theme['accent_color'] ?? '')) ? $theme['accent_color'] : '#d4af37';
    $siteInitial = mb_strtoupper(mb_substr(trim((string) $verifiedName), 0, 1) ?: 'B');
    $safeInitialXml = htmlspecialchars($siteInitial, ENT_XML1 | ENT_QUOTES, 'UTF-8');
    $faviconSvg = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 64 64">'
        . '<rect x="2" y="2" width="60" height="60" rx="14" fill="' . $primaryColor . '" stroke="' . $accentColor . '" stroke-width="4"/>'
        . '<text x="32" y="43" text-anchor="middle" font-family="Georgia,serif" font-size="34" font-weight="bold" fill="' . $accentColor . '">' . $safeInitialXml . '</text>'
        . '</svg>';
    $faviconDataUri = 'data:image/svg+xml,' . rawurlencode($faviconSvg);

    $safeUrl = static function (?string $url): ?string {
        $u = trim((string) $url);
        if ($u === '') {
            return null;
        }
        if (! preg_match('#^https?://#i', $u)) {
            $u = 'https://' . ltrim($u, '/');
        }
        return filter_var($u, FILTER_VALIDATE_URL) ? $u : null;
    };

    $schema = array_filter([
        '@context' => 'https://schema.org',
        '@type' => 'LocalBusiness',
        'name' => $verifiedName,
        'description' => $metaDescription,
        'telephone' => !empty($vf['phone']) ? (string) $vf['phone'] : null,
        'email' => !empty($vf['email']) ? (string) $vf['email'] : null,
        'openingHours' => !empty($vf['hours']) ? (string) $vf['hours'] : null,
        'url' => $safeUrl($vf['website'] ?? null),
        'address' => (!empty($vf['address']) || !empty($verifiedCity)) ? array_filter([
            '@type' => 'PostalAddress',
            'streetAddress' => !empty($vf['address']) ? (string) $vf['address'] : null,
            'addressLocality' => !empty($verifiedCity) ? (string) $verifiedCity : null,
        ]) : null,
        'priceRange' => !empty($vf['priceRange']) ? (string) $vf['priceRange'] : null,
        'aggregateRating' => !empty($vf['aggregateRating']) ? $vf['aggregateRating'] : null,
        'review' => !empty($vf['review']) ? $vf['review'] : null,
    ]);
@endphp
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>{{ $project->business_name }}{{ $project->city ? ' — ' . $project->city : '' }}</title>
    <link rel="icon" type="image/svg+xml" href="{{ $faviconDataUri }}">
    <link rel="alternate icon" href="{{ asset('favicon.ico') }}">
    @if (!empty($metaDescription))
        <meta name="description" content="{{ Str::limit($metaDescription, 155) }}">
        <meta property="og:description" content="{{ Str::limit($metaDescription, 155) }}">
    @endif
    <meta property="og:title" content="{{ $verifiedName }}{{ $verifiedCity ? ' — ' . $verifiedCity : '' }}">
    <meta property="og:type" content="website">
    @if ($firstPhoto)
        <meta property="og:image" content="{{ route('assets.show', $firstPhoto) }}">
    @endif

    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Cormorant+Garamond:ital,wght@0,600;0,700;1,600&family=Plus+Jakarta+Sans:wght@400;500;600;700&display=swap" rel="stylesheet">
    @include('partials.tailwind-config')
    <script src="https://cdn.tailwindcss.com"></script>
    <script defer src="https://cdn.jsdelivr.net/npm/alpinejs@3.x.x/dist/cdn.min.js"></script>
    <style>
        :root {
            --brand-primary: {{ $primaryColor }};
            --brand-accent: {{ $accentColor }};
        }
        body { font-family: 'Plus Jakarta Sans', system-ui, -apple-system, sans-serif; }
        .font-display { font-family: 'Cormorant Garamond', Georgia, serif; }
        .gold-text {
            background: linear-gradient(135deg, #faecc2 0%, var(--brand-accent) 55%, #a88220 100%);
            -webkit-background-clip: text;
            -webkit-text-fill-color: transparent;
        }
        .gold-rule {
            height: 1px;
            background: linear-gradient(90deg, transparent, var(--brand-accent), transparent);
        }
        a:focus-visible,
        button:focus-visible {
            outline: 2px solid var(--brand-accent);
            outline-offset: 2px;
        }
        @media (prefers-reduced-motion: no-preference) {
            .reveal { opacity: 0; transform: translateY(14px); transition: opacity 0.6s ease, transform 0.6s ease; }
            .reveal.is-visible { opacity: 1; transform: translateY(0); }
        }
        [x-cloak] { display: none !important; }
    </style>
    <script type="application/ld+json">{!! json_encode($schema, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) !!}</script>
</head>
@php
    $preset = $theme['preset'] ?? 'luxury';
    $isDark = in_array($preset, ['luxury', 'bold'], true);

    $hexClean = ltrim($accentColor, '#');
    if (strlen($hexClean) === 3) {
        $hexClean = $hexClean[0] . $hexClean[0] . $hexClean[1] . $hexClean[1] . $hexClean[2] . $hexClean[2];
    }
    $r = hexdec(substr($hexClean, 0, 2));
    $g = hexdec(substr($hexClean, 2, 2));
    $b = hexdec(substr($hexClean, 4, 2));
    $accentLum = (0.299 * $r + 0.587 * $g + 0.114 * $b) / 255;
    $accentBtnText = $accentLum > 0.45 ? '#09090b' : '#ffffff';

    $bodyClass = match ($preset) {
        'warm' => 'bg-[#fbf7f0] text-stone-900',
        'classic' => 'bg-white text-slate-900',
        'modern' => 'bg-slate-50 text-slate-900',
        'bold' => 'bg-slate-950 text-slate-100',
        default => 'bg-[#08080a] text-[#f5f0e6]',
    };

    $navClass = match ($preset) {
        'warm' => 'bg-[#fbf7f0]/95 border-b border-stone-300 text-stone-900',
        'classic' => 'bg-white/95 border-b border-slate-200 text-slate-900',
        'modern' => 'bg-slate-50/95 border-b border-slate-200 text-slate-900',
        'bold' => 'bg-slate-950/90 border-b border-slate-800 text-slate-100',
        default => 'bg-[#08080a]/85 border-b border-[#d4af37]/20 text-[#f5f0e6]',
    };

    $surfaceAlt = match ($preset) {
        'warm' => 'bg-[#f4ecdf]',
        'classic' => 'bg-slate-50',
        'modern' => 'bg-white',
        'bold' => 'bg-slate-900',
        default => 'bg-[#0e0e13]',
    };

    $sectionBorder = match ($preset) {
        'warm' => 'border-stone-300',
        'classic', 'modern' => 'border-slate-200',
        'bold' => 'border-slate-800',
        default => 'border-[#d4af37]/20',
    };

    $cardClass = match ($preset) {
        'warm' => 'bg-white border-stone-300 text-stone-900',
        'classic' => 'bg-white border-slate-300 text-slate-900',
        'modern' => 'bg-white border-slate-200 text-slate-900',
        'bold' => 'bg-slate-900 border-slate-700 text-slate-100',
        default => 'bg-gradient-to-b from-[#15151b] to-[#0e0e13] border-[#d4af37]/25 text-[#f5f0e6]',
    };

    $mutedClass = match ($preset) {
        'warm' => 'text-stone-700',
        'classic', 'modern' => 'text-slate-700',
        'bold' => 'text-slate-300',
        default => 'text-[#b3ab9c]',
    };

    $borderSubtle = match ($preset) {
        'warm' => 'border-stone-300',
        'classic', 'modern' => 'border-slate-300',
        'bold' => 'border-slate-700',
        default => 'border-white/15',
    };

    $hoverSubtle = match ($preset) {
        'warm' => 'hover:bg-stone-100',
        'classic', 'modern' => 'hover:bg-slate-100',
        default => 'hover:bg-white/5',
    };

    $accentLabelClass = $isDark ? 'text-[#e5c158]' : ($preset === 'warm' ? 'text-stone-800' : 'text-slate-800');
    $navLinkHover = $isDark ? 'hover:text-[#e5c158]' : ($preset === 'warm' ? 'hover:text-stone-950 hover:underline' : 'hover:text-slate-950 hover:underline');
    $cardHoverBorder = $isDark ? 'hover:border-[#d4af37]/60' : ($preset === 'warm' ? 'hover:border-stone-500' : 'hover:border-slate-400');

    $hero = $sections->get('hero');
    $about = $sections->get('about');
    $services = $sections->get('services');
    $gallery = $sections->get('gallery');
    $contact = $sections->get('contact');

    $galleryPhotos = ($gallery && !empty($gallery->content['photo_ids']))
        ? collect($gallery->content['photo_ids'])->map(fn ($id) => $photosById->get((int) $id))->filter()->values()
        : collect();
    $galleryItems = $galleryPhotos->map(fn ($p) => [
        'url' => route('assets.show', $p),
        'alt' => $p->caption ?: $project->business_name,
    ])->values()->all();

    $initial = mb_strtoupper(mb_substr(trim($project->business_name), 0, 1) ?: 'B');
@endphp
<body class="{{ $bodyClass }} min-h-screen antialiased"
    x-data="{
        galleryItems: @js($galleryItems),
        lightboxIndex: null,
        copied: false,
        mobileMenu: false,
        get currentLightbox() {
            return this.lightboxIndex !== null ? (this.galleryItems[this.lightboxIndex] || null) : null;
        },
        openLightbox(idx) {
            if (!this.galleryItems.length) return;
            this.lightboxIndex = idx;
            this.$nextTick(() => this.$refs.lightboxClose?.focus());
        },
        closeLightbox() {
            this.lightboxIndex = null;
        },
        prevLightbox() {
            if (this.lightboxIndex === null || !this.galleryItems.length) return;
            this.lightboxIndex = (this.lightboxIndex - 1 + this.galleryItems.length) % this.galleryItems.length;
        },
        nextLightbox() {
            if (this.lightboxIndex === null || !this.galleryItems.length) return;
            this.lightboxIndex = (this.lightboxIndex + 1) % this.galleryItems.length;
        },
        openMobileMenu() {
            this.mobileMenu = true;
            this.$nextTick(() => {
                const focusables = this.getDrawerFocusables();
                if (focusables.length) focusables[0].focus();
            });
        },
        closeMobileMenu(restoreFocus = true) {
            if (!this.mobileMenu) return;
            this.mobileMenu = false;
            if (restoreFocus) {
                this.$nextTick(() => this.$refs.mobileMenuButton?.focus());
            }
        },
        getDrawerFocusables() {
            if (!this.$refs.mobileDrawer) return [];
            return Array.from(this.$refs.mobileDrawer.querySelectorAll('a[href], button:not([disabled])'))
                .filter(el => el.offsetParent !== null);
        },
        trapMenuFocus(e) {
            if (!this.mobileMenu) return;
            const focusables = this.getDrawerFocusables();
            if (!focusables.length) return;
            const first = focusables[0];
            const last = focusables[focusables.length - 1];
            if (e.shiftKey && document.activeElement === first) {
                e.preventDefault();
                last.focus();
            } else if (!e.shiftKey && document.activeElement === last) {
                e.preventDefault();
                first.focus();
            }
        }
    }"
    @keydown.escape.window="if (lightboxIndex !== null) { closeLightbox(); } else if (mobileMenu) { closeMobileMenu(true); }"
    @keydown.arrow-left.window="if (lightboxIndex !== null) { prevLightbox(); }"
    @keydown.arrow-right.window="if (lightboxIndex !== null) { nextLightbox(); }">
    @if ($isPreview)
        <div class="bg-[#d4af37] text-zinc-950 text-xs font-bold py-2 px-4 text-center flex items-center justify-center gap-4">
            <span>Live Preview · Status: {{ str_replace('_', ' ', ucfirst($project->status)) }}</span>
            <a href="{{ route('projects.editor', $project) }}" class="underline font-extrabold rounded px-1 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-zinc-950">← Return to Studio Editor</a>
        </div>
    @endif

    {{-- Top Navigation --}}
    <nav class="sticky top-0 z-30 backdrop-blur-xl {{ $navClass }}">
        <div class="max-w-6xl mx-auto px-4 sm:px-6 min-h-18 py-3.5 flex items-center justify-between gap-4">
            <a href="#" class="flex items-center gap-3 group min-w-0 rounded-lg focus-visible:outline-none focus-visible:ring-2">
                <span class="shrink-0 inline-flex h-9 w-9 items-center justify-center rounded-lg border font-display text-lg font-bold tracking-wider {{ $isDark ? '' : $borderSubtle }}"
                    style="border-color: {{ $isDark ? 'var(--brand-accent)' : '' }}; {{ $isDark ? 'color: var(--brand-accent);' : 'background-color: var(--brand-accent); color: ' . $accentBtnText . ';' }}">
                    {{ $initial }}
                </span>
                <span class="truncate {{ $isDark ? 'font-display text-xl sm:text-2xl font-bold tracking-wide text-[#faf6ee]' : 'font-bold text-lg text-slate-900' }}">
                    {{ $project->business_name }}
                </span>
            </a>

            <div class="hidden md:flex items-center gap-7 text-xs uppercase tracking-[0.16em] font-semibold {{ $mutedClass }}">
                @if ($about && (!empty($about->content['story']) || !empty($about->content['highlights'])))
                    <a href="#about" class="rounded px-1 py-0.5 {{ $navLinkHover }} transition">About</a>
                @endif
                @if ($services && !empty($services->content['items']))
                    <a href="#services" class="rounded px-1 py-0.5 {{ $navLinkHover }} transition">Offerings</a>
                @endif
                @if ($galleryPhotos->isNotEmpty())
                    <a href="#gallery" class="rounded px-1 py-0.5 {{ $navLinkHover }} transition">Gallery</a>
                @endif
                @if ($contact)
                    <a href="#contact" class="rounded px-1 py-0.5 {{ $navLinkHover }} transition">Contact</a>
                @endif
            </div>

            <div class="flex items-center gap-2">
                @if ($contact && !empty($contact->content['phone']))
                    <a href="tel:{{ preg_replace('/[^+\d]/', '', $contact->content['phone']) }}"
                        class="hidden sm:inline-flex rounded-full px-5 py-2 text-xs font-bold tracking-wide transition shadow-lg hover:opacity-90"
                        style="background-color: var(--brand-accent); color: {{ $accentBtnText }};">
                        {{ $contact->content['phone'] }}
                    </a>
                @elseif ($contact)
                    <a href="#contact"
                        class="hidden sm:inline-flex rounded-full px-5 py-2 text-xs font-bold tracking-wide transition shadow-lg hover:opacity-90"
                        style="background-color: var(--brand-accent); color: {{ $accentBtnText }};">
                        Get in Touch
                    </a>
                @endif

                <button type="button" x-ref="mobileMenuButton"
                    @click="mobileMenu ? closeMobileMenu(false) : openMobileMenu()"
                    aria-label="Toggle Menu"
                    :aria-expanded="mobileMenu.toString()"
                    aria-controls="mobile-menu-drawer"
                    class="md:hidden rounded-lg border {{ $borderSubtle }} {{ $hoverSubtle }} px-3 py-1.5 text-xs font-semibold cursor-pointer">
                    <span x-text="mobileMenu ? '✕' : '☰'"></span>
                </button>
            </div>
        </div>

        {{-- Mobile Drawer (Unified Focus Trap Across Every Preset) --}}
        <div id="mobile-menu-drawer" x-ref="mobileDrawer" x-show="mobileMenu" x-cloak
            role="dialog" aria-modal="true" aria-label="Site navigation"
            @keydown.tab="trapMenuFocus($event)"
            class="md:hidden border-t {{ $borderSubtle }} {{ $isDark ? 'bg-[#08080a] text-[#f5f0e6]' : ($preset === 'warm' ? 'bg-[#fbf7f0] text-stone-900' : 'bg-white text-slate-900') }} px-4 py-4 space-y-2 text-xs uppercase tracking-widest font-semibold">
            <div class="flex items-center justify-between pb-2 border-b {{ $borderSubtle }}">
                <span class="text-[11px] font-bold {{ $mutedClass }}">Navigation</span>
                <button type="button" @click="closeMobileMenu(true)" aria-label="Close navigation menu"
                    class="rounded-lg border {{ $borderSubtle }} {{ $hoverSubtle }} px-2.5 py-1 text-xs font-bold cursor-pointer">
                    Close ✕
                </button>
            </div>
            @if ($about && (!empty($about->content['story']) || !empty($about->content['highlights'])))
                <a href="#about" @click="closeMobileMenu(false)" class="block rounded-lg px-2 py-2 {{ $hoverSubtle }} {{ $navLinkHover }}">About</a>
            @endif
            @if ($services && !empty($services->content['items']))
                <a href="#services" @click="closeMobileMenu(false)" class="block rounded-lg px-2 py-2 {{ $hoverSubtle }} {{ $navLinkHover }}">Offerings</a>
            @endif
            @if ($galleryPhotos->isNotEmpty())
                <a href="#gallery" @click="closeMobileMenu(false)" class="block rounded-lg px-2 py-2 {{ $hoverSubtle }} {{ $navLinkHover }}">Gallery</a>
            @endif
            @if ($contact)
                <a href="#contact" @click="closeMobileMenu(false)" class="block rounded-lg px-2 py-2 {{ $hoverSubtle }} {{ $navLinkHover }}">Contact</a>
            @endif
        </div>
    </nav>

    {{-- Dynamic Ordered Sections --}}
    @foreach ($sections as $section)
        @if ($section->section_key === 'hero')
            @php
                $hc = $section->content ?? [];
                $coverPhoto = !empty($hc['cover_photo_id']) ? $photosById->get((int) $hc['cover_photo_id']) : null;
                $heroCity = $contact?->content['city'] ?? $project->city;
                $heroHours = $contact?->content['hours'] ?? null;
                $heroSectionBg = match ($preset) {
                    'warm' => 'bg-[#f6efe2] text-stone-900',
                    'classic' => 'bg-white text-slate-900',
                    'modern' => 'bg-slate-100 text-slate-900',
                    default => 'text-[#faf6ee]',
                };
                $heroInlineBg = $isDark
                    ? 'background: radial-gradient(ellipse 70% 60% at 75% 15%, color-mix(in srgb, var(--brand-accent) 18%, transparent), transparent 65%), linear-gradient(155deg, var(--brand-primary) 0%, #050507 100%);'
                    : '';
            @endphp
            <section class="relative overflow-hidden py-16 sm:py-28 border-b {{ $sectionBorder }} {{ $heroSectionBg }}" style="{{ $heroInlineBg }}">
                @if ($isDark)
                    <div class="pointer-events-none absolute inset-0 opacity-[0.04]"
                        style="background-image: linear-gradient(to right, #d4af37 1px, transparent 1px), linear-gradient(to bottom, #d4af37 1px, transparent 1px); background-size: 56px 56px;"></div>
                @endif

                <div class="relative max-w-6xl mx-auto px-4 sm:px-6 grid grid-cols-1 lg:grid-cols-12 gap-12 items-center">
                    <div class="lg:col-span-7 space-y-6">
                        @if (!empty($hc['badge']) || $heroCity)
                            <div class="inline-flex items-center gap-3">
                                <span class="h-[1px] w-8" style="background-color: var(--brand-accent)"></span>
                                <span class="text-xs font-bold uppercase tracking-[0.24em] {{ $accentLabelClass }}">
                                    {{ $hc['badge'] ?: $heroCity }}
                                </span>
                            </div>
                        @endif

                        <h1 class="font-display text-4xl sm:text-6xl font-bold leading-[1.06] tracking-tight {{ $isDark ? 'text-[#faf6ee]' : 'text-slate-950' }}">
                            {{ $hc['headline'] ?: $project->business_name }}
                        </h1>

                        @if (!empty($hc['subheadline']))
                            <p class="text-base sm:text-lg {{ $isDark ? 'text-[#cbc3b4]' : $mutedClass }} max-w-2xl leading-relaxed">
                                {{ $hc['subheadline'] }}
                            </p>
                        @endif

                        <div class="pt-2 flex flex-wrap items-center gap-4">
                            @if (!empty($hc['cta_text']))
                                <a href="{{ $hc['cta_target'] ?? '#contact' }}"
                                    class="rounded-xl px-7 py-3.5 text-sm font-bold tracking-wide shadow-lg transition hover:scale-[1.01]"
                                    style="background-color: var(--brand-accent); color: {{ $accentBtnText }};">
                                    {{ $hc['cta_text'] }}
                                </a>
                            @endif
                            @if ($services && !empty($services->content['items']))
                                <a href="#services" class="rounded-xl border px-6 py-3.5 text-sm font-semibold transition {{ $isDark ? 'border-[#d4af37]/40 bg-white/[0.04] text-[#f3dfb0] hover:bg-white/[0.09]' : $borderSubtle . ' bg-white text-slate-900 ' . $hoverSubtle }}">
                                    Explore Offerings →
                                </a>
                            @endif
                        </div>

                        @if ($heroCity || $heroHours)
                            <div class="pt-4 flex flex-wrap items-center gap-x-6 gap-y-2 text-xs {{ $mutedClass }} border-t {{ $borderSubtle }}">
                                @if ($heroCity)
                                    <span class="inline-flex items-center gap-1.5">
                                        <span class="h-1.5 w-1.5 rounded-full" style="background-color: var(--brand-accent)"></span>
                                        {{ $heroCity }}
                                    </span>
                                @endif
                                @if ($heroHours)
                                    <span class="inline-flex items-center gap-1.5">
                                        <span class="h-1.5 w-1.5 rounded-full" style="background-color: var(--brand-accent)"></span>
                                        {{ $heroHours }}
                                    </span>
                                @endif
                            </div>
                        @endif
                    </div>

                    <div class="lg:col-span-5">
                        @if ($coverPhoto)
                            <div class="relative">
                                <div class="absolute -inset-3 rounded-2xl border opacity-45 pointer-events-none" style="border-color: var(--brand-accent)"></div>
                                <img src="{{ route('assets.show', $coverPhoto) }}" alt="{{ $project->business_name }}" fetchpriority="high"
                                    class="relative w-full h-80 sm:h-[420px] object-cover rounded-2xl shadow-2xl border {{ $borderSubtle }}">
                            </div>
                        @else
                            <div class="relative rounded-2xl border p-8 sm:p-10 shadow-2xl {{ $isDark ? 'bg-gradient-to-br from-[#17161d] to-[#0a0a0d] border-[#d4af37]/40' : $cardClass }}">
                                <div class="flex flex-col items-center text-center space-y-4">
                                    <div class="h-20 w-20 rounded-full border-2 flex items-center justify-center font-display text-4xl font-bold {{ $isDark ? 'gold-text' : '' }}"
                                        style="border-color: var(--brand-accent); {{ $isDark ? '' : 'background-color: var(--brand-accent); color: ' . $accentBtnText . ';' }}">
                                        {{ $initial }}
                                    </div>
                                    <div class="gold-rule w-24"></div>
                                    <p class="font-display text-2xl font-bold {{ $isDark ? 'text-[#faf6ee]' : 'text-slate-900' }}">{{ $project->business_name }}</p>
                                    @if ($heroCity)
                                        <p class="text-xs font-semibold uppercase tracking-[0.22em] {{ $accentLabelClass }}">{{ $heroCity }}</p>
                                    @endif
                                    @if (!empty($contact?->content['phone']))
                                        <p class="text-sm font-semibold {{ $isDark ? 'text-[#e6dfd1]' : 'text-slate-800' }} pt-2">{{ $contact->content['phone'] }}</p>
                                    @endif
                                </div>
                            </div>
                        @endif
                    </div>
                </div>
            </section>

        @elseif ($section->section_key === 'about')
            @php $ac = $section->content ?? []; @endphp
            @if (!empty($ac['story']) || !empty($ac['highlights']))
                <section id="about" class="reveal py-20 sm:py-24">
                    <div class="max-w-6xl mx-auto px-4 sm:px-6 grid grid-cols-1 lg:grid-cols-12 gap-10 items-start">
                        <div class="lg:col-span-4 space-y-3">
                            <p class="text-xs font-bold uppercase tracking-[0.22em] {{ $accentLabelClass }}">Story &amp; Identity</p>
                            <h2 class="font-display text-3xl sm:text-4xl font-bold leading-tight">{{ $ac['heading'] ?: 'About Us' }}</h2>
                            <div class="h-[2px] w-14" style="background-color: var(--brand-accent)"></div>
                        </div>

                        <div class="lg:col-span-8 space-y-8">
                            @if (!empty($ac['story']))
                                <p class="text-base sm:text-lg leading-relaxed {{ $mutedClass }}">{{ $ac['story'] }}</p>
                            @endif

                            @if (!empty($ac['highlights']))
                                <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                                    @foreach ($ac['highlights'] as $idx => $highlight)
                                        <div class="rounded-2xl border p-5 flex items-start gap-3.5 shadow-sm transition {{ $cardHoverBorder }} {{ $cardClass }}">
                                            <span class="font-display text-xl font-bold leading-none {{ $accentLabelClass }}">
                                                {{ str_pad((string) ($idx + 1), 2, '0', STR_PAD_LEFT) }}
                                            </span>
                                            <span class="text-sm font-medium leading-relaxed">{{ $highlight }}</span>
                                        </div>
                                    @endforeach
                                </div>
                            @endif
                        </div>
                    </div>
                </section>
            @endif

        @elseif ($section->section_key === 'services' && !empty($section->content['items']))
            @php $sc = $section->content ?? []; @endphp
            <section id="services" class="reveal py-20 sm:py-24 {{ $surfaceAlt }} border-y {{ $sectionBorder }}">
                <div class="max-w-6xl mx-auto px-4 sm:px-6 space-y-12">
                    <div class="flex flex-col sm:flex-row sm:items-end justify-between gap-4">
                        <div class="space-y-2">
                            <p class="text-xs font-bold uppercase tracking-[0.22em] {{ $accentLabelClass }}">Curated Offerings</p>
                            <h2 class="font-display text-3xl sm:text-4xl font-bold">{{ $sc['heading'] ?: 'Services & Pricing' }}</h2>
                        </div>
                        @if (!empty($sc['subtitle']))
                            <p class="text-sm {{ $mutedClass }} max-w-md">{{ $sc['subtitle'] }}</p>
                        @endif
                    </div>

                    <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-5">
                        @foreach ($sc['items'] as $item)
                            <div class="group rounded-2xl border p-6 shadow-sm transition duration-200 hover:-translate-y-0.5 {{ $cardHoverBorder }} flex flex-col justify-between gap-4 {{ $cardClass }}">
                                <div class="space-y-2.5">
                                    <div class="flex items-start justify-between gap-3">
                                        <h3 class="font-display text-xl font-bold leading-snug">{{ $item['name'] ?? '' }}</h3>
                                        @if (!empty($item['price']))
                                            <span class="shrink-0 rounded-full px-3 py-1 text-xs font-bold tracking-wide"
                                                style="background-color: var(--brand-accent); color: {{ $accentBtnText }};">
                                                {{ $item['price'] }}
                                            </span>
                                        @endif
                                    </div>
                                    @if (!empty($item['description']))
                                        <p class="text-sm {{ $mutedClass }} leading-relaxed">{{ $item['description'] }}</p>
                                    @endif
                                </div>
                                <div class="gold-rule opacity-30 group-hover:opacity-80 transition"></div>
                            </div>
                        @endforeach
                    </div>
                </div>
            </section>

        @elseif ($section->section_key === 'gallery' && $galleryPhotos->isNotEmpty())
            @php $gc = $section->content ?? []; @endphp
            <section id="gallery" class="reveal py-20 sm:py-24">
                <div class="max-w-6xl mx-auto px-4 sm:px-6 space-y-10">
                    <div class="space-y-2">
                        <p class="text-xs font-bold uppercase tracking-[0.22em] {{ $accentLabelClass }}">Visual Showcase</p>
                        <h2 class="font-display text-3xl sm:text-4xl font-bold">{{ $gc['heading'] ?: 'Gallery' }}</h2>
                        @if (!empty($gc['subtitle']))
                            <p class="text-sm {{ $mutedClass }}">{{ $gc['subtitle'] }}</p>
                        @endif
                    </div>

                    <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-4">
                        @foreach ($galleryPhotos as $idx => $photo)
                            @php $photoUrl = route('assets.show', $photo); @endphp
                            <button type="button" @click="openLightbox({{ $idx }})"
                                aria-label="View photo {{ $idx + 1 }} of {{ $galleryPhotos->count() }}"
                                class="group relative rounded-2xl overflow-hidden border shadow-md cursor-pointer {{ $cardClass }} {{ $idx === 0 && $galleryPhotos->count() >= 3 ? 'sm:col-span-2 lg:row-span-2 min-h-[280px]' : '' }}">
                                <img src="{{ $photoUrl }}" alt="{{ $photo->caption ?: $project->business_name }}" loading="lazy"
                                    class="w-full {{ $idx === 0 && $galleryPhotos->count() >= 3 ? 'h-full min-h-[320px] max-h-[540px]' : 'h-64' }} object-cover group-hover:scale-105 transition duration-500">
                                <div class="pointer-events-none absolute inset-0 bg-gradient-to-t from-black/50 via-transparent to-transparent opacity-0 group-hover:opacity-100 transition"></div>
                            </button>
                        @endforeach
                    </div>
                </div>
            </section>

        @elseif ($section->section_key === 'contact')
            @php
                $cc = $section->content ?? [];
                $websiteHref = $safeUrl($cc['website'] ?? null);
                $mapsHref = $safeUrl($cc['google_business_url'] ?? null);
                $hasLocation = !empty($cc['address']) || !empty($cc['city']);
                $contactPanelClass = match ($preset) {
                    'warm' => 'bg-[#fbf7f0] border-stone-300 text-stone-900',
                    'classic', 'modern' => 'bg-slate-50 border-slate-300 text-slate-900',
                    'bold' => 'bg-slate-950 border-slate-700 text-slate-100',
                    default => 'bg-[#09090c] border-[#d4af37]/30 text-[#f5f0e6]',
                };
                $contactLinkClass = $isDark ? 'text-[#f3dfb0]' : 'text-slate-900 underline decoration-2 underline-offset-4';
            @endphp
            <section id="contact" class="reveal py-20 sm:py-24 {{ $surfaceAlt }} border-t {{ $sectionBorder }}">
                <div class="max-w-6xl mx-auto px-4 sm:px-6">
                    <div class="rounded-3xl border p-8 sm:p-12 shadow-2xl grid grid-cols-1 lg:grid-cols-12 gap-10 items-center {{ $cardClass }}">
                        <div class="lg:col-span-7 space-y-6">
                            <div class="space-y-2">
                                <p class="text-xs font-bold uppercase tracking-[0.22em] {{ $accentLabelClass }}">Concierge &amp; Visit</p>
                                <h2 class="font-display text-3xl sm:text-4xl font-bold">{{ $cc['heading'] ?: 'Visit or Contact Us' }}</h2>
                            </div>

                            <div class="grid grid-cols-1 sm:grid-cols-2 gap-6 text-sm pt-2">
                                @if (!empty($cc['phone']))
                                    <div>
                                        <p class="text-[11px] font-bold uppercase tracking-[0.18em] {{ $mutedClass }}">Phone</p>
                                        <div class="mt-1.5 flex items-center gap-2 flex-wrap">
                                            <a href="tel:{{ preg_replace('/[^+\d]/', '', $cc['phone']) }}" class="text-base font-bold hover:underline {{ $contactLinkClass }}">
                                                {{ $cc['phone'] }}
                                            </a>
                                            <button type="button" @click="navigator.clipboard?.writeText(@js($cc['phone'])); copied = true; setTimeout(() => copied = false, 1800)"
                                                class="text-[11px] px-2 py-0.5 rounded border {{ $borderSubtle }} {{ $mutedClass }} {{ $hoverSubtle }} cursor-pointer">
                                                <span x-text="copied ? 'Copied' : 'Copy'"></span>
                                            </button>
                                        </div>
                                    </div>
                                @endif

                                @if (!empty($cc['email']))
                                    <div>
                                        <p class="text-[11px] font-bold uppercase tracking-[0.18em] {{ $mutedClass }}">Email</p>
                                        <a href="mailto:{{ $cc['email'] }}" class="mt-1.5 inline-block text-base font-bold hover:underline break-all {{ $contactLinkClass }}">
                                            {{ $cc['email'] }}
                                        </a>
                                    </div>
                                @endif

                                @if ($hasLocation)
                                    <div>
                                        <p class="text-[11px] font-bold uppercase tracking-[0.18em] {{ $mutedClass }}">Location</p>
                                        <p class="mt-1.5 text-base leading-relaxed">{{ trim(($cc['address'] ?? '') . (!empty($cc['address']) && !empty($cc['city']) ? ', ' : '') . ($cc['city'] ?? '')) }}</p>
                                    </div>
                                @endif

                                @if (!empty($cc['hours']))
                                    <div>
                                        <p class="text-[11px] font-bold uppercase tracking-[0.18em] {{ $mutedClass }}">Hours</p>
                                        <p class="mt-1.5 text-base leading-relaxed">{{ $cc['hours'] }}</p>
                                    </div>
                                @endif
                            </div>
                        </div>

                        <div class="lg:col-span-5 rounded-2xl border p-6 sm:p-7 space-y-3 {{ $contactPanelClass }}">
                            <p class="text-xs font-bold uppercase tracking-[0.18em] {{ $accentLabelClass }}">Direct Actions</p>

                            @if (!empty($cc['phone']))
                                <a href="tel:{{ preg_replace('/[^+\d]/', '', $cc['phone']) }}"
                                    class="w-full inline-flex items-center justify-center rounded-xl px-5 py-3 text-xs font-bold tracking-wide transition hover:opacity-90"
                                    style="background-color: var(--brand-accent); color: {{ $accentBtnText }};">
                                    Call {{ $cc['phone'] }}
                                </a>
                            @endif

                            @if (!empty($cc['email']))
                                <a href="mailto:{{ $cc['email'] }}"
                                    class="w-full inline-flex items-center justify-center rounded-xl border px-5 py-3 text-xs font-semibold transition {{ $isDark ? 'border-[#d4af37]/40 text-[#f5f0e6]' : $borderSubtle . ' bg-white text-slate-900' }} {{ $hoverSubtle }}">
                                    Send an Email
                                </a>
                            @endif

                            @if ($mapsHref)
                                <a href="{{ $mapsHref }}" target="_blank" rel="noopener noreferrer"
                                    class="w-full inline-flex items-center justify-center rounded-xl border {{ $borderSubtle }} px-5 py-3 text-xs font-semibold {{ $isDark ? '' : 'bg-white text-slate-900' }} {{ $hoverSubtle }} transition">
                                    Directions on Google Maps ↗
                                </a>
                            @endif

                            @if ($websiteHref || !empty($cc['social_links']))
                                <div class="pt-3 border-t {{ $borderSubtle }} flex flex-wrap gap-2">
                                    @if ($websiteHref)
                                        <a href="{{ $websiteHref }}" target="_blank" rel="noopener noreferrer" class="rounded-lg border {{ $borderSubtle }} px-3 py-1.5 text-xs font-semibold {{ $hoverSubtle }} {{ $cardHoverBorder }}">Official Website ↗</a>
                                    @endif
                                    @foreach ($cc['social_links'] ?? [] as $social)
                                        @if ($socialHref = $safeUrl($social))
                                            <a href="{{ $socialHref }}" target="_blank" rel="noopener noreferrer" class="rounded-lg border {{ $borderSubtle }} px-3 py-1.5 text-xs font-semibold {{ $hoverSubtle }} {{ $cardHoverBorder }}">
                                                {{ parse_url($socialHref, PHP_URL_HOST) ?: 'Social' }} ↗
                                            </a>
                                        @endif
                                    @endforeach
                                </div>
                            @endif
                        </div>
                    </div>
                </div>
            </section>
        @endif
    @endforeach

    {{-- Gallery Lightbox --}}
    <div x-show="currentLightbox" x-cloak
        role="dialog" aria-modal="true" aria-label="Gallery photo viewer"
        @click="closeLightbox()"
        class="fixed inset-0 z-50 bg-black/90 backdrop-blur-md flex flex-col items-center justify-between gap-3 p-4 sm:p-6">
        <div class="w-full max-w-5xl flex items-center justify-between gap-3" @click.stop>
            <span class="text-xs font-semibold text-[#f3dfb0]" x-text="galleryItems.length ? ((lightboxIndex + 1) + ' / ' + galleryItems.length) : ''"></span>
            <button type="button" x-ref="lightboxClose" @click="closeLightbox()"
                class="rounded-full border border-[#d4af37]/50 bg-black/75 px-4 py-2 text-xs font-bold text-[#f3dfb0] hover:bg-black cursor-pointer">
                Close ✕
            </button>
        </div>

        <div class="flex-1 min-h-0 w-full flex items-center justify-center" @click.stop>
            <img :src="currentLightbox?.url" :alt="currentLightbox?.alt || ''"
                class="max-h-[70vh] max-w-full rounded-2xl border border-[#d4af37]/40 shadow-2xl object-contain">
        </div>

        <div x-show="galleryItems.length > 1" @click.stop class="w-full max-w-xs flex items-center justify-center gap-3 pb-2">
            <button type="button" @click="prevLightbox()" aria-label="Previous photo"
                class="flex-1 rounded-full border border-[#d4af37]/50 bg-black/75 px-4 py-2.5 text-xs font-bold text-[#f3dfb0] hover:bg-black cursor-pointer">
                ← Prev
            </button>
            <button type="button" @click="nextLightbox()" aria-label="Next photo"
                class="flex-1 rounded-full border border-[#d4af37]/50 bg-black/75 px-4 py-2.5 text-xs font-bold text-[#f3dfb0] hover:bg-black cursor-pointer">
                Next →
            </button>
        </div>
    </div>

    <footer class="py-10 text-center text-xs {{ $mutedClass }}">
        <div class="gold-rule max-w-md mx-auto mb-6"></div>
        <p class="font-display text-base font-semibold {{ $isDark ? 'text-[#f3dfb0]' : 'text-slate-800' }}">{{ $project->business_name }}</p>
        <p class="mt-1">© {{ date('Y') }} · Built strictly from verified business facts.</p>
    </footer>

    <script>
        document.addEventListener('DOMContentLoaded', () => {
            const els = document.querySelectorAll('.reveal');
            if (!('IntersectionObserver' in window)) {
                els.forEach(el => el.classList.add('is-visible'));
                return;
            }
            const obs = new IntersectionObserver((entries) => {
                entries.forEach(e => {
                    if (e.isIntersecting) {
                        e.target.classList.add('is-visible');
                        obs.unobserve(e.target);
                    }
                });
            }, { threshold: 0.08 });
            els.forEach(el => obs.observe(el));
        });
    </script>
</body>
</html>
