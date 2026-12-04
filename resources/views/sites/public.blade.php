@php
    $theme = is_array($theme ?? null) ? $theme : [];
    $preset = in_array($theme['preset'] ?? '', ['luxury', 'classic', 'warm', 'bold', 'modern'], true)
        ? $theme['preset']
        : 'modern';

    $layoutStyle = $theme['layout_style'] ?? match ($preset) {
        'bold' => 'bold_studio',
        'warm' => 'menu_atelier',
        'luxury', 'classic' => 'editorial_split',
        default => 'bento_tech',
    };
    $fontPairing = $theme['font_pairing'] ?? match ($preset) {
        'bold' => 'bold_display',
        'warm' => 'warm_serif',
        'luxury', 'classic' => 'editorial',
        default => 'geometric',
    };

    $normalizeHex = static function (?string $value, string $fallback): string {
        if (! is_string($value)) {
            return $fallback;
        }
        $trimmed = trim($value);
        if (preg_match('/^#([0-9a-fA-F]{3})$/', $trimmed, $m)) {
            $c = $m[1];
            return strtolower('#' . $c[0] . $c[0] . $c[1] . $c[1] . $c[2] . $c[2]);
        }
        return preg_match('/^#[0-9a-fA-F]{6}$/', $trimmed) ? strtolower($trimmed) : $fallback;
    };

    $luminance = static function (string $hex): float {
        $hex = ltrim($hex, '#');
        $channels = [];
        foreach ([0, 2, 4] as $offset) {
            $c = hexdec(substr($hex, $offset, 2)) / 255;
            $channels[] = $c <= 0.03928 ? $c / 12.92 : (($c + 0.055) / 1.055) ** 2.4;
        }
        return 0.2126 * $channels[0] + 0.7152 * $channels[1] + 0.0722 * $channels[2];
    };

    $contrastRatio = static function (string $hexA, string $hexB) use ($luminance): float {
        $lumA = $luminance($hexA);
        $lumB = $luminance($hexB);
        $lighter = max($lumA, $lumB);
        $darker = min($lumA, $lumB);
        return ($lighter + 0.05) / ($darker + 0.05);
    };

    $bestTextOn = static function (string $bgHex) use ($contrastRatio): string {
        return $contrastRatio('#0f172a', $bgHex) >= $contrastRatio('#ffffff', $bgHex)
            ? '#0f172a'
            : '#ffffff';
    };

    $presetDefaults = match ($preset) {
        'luxury' => [
            'primary' => '#141418',
            'accent' => '#d4af37',
            'secondary' => '#a18636',
            'surface' => '#09090b',
            'surface_alt' => '#111116',
            'card' => '#16161d',
            'text' => '#f8fafc',
            'muted' => '#cbd5e1',
        ],
        'warm' => [
            'primary' => '#431407',
            'accent' => '#ea580c',
            'secondary' => '#9a3412',
            'surface' => '#fffbf5',
            'surface_alt' => '#fef3c7',
            'card' => '#ffffff',
            'text' => '#1c1917',
            'muted' => '#57534e',
        ],
        'bold' => [
            'primary' => '#0f172a',
            'accent' => '#ef4444',
            'secondary' => '#1e293b',
            'surface' => '#090d16',
            'surface_alt' => '#111827',
            'card' => '#161e2e',
            'text' => '#f8fafc',
            'muted' => '#cbd5e1',
        ],
        'classic' => [
            'primary' => '#1e293b',
            'accent' => '#2563eb',
            'secondary' => '#334155',
            'surface' => '#ffffff',
            'surface_alt' => '#f8fafc',
            'card' => '#ffffff',
            'text' => '#0f172a',
            'muted' => '#475569',
        ],
        default => [ // modern
            'primary' => '#0f172a',
            'accent' => '#0ea5e9',
            'secondary' => '#1e293b',
            'surface' => '#f8fafc',
            'surface_alt' => '#eff6ff',
            'card' => '#ffffff',
            'text' => '#0f172a',
            'muted' => '#475569',
        ],
    };

    $primaryColor = $normalizeHex($theme['primary_color'] ?? null, $presetDefaults['primary']);
    $accentColor = $normalizeHex($theme['accent_color'] ?? null, $presetDefaults['accent']);
    $secondaryColor = $normalizeHex($theme['secondary_color'] ?? null, $presetDefaults['secondary']);
    $surfaceColor = $normalizeHex($theme['surface_color'] ?? null, $presetDefaults['surface']);
    $surfaceIsDark = $luminance($surfaceColor) < 0.35;
    $isDark = $surfaceIsDark;

    $surfaceAltColor = $normalizeHex($theme['surface_alt_color'] ?? null, $presetDefaults['surface_alt']);
    $cardColor = $normalizeHex($theme['card_color'] ?? null, $presetDefaults['card']);
    $textColor = $normalizeHex($theme['text_color'] ?? null, $presetDefaults['text']);
    $mutedColor = $normalizeHex($theme['muted_color'] ?? null, $presetDefaults['muted']);

    if ($contrastRatio($textColor, $surfaceColor) < 4.5) {
        $textColor = $isDark ? '#f8fafc' : '#0f172a';
    }
    if ($contrastRatio($mutedColor, $surfaceColor) < 4.5) {
        $mutedColor = $isDark ? '#cbd5e1' : '#475569';
    }

    $accentBtnText = $bestTextOn($accentColor);
    $primaryBtnText = $bestTextOn($primaryColor);
    $accentReadable = $contrastRatio($accentColor, $surfaceColor) >= 4.2
        ? $accentColor
        : ($isDark ? '#f8fafc' : $primaryColor);
    $accentCardReadable = $contrastRatio($accentColor, $cardColor) >= 4.2
        ? $accentColor
        : ($luminance($cardColor) < 0.35 ? '#f8fafc' : $primaryColor);

    $googleFontsHref = match ($fontPairing) {
        'geometric' => 'https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&family=Space+Grotesk:wght@500;600;700&display=swap',
        'warm_serif' => 'https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;500;700&family=Fraunces:opsz,wght@9..144,600;9..144,700&display=swap',
        'bold_display' => 'https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700&family=Syne:wght@600;700;800&display=swap',
        'editorial' => 'https://fonts.googleapis.com/css2?family=Cormorant+Garamond:wght@600;700&family=Plus+Jakarta+Sans:wght@400;500;600;700&display=swap',
        default => 'https://fonts.googleapis.com/css2?family=Outfit:wght@500;600;700;800&family=Plus+Jakarta+Sans:wght@400;500;600;700&display=swap',
    };

    $fontDisplayStack = match ($fontPairing) {
        'geometric' => "'Space Grotesk', system-ui, sans-serif",
        'warm_serif' => "'Fraunces', Georgia, serif",
        'bold_display' => "'Syne', system-ui, sans-serif",
        'editorial' => "'Cormorant Garamond', Georgia, serif",
        default => "'Outfit', system-ui, sans-serif",
    };
    $fontBodyStack = match ($fontPairing) {
        'geometric' => "'Inter', system-ui, sans-serif",
        'warm_serif' => "'DM Sans', system-ui, sans-serif",
        default => "'Plus Jakarta Sans', system-ui, sans-serif",
    };

    $hero = $sections->get('hero');
    $about = $sections->get('about');
    $services = $sections->get('services');
    $gallery = $sections->get('gallery');
    $contact = $sections->get('contact');

    $galleryPhotoIds = $gallery?->content['photo_ids'] ?? [];
    $galleryPhotos = collect($galleryPhotoIds)->map(fn ($id) => $photosById->get((int) $id))->filter()->values();
    if ($galleryPhotos->isEmpty()) {
        $galleryPhotos = $photosById->values();
    }

    $heroContent = $hero?->content ?? [];
    $coverPhoto = ! empty($heroContent['cover_photo_id']) ? $photosById->get((int) $heroContent['cover_photo_id']) : null;
    if (! $coverPhoto && $galleryPhotos->isNotEmpty()) {
        $coverPhoto = $galleryPhotos->first();
    }

    $hasAboutSection = $about && (! empty($about->content['story']) || ! empty($about->content['highlights']));
    $hasServicesSection = $services && ! empty($services->content['items']);
    $hasGallerySection = $galleryPhotos->count() >= 2;
    $hasContactSection = (bool) $contact;

    $galleryLightboxData = $galleryPhotos->map(fn ($p) => [
        'url' => route('assets.show', $p),
        'alt' => $p->caption ?: $project->business_name,
    ])->values();

    $words = preg_split('/\s+/u', trim((string) ($project->business_name ?: 'B')), -1, PREG_SPLIT_NO_EMPTY) ?: ['B'];
    $initials = mb_strtoupper(mb_substr($words[0], 0, 1) . (isset($words[1]) ? mb_substr($words[1], 0, 1) : ''));

    $safeUrl = static function (?string $url): ?string {
        if (! is_string($url)) {
            return null;
        }
        $trimmed = trim($url);
        if ($trimmed === '') {
            return null;
        }
        $scheme = strtolower((string) parse_url($trimmed, PHP_URL_SCHEME));
        return in_array($scheme, ['http', 'https'], true) ? $trimmed : null;
    };

    $faviconSvg = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 64 64">'
        . '<rect width="64" height="64" rx="16" fill="' . $primaryColor . '"/>'
        . '<rect x="4" y="4" width="56" height="56" rx="12" fill="none" stroke="' . $accentColor . '" stroke-width="2.5"/>'
        . '<text x="32" y="40" text-anchor="middle" font-family="sans-serif" font-weight="700" font-size="' . (mb_strlen($initials) > 1 ? '22' : '28') . '" fill="' . $primaryBtnText . '">'
        . htmlspecialchars($initials, ENT_QUOTES, 'UTF-8')
        . '</text></svg>';
    $faviconDataUri = 'data:image/svg+xml;utf8,' . rawurlencode($faviconSvg);

    $schema = array_filter([
        '@context' => 'https://schema.org',
        '@type' => 'LocalBusiness',
        'name' => $project->business_name,
        'description' => $hero?->content['subheadline'] ?? null,
        'telephone' => $contact?->content['phone'] ?? null,
        'email' => $contact?->content['email'] ?? null,
        'url' => $safeUrl($contact?->content['website'] ?? null),
        'address' => array_filter([
            '@type' => 'PostalAddress',
            'streetAddress' => $contact?->content['address'] ?? null,
            'addressLocality' => $contact?->content['city'] ?? $project->city,
        ]),
    ]);

    $ccGlobal = $contact?->content ?? [];
    $heroCity = $ccGlobal['city'] ?? $project->city;
    $heroHours = $ccGlobal['hours'] ?? null;
    $ogDescription = $heroContent['subheadline'] ?? trim($project->business_name . ($heroCity ? ' — ' . $heroCity : ''));
    $ogImage = $coverPhoto ? route('assets.show', $coverPhoto) : null;

    $cardRadius = match ($layoutStyle) {
        'menu_atelier' => 'rounded-3xl',
        'bold_studio' => 'rounded-xl',
        default => 'rounded-2xl',
    };
    $btnRadius = match ($layoutStyle) {
        'menu_atelier', 'bento_tech' => 'rounded-full',
        'bold_studio' => 'rounded-xl',
        default => 'rounded-xl',
    };
    $servicesJsonList = collect($services?->content['items'] ?? [])
        ->map(fn ($item, $idx) => [
            'idx' => $idx,
            'name' => (string) ($item['name'] ?? ''),
            'price' => (string) ($item['price'] ?? ''),
            'haystack' => strtolower(trim(((string) ($item['name'] ?? '')) . ' ' . ((string) ($item['price'] ?? '')))),
        ])
        ->values();
@endphp
<!DOCTYPE html>
<html lang="en" class="scroll-smooth">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="theme-color" content="{{ $surfaceColor }}">
    <link rel="icon" type="image/svg+xml" href="{{ $faviconDataUri }}">
    <title>{{ $project->business_name }}</title>
    <meta name="description" content="{{ $ogDescription }}">

    <meta property="og:type" content="website">
    <meta property="og:title" content="{{ $project->business_name }}">
    <meta property="og:description" content="{{ $ogDescription }}">
    @if ($ogImage)
        <meta property="og:image" content="{{ $ogImage }}">
    @endif

    <script type="application/ld+json">{!! json_encode($schema, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE) !!}</script>

    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="{{ $googleFontsHref }}" rel="stylesheet">
    @include('partials.tailwind-config')
    <script src="https://cdn.tailwindcss.com"></script>
    <script defer src="https://cdn.jsdelivr.net/npm/alpinejs@3.x.x/dist/cdn.min.js"></script>
    <style>
        :root {
            color-scheme: {{ $isDark ? 'dark' : 'light' }};
            --brand-primary: {{ $primaryColor }};
            --brand-secondary: {{ $secondaryColor }};
            --brand-accent: {{ $accentColor }};
            --surface-bg: {{ $surfaceColor }};
            --surface-alt: {{ $surfaceAltColor }};
            --card-bg: {{ $cardColor }};
            --text-ink: {{ $textColor }};
            --muted-ink: {{ $mutedColor }};
            --accent-ink: {{ $accentBtnText }};
            --primary-ink: {{ $primaryBtnText }};
            --accent-readable: {{ $accentReadable }};
            --accent-card-readable: {{ $accentCardReadable }};
            --tint-surface: color-mix(in oklab, var(--brand-accent) 10%, var(--surface-bg));
            --border-ink: color-mix(in oklab, var(--text-ink) 12%, transparent);
            --border-accent: color-mix(in oklab, var(--brand-accent) 36%, transparent);
            --nav-bg: color-mix(in oklab, var(--surface-bg) 90%, transparent);
            --font-display: {!! $fontDisplayStack !!};
            --font-body: {!! $fontBodyStack !!};
        }

        body {
            background-color: var(--surface-bg);
            color: var(--text-ink);
            font-family: var(--font-body);
            line-height: 1.65;
        }

        ::selection {
            background-color: var(--brand-accent);
            color: var(--accent-ink);
        }

        a:focus-visible,
        button:focus-visible,
        input:focus-visible {
            outline: 2px solid var(--brand-accent);
            outline-offset: 2px;
        }

        .font-display {
            font-family: var(--font-display);
        }

        .hero-title {
            font-family: var(--font-display);
            font-size: clamp(2.5rem, 1.4rem + 3.8vw, 4.75rem);
            line-height: 1.05;
            letter-spacing: -0.025em;
            text-wrap: balance;
        }

        .section-title {
            font-family: var(--font-display);
            font-size: clamp(1.9rem, 1.2rem + 2.2vw, 3rem);
            line-height: 1.12;
            letter-spacing: -0.02em;
            text-wrap: balance;
        }

        .site-nav {
            background-color: var(--nav-bg);
            border-bottom: 1px solid var(--border-ink);
        }

        .surface-alt {
            background-color: var(--surface-alt);
            border-color: var(--border-ink);
        }

        .surface-card {
            background-color: var(--card-bg);
            border: 1px solid var(--border-ink);
            color: var(--text-ink);
            transition: border-color 180ms ease, transform 200ms ease, box-shadow 200ms ease;
        }

        .surface-card:hover {
            border-color: var(--border-accent);
            box-shadow: 0 18px 40px -18px color-mix(in oklab, var(--brand-primary) 22%, transparent);
        }

        .ink-muted {
            color: var(--muted-ink);
        }

        .accent-label {
            color: var(--accent-readable);
        }

        .accent-card-label {
            color: var(--accent-card-readable);
        }

        .accent-btn {
            background-color: var(--brand-accent);
            color: var(--accent-ink);
        }

        @supports (color: contrast-color(red)) {
            .accent-btn {
                color: contrast-color(var(--brand-accent));
            }
        }

        .primary-panel {
            background: linear-gradient(145deg, var(--brand-primary) 0%, color-mix(in oklab, var(--brand-primary) 82%, var(--brand-accent)) 100%);
            color: var(--primary-ink);
        }

        .subgrid-card {
            display: grid;
            grid-template-rows: auto 1fr auto;
            gap: 1rem;
        }

        @supports (grid-template-rows: subgrid) {
            .subgrid-cards {
                grid-auto-rows: auto;
            }
            .subgrid-card {
                grid-row: span 3;
                grid-template-rows: subgrid;
            }
        }

        .reveal {
            opacity: 1;
            transform: none;
        }

        @media (prefers-reduced-motion: no-preference) {
            .reveal-ready .reveal {
                opacity: 0;
                transform: translateY(14px);
                transition: opacity 550ms cubic-bezier(0.22, 1, 0.36, 1), transform 550ms cubic-bezier(0.22, 1, 0.36, 1);
            }
            .reveal-ready .reveal.is-visible {
                opacity: 1;
                transform: translateY(0);
            }
        }

        [x-cloak] {
            display: none !important;
        }
    </style>
</head>
<body class="antialiased"
    data-preset="{{ $preset }}"
    data-layout="{{ $layoutStyle }}"
    x-data="{
        galleryItems: @js($galleryLightboxData),
        lightboxIndex: null,
        mobileMenu: false,
        copied: false,
        filterText: '',
        get currentLightbox() {
            return this.lightboxIndex === null ? null : (this.galleryItems[this.lightboxIndex] ?? null);
        },
        openLightbox(idx) {
            this.lightboxIndex = idx;
            this.$nextTick(() => this.$refs.lightboxClose?.focus());
        },
        closeLightbox() {
            this.lightboxIndex = null;
        },
        prevLightbox() {
            if (!this.galleryItems.length) return;
            this.lightboxIndex = (this.lightboxIndex - 1 + this.galleryItems.length) % this.galleryItems.length;
        },
        nextLightbox() {
            if (!this.galleryItems.length) return;
            this.lightboxIndex = (this.lightboxIndex + 1) % this.galleryItems.length;
        },
        openMobileMenu() {
            this.mobileMenu = true;
            this.$nextTick(() => {
                const drawer = this.$refs.mobileDrawer;
                const first = drawer?.querySelector('a, button');
                first?.focus();
            });
        },
        closeMobileMenu(restoreFocus = false) {
            this.mobileMenu = false;
            if (restoreFocus) {
                this.$nextTick(() => this.$refs.mobileMenuButton?.focus());
            }
        },
        trapMenuFocus(e) {
            const drawer = this.$refs.mobileDrawer;
            if (!drawer) return;
            const focusables = Array.from(drawer.querySelectorAll('a[href], button:not([disabled])'));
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
        <div class="primary-panel text-xs font-semibold py-2 px-4 text-center flex flex-wrap items-center justify-center gap-4 border-b"
            style="border-color: var(--border-accent);">
            <span>Live Preview · Status: {{ str_replace('_', ' ', ucfirst($project->status)) }}</span>
            <a href="{{ route('projects.editor', $project) }}" class="underline font-bold rounded px-1.5 py-0.5">← Return to Studio Editor</a>
        </div>
    @endif

    {{-- Modern Sticky Navigation --}}
    <header class="sticky top-0 z-30 site-nav">
        <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 min-h-18 py-3 flex items-center justify-between gap-4">
            <a href="#" class="wordmark inline-flex items-center gap-3 min-w-0" aria-label="{{ $project->business_name }}">
                <svg class="h-9 w-9 shrink-0" viewBox="0 0 48 48" role="img" aria-hidden="true" xmlns="http://www.w3.org/2000/svg">
                    <rect x="2" y="2" width="44" height="44" rx="12" fill="{{ $primaryColor }}"/>
                    <rect x="5" y="5" width="38" height="38" rx="9" fill="none" stroke="{{ $accentColor }}" stroke-width="1.5"/>
                    <text x="24" y="30" text-anchor="middle" fill="{{ $primaryBtnText }}"
                        style="font-family: var(--font-display); font-weight: 700; font-size: {{ mb_strlen($initials) > 1 ? '15px' : '19px' }}; letter-spacing: 0.06em;">{{ $initials }}</text>
                </svg>
                <span class="truncate font-display text-lg sm:text-xl font-bold tracking-tight" style="color: var(--text-ink);">
                    {{ $project->business_name }}
                </span>
            </a>

            <nav aria-label="Primary navigation" class="hidden md:flex items-center gap-1 text-xs font-semibold ink-muted">
                @if ($hasAboutSection)
                    <a href="#about" class="rounded-lg px-3 py-1.5 transition hover:opacity-80" style="color: inherit;">About</a>
                @endif
                @if ($hasServicesSection)
                    <a href="#services" class="rounded-lg px-3 py-1.5 transition hover:opacity-80" style="color: inherit;">Offerings</a>
                @endif
                @if ($hasGallerySection)
                    <a href="#gallery" class="rounded-lg px-3 py-1.5 transition hover:opacity-80" style="color: inherit;">Gallery</a>
                @endif
                @if ($hasContactSection)
                    <a href="#contact" class="rounded-lg px-3 py-1.5 transition hover:opacity-80" style="color: inherit;">Contact</a>
                @endif
            </nav>

            <div class="flex items-center gap-2">
                @if ($hasContactSection && !empty($ccGlobal['phone']))
                    <a href="tel:{{ preg_replace('/[^+\d]/', '', $ccGlobal['phone']) }}"
                        class="hidden sm:inline-flex items-center gap-2 accent-btn {{ $btnRadius }} px-5 py-2 text-xs font-bold shadow-sm transition hover:opacity-90">
                        <span>{{ $ccGlobal['phone'] }}</span>
                    </a>
                @elseif ($hasContactSection)
                    <a href="#contact"
                        class="hidden sm:inline-flex items-center gap-1.5 accent-btn {{ $btnRadius }} px-5 py-2 text-xs font-bold shadow-sm transition hover:opacity-90">
                        <span>Get in Touch</span>
                        <span aria-hidden="true">→</span>
                    </a>
                @endif

                <button type="button" x-ref="mobileMenuButton"
                    @click="mobileMenu ? closeMobileMenu(false) : openMobileMenu()"
                    aria-label="Toggle Menu"
                    :aria-expanded="mobileMenu.toString()"
                    aria-controls="mobile-menu-drawer"
                    class="md:hidden rounded-xl border px-3 py-1.5 text-xs font-semibold cursor-pointer"
                    style="border-color: var(--border-ink); background-color: var(--card-bg); color: var(--text-ink);">
                    <span x-text="mobileMenu ? '✕' : '☰'"></span>
                </button>
            </div>
        </div>

        {{-- Mobile Focus-Trapping Drawer --}}
        <div id="mobile-menu-drawer" x-ref="mobileDrawer" x-show="mobileMenu" x-cloak
            role="dialog" aria-modal="true" aria-label="Site navigation"
            @keydown.tab="trapMenuFocus($event)"
            class="md:hidden border-t px-4 py-4 space-y-2 text-sm font-semibold"
            style="border-color: var(--border-ink); background-color: var(--surface-bg); color: var(--text-ink);">
            <div class="flex items-center justify-between pb-2 border-b" style="border-color: var(--border-ink);">
                <span class="text-xs font-bold uppercase tracking-wider ink-muted">Menu</span>
                <button type="button" @click="closeMobileMenu(true)" aria-label="Close navigation menu"
                    class="rounded-lg border px-2.5 py-1 text-xs font-bold cursor-pointer"
                    style="border-color: var(--border-ink);">Close ✕</button>
            </div>
            @if ($hasAboutSection)
                <a href="#about" @click="closeMobileMenu(false)" class="block rounded-xl px-3 py-2">About</a>
            @endif
            @if ($hasServicesSection)
                <a href="#services" @click="closeMobileMenu(false)" class="block rounded-xl px-3 py-2">Offerings</a>
            @endif
            @if ($hasGallerySection)
                <a href="#gallery" @click="closeMobileMenu(false)" class="block rounded-xl px-3 py-2">Gallery</a>
            @endif
            @if ($hasContactSection)
                <a href="#contact" @click="closeMobileMenu(false)" class="block rounded-xl px-3 py-2">Contact</a>
            @endif
        </div>
    </header>

    <main>
        @foreach ($sections as $section)
            {{-- HERO SECTION --}}
            @if ($section->section_key === 'hero')
                @php
                    $hc = $section->content ?? [];
                    $heroSubheadline = trim((string) ($hc['subheadline'] ?? ''));
                    $heroBadge = trim((string) ($hc['badge'] ?? ''));
                @endphp
                <section class="relative overflow-hidden py-14 sm:py-24 border-b"
                    style="background: radial-gradient(ellipse 60% 50% at 85% 15%, color-mix(in oklab, var(--brand-accent) 14%, transparent), transparent 70%), var(--surface-bg); border-color: var(--border-ink);">
                    <div class="pointer-events-none absolute inset-0 opacity-[0.05]"
                        style="background-image: radial-gradient(var(--text-ink) 1px, transparent 1px); background-size: 26px 26px;" aria-hidden="true"></div>

                    <div class="relative max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 grid grid-cols-1 lg:grid-cols-12 gap-10 lg:gap-14 items-center">
                        <div class="lg:col-span-7 space-y-6">
                            @if ($heroBadge !== '' || $heroCity)
                                <div class="inline-flex items-center gap-2 rounded-full border px-3.5 py-1.5 text-xs font-semibold tracking-wide"
                                    style="background-color: var(--tint-surface); border-color: var(--border-accent); color: var(--accent-readable);">
                                    <span class="h-2 w-2 rounded-full" style="background-color: var(--brand-accent);"></span>
                                    <span>{{ $heroBadge ?: $heroCity }}</span>
                                </div>
                            @endif

                            <h1 class="hero-title font-bold" style="color: var(--text-ink);">
                                {{ $hc['headline'] ?: $project->business_name }}
                            </h1>

                            @if ($heroSubheadline !== '')
                                <p class="text-base sm:text-xl ink-muted max-w-2xl leading-relaxed" style="text-wrap: pretty;">
                                    {{ $heroSubheadline }}
                                </p>
                            @endif

                            <div class="pt-2 flex flex-wrap items-center gap-3.5">
                                @if (!empty($hc['cta_text']))
                                    <a href="{{ $hc['cta_target'] ?? '#contact' }}"
                                        class="inline-flex items-center gap-2 accent-btn {{ $btnRadius }} px-7 py-3.5 text-sm font-bold shadow-md transition hover:-translate-y-0.5 hover:opacity-95">
                                        <span>{{ $hc['cta_text'] }}</span>
                                        <span aria-hidden="true">→</span>
                                    </a>
                                @endif
                                @if ($hasServicesSection)
                                    <a href="#services"
                                        class="{{ $btnRadius }} border px-6 py-3.5 text-sm font-semibold transition hover:-translate-y-0.5"
                                        style="background-color: var(--card-bg); border-color: var(--border-ink); color: var(--text-ink);">
                                        {{ $layoutStyle === 'menu_atelier' ? 'Explore Menu' : ($layoutStyle === 'catalog_grid' ? 'Browse Catalog' : 'Explore Offerings') }}
                                    </a>
                                @endif
                            </div>

                            @if ($heroCity || $heroHours)
                                <div class="pt-5 flex flex-wrap items-center gap-x-6 gap-y-2 text-xs font-medium ink-muted border-t" style="border-color: var(--border-ink);">
                                    @if ($heroCity)
                                        <span class="inline-flex items-center gap-2">
                                            <svg class="h-4 w-4 shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true" style="color: var(--accent-readable);">
                                                <path stroke-linecap="round" stroke-linejoin="round" d="M12 21s-6-5.2-6-10a6 6 0 1112 0c0 4.8-6 10-6 10z"/><circle cx="12" cy="11" r="2.2"/>
                                            </svg>
                                            <span>{{ $heroCity }}</span>
                                        </span>
                                    @endif
                                    @if ($heroHours)
                                        <span class="inline-flex items-center gap-2">
                                            <svg class="h-4 w-4 shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true" style="color: var(--accent-readable);">
                                                <circle cx="12" cy="12" r="9"/><path stroke-linecap="round" stroke-linejoin="round" d="M12 7v5l3 2"/>
                                            </svg>
                                            <span>{{ $heroHours }}</span>
                                        </span>
                                    @endif
                                </div>
                            @endif
                        </div>

                        <div class="lg:col-span-5">
                            @if ($coverPhoto)
                                <button type="button" @click="openLightbox(0)"
                                    aria-label="Inspect featured photograph"
                                    class="group relative block w-full overflow-hidden rounded-3xl shadow-2xl border cursor-pointer"
                                    style="border-color: var(--border-ink); background-color: var(--card-bg);">
                                    <img src="{{ route('assets.show', $coverPhoto) }}" alt="{{ $project->business_name }}" fetchpriority="high"
                                        class="w-full aspect-[4/3] sm:aspect-[5/4] object-cover transition-transform duration-500 group-hover:scale-[1.03]">
                                    @if ($heroCity)
                                        <div class="absolute bottom-3 left-3 rounded-full px-3.5 py-1.5 text-xs font-semibold shadow-md"
                                            style="background-color: var(--brand-primary); color: var(--primary-ink);">
                                            {{ $project->business_name }} · {{ $heroCity }}
                                        </div>
                                    @endif
                                </button>
                            @else
                                @include('sites.partials.empty-hero-plate', [
                                    'project' => $project,
                                    'initials' => $initials,
                                    'heroCity' => $heroCity,
                                    'accentColor' => $accentColor,
                                    'services' => $services,
                                    'about' => $about,
                                    'ccGlobal' => $ccGlobal,
                                ])
                            @endif
                        </div>
                    </div>
                </section>

            {{-- ABOUT & HIGHLIGHTS --}}
            @elseif ($section->section_key === 'about' && $hasAboutSection)
                @php $ac = $section->content ?? []; @endphp
                <section id="about" class="reveal py-16 sm:py-24 border-b" style="border-color: var(--border-ink);">
                    <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 grid grid-cols-1 lg:grid-cols-12 gap-10 items-start">
                        <div class="{{ !empty($ac['highlights']) ? 'lg:col-span-5' : 'lg:col-span-12 max-w-3xl' }} space-y-4">
                            <span class="inline-flex items-center rounded-full border px-3 py-1 text-[11px] font-bold uppercase tracking-wider"
                                style="background-color: var(--tint-surface); border-color: var(--border-accent); color: var(--accent-readable);">
                                Overview
                            </span>
                            <h2 class="section-title font-bold">{{ $ac['heading'] ?: 'About ' . $project->business_name }}</h2>
                            @if (!empty($ac['story']))
                                <p class="text-base sm:text-lg ink-muted leading-relaxed" style="text-wrap: pretty; overflow-wrap: break-word;">
                                    {{ $ac['story'] }}
                                </p>
                            @endif
                        </div>

                        @if (!empty($ac['highlights']))
                            <div class="lg:col-span-7 grid grid-cols-1 sm:grid-cols-2 gap-4">
                                @foreach ($ac['highlights'] as $idx => $highlight)
                                    <div class="surface-card {{ $cardRadius }} p-5 flex items-start gap-3.5 shadow-sm {{ $layoutStyle === 'bold_studio' ? 'border-l-4' : '' }}"
                                        @if ($layoutStyle === 'bold_studio') style="border-left-color: var(--brand-accent);" @endif>
                                        <span class="h-8 w-8 shrink-0 rounded-xl accent-btn text-xs font-bold flex items-center justify-center tabular-nums">
                                            {{ str_pad((string) ($idx + 1), 2, '0', STR_PAD_LEFT) }}
                                        </span>
                                        <p class="text-sm font-medium leading-relaxed">{{ $highlight }}</p>
                                    </div>
                                @endforeach
                            </div>
                        @endif
                    </div>
                </section>

            {{-- OFFERINGS / CATALOG / MENU (Verified Names + Verified Prices, Optional Live Filter) --}}
            @elseif ($section->section_key === 'services' && $hasServicesSection)
                @php
                    $sc = $section->content ?? [];
                    $itemCount = count($sc['items'] ?? []);
                    $gridColsClass = match ($layoutStyle) {
                        'menu_atelier', 'bold_studio', 'editorial_split' => 'grid-cols-1 md:grid-cols-2 gap-5',
                        default => 'grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-5 subgrid-cards',
                    };
                @endphp
                <section id="services" class="reveal py-16 sm:py-24 surface-alt border-b">
                    <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 space-y-10">
                        <div class="flex flex-col md:flex-row md:items-end justify-between gap-6">
                            <div class="space-y-3">
                                <span class="inline-flex items-center rounded-full border px-3 py-1 text-[11px] font-bold uppercase tracking-wider"
                                    style="background-color: var(--card-bg); border-color: var(--border-accent); color: var(--accent-readable);">
                                    {{ $layoutStyle === 'menu_atelier' ? 'Menu & Rates' : ($layoutStyle === 'catalog_grid' ? 'Catalog & Pricing' : 'Services & Pricing') }}
                                </span>
                                <h2 class="section-title font-bold">{{ $sc['heading'] ?: 'Offerings' }}</h2>
                                @if (!empty($sc['subtitle']))
                                    <p class="text-sm sm:text-base ink-muted max-w-xl">{{ $sc['subtitle'] }}</p>
                                @endif
                            </div>

                            @if ($itemCount >= 4)
                                <search class="w-full md:w-72">
                                    <label for="services-filter" class="sr-only">Filter offerings</label>
                                    <div class="relative">
                                        <input id="services-filter" type="search" x-model.trim="filterText"
                                            placeholder="Filter items..."
                                            class="w-full rounded-xl border px-4 py-2.5 text-sm shadow-sm"
                                            style="background-color: var(--card-bg); border-color: var(--border-ink); color: var(--text-ink);">
                                    </div>
                                </search>
                            @endif
                        </div>

                        <div class="grid {{ $gridColsClass }}">
                            @foreach ($servicesJsonList as $item)
                                <div x-show="filterText === '' || @js($item['haystack']).includes(filterText.toLowerCase())"
                                    class="group surface-card {{ $cardRadius }} p-6 shadow-sm hover:-translate-y-0.5 {{ in_array($layoutStyle, ['bento_tech', 'catalog_grid'], true) ? 'subgrid-card' : 'flex flex-col justify-between gap-4' }} {{ $layoutStyle === 'bold_studio' ? 'border-l-4' : '' }}"
                                    @if ($layoutStyle === 'bold_studio') style="border-left-color: var(--brand-accent);" @endif>
                                    <div class="flex items-start justify-between gap-3">
                                        <div class="space-y-1.5 min-w-0">
                                            <span class="inline-flex items-center rounded-md px-2 py-0.5 text-[11px] font-bold tabular-nums"
                                                style="background-color: var(--tint-surface); color: var(--accent-card-readable);">
                                                {{ str_pad((string) ($item['idx'] + 1), 2, '0', STR_PAD_LEFT) }}
                                            </span>
                                            <h3 class="font-display text-xl font-bold leading-snug">{{ $item['name'] }}</h3>
                                        </div>

                                        @if ($item['price'] !== '')
                                            <span class="shrink-0 rounded-full px-3.5 py-1.5 text-xs font-bold accent-btn shadow-sm tabular-nums">
                                                {{ $item['price'] }}
                                            </span>
                                        @endif
                                    </div>

                                    @if (in_array($layoutStyle, ['bento_tech', 'catalog_grid'], true))
                                        <div></div>
                                    @endif

                                    <div class="pt-3 border-t flex items-center justify-between text-xs font-semibold ink-muted" style="border-color: var(--border-ink);">
                                        <span>Verified Offering</span>
                                        <a href="#contact" class="accent-card-label group-hover:translate-x-0.5 transition-transform">Inquire →</a>
                                    </div>
                                </div>
                            @endforeach
                        </div>
                    </div>
                </section>

            {{-- BENTO VISUAL GALLERY (When 2+ uploaded photos exist) --}}
            @elseif ($section->section_key === 'gallery' && $hasGallerySection)
                @php $gc = $section->content ?? []; @endphp
                <section id="gallery" class="reveal py-16 sm:py-24 border-b" style="border-color: var(--border-ink);">
                    <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 space-y-10">
                        <div class="flex flex-col sm:flex-row sm:items-end justify-between gap-4">
                            <div class="space-y-2">
                                <span class="inline-flex items-center rounded-full border px-3 py-1 text-[11px] font-bold uppercase tracking-wider"
                                    style="background-color: var(--tint-surface); border-color: var(--border-accent); color: var(--accent-readable);">
                                    Visual Showcase
                                </span>
                                <h2 class="section-title font-bold">{{ $gc['heading'] ?: 'Gallery' }}</h2>
                            </div>
                            @if (!empty($gc['subtitle']))
                                <p class="text-sm ink-muted max-w-md">{{ $gc['subtitle'] }}</p>
                            @endif
                        </div>

                        <div class="grid grid-cols-1 md:grid-cols-12 gap-5">
                            @foreach ($galleryPhotos as $idx => $photo)
                                @php
                                    $photoUrl = route('assets.show', $photo);
                                    $span = ($idx % 4 === 0 || $idx % 4 === 3) ? 'md:col-span-7' : 'md:col-span-5';
                                    $ratio = ($idx % 4 === 0 || $idx % 4 === 3) ? 'aspect-[16/10]' : 'aspect-[4/3]';
                                @endphp
                                <button type="button" @click="openLightbox({{ $idx }})"
                                    aria-label="View photo {{ $idx + 1 }} of {{ $galleryPhotos->count() }}"
                                    class="{{ $span }} group relative overflow-hidden {{ $cardRadius }} surface-card shadow-md cursor-pointer">
                                    <img src="{{ $photoUrl }}" alt="{{ $photo->caption ?: $project->business_name }}" loading="lazy"
                                        class="w-full {{ $ratio }} object-cover transition-transform duration-500 group-hover:scale-[1.03]">
                                    <span class="absolute bottom-3 right-3 rounded-full px-3 py-1 text-[11px] font-semibold opacity-0 group-hover:opacity-100 transition shadow"
                                        style="background-color: var(--brand-primary); color: var(--primary-ink);">
                                        Expand ↗
                                    </span>
                                </button>
                            @endforeach
                        </div>
                    </div>
                </section>

            {{-- CONTACT SPLIT HUB --}}
            @elseif ($section->section_key === 'contact')
                @php
                    $cc = $section->content ?? [];
                    $websiteHref = $safeUrl($cc['website'] ?? null);
                    $mapsHref = $safeUrl($cc['google_business_url'] ?? null);
                    $hasLocation = !empty($cc['address']) || !empty($cc['city']);
                @endphp
                <section id="contact" class="reveal py-16 sm:py-24">
                    <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8">
                        <div class="rounded-3xl overflow-hidden shadow-2xl border grid grid-cols-1 lg:grid-cols-12 surface-card">
                            <div class="lg:col-span-7 p-8 sm:p-12 space-y-8">
                                <div class="space-y-3">
                                    <span class="inline-flex items-center rounded-full border px-3 py-1 text-[11px] font-bold uppercase tracking-wider"
                                        style="background-color: var(--tint-surface); border-color: var(--border-accent); color: var(--accent-card-readable);">
                                        Connect &amp; Visit
                                    </span>
                                    <h2 class="section-title font-bold">{{ $cc['heading'] ?: 'Visit or Contact Us' }}</h2>
                                </div>

                                <div class="grid grid-cols-1 sm:grid-cols-2 gap-4 text-sm">
                                    @if (!empty($cc['phone']))
                                        <div class="rounded-2xl border p-4 space-y-1.5" style="background-color: var(--surface-bg); border-color: var(--border-ink);">
                                            <p class="text-[11px] font-bold uppercase tracking-wider ink-muted">Phone</p>
                                            <div class="flex items-center justify-between gap-2 flex-wrap">
                                                <a href="tel:{{ preg_replace('/[^+\d]/', '', $cc['phone']) }}" class="text-base font-bold hover:underline">
                                                    {{ $cc['phone'] }}
                                                </a>
                                                <button type="button" @click="navigator.clipboard?.writeText(@js($cc['phone'])); copied = true; setTimeout(() => copied = false, 1800)"
                                                    class="rounded-lg border px-2.5 py-1 text-[11px] font-semibold ink-muted cursor-pointer"
                                                    style="border-color: var(--border-ink);">
                                                    <span x-text="copied ? 'Copied ✓' : 'Copy'"></span>
                                                </button>
                                            </div>
                                        </div>
                                    @endif

                                    @if (!empty($cc['email']))
                                        <div class="rounded-2xl border p-4 space-y-1.5" style="background-color: var(--surface-bg); border-color: var(--border-ink);">
                                            <p class="text-[11px] font-bold uppercase tracking-wider ink-muted">Email</p>
                                            <a href="mailto:{{ $cc['email'] }}" class="inline-block text-base font-bold hover:underline break-all">
                                                {{ $cc['email'] }}
                                            </a>
                                        </div>
                                    @endif

                                    @if ($hasLocation)
                                        <div class="rounded-2xl border p-4 space-y-1.5" style="background-color: var(--surface-bg); border-color: var(--border-ink);">
                                            <p class="text-[11px] font-bold uppercase tracking-wider ink-muted">Location</p>
                                            <p class="text-sm font-semibold leading-relaxed">{{ trim(($cc['address'] ?? '') . (!empty($cc['address']) && !empty($cc['city']) ? ', ' : '') . ($cc['city'] ?? '')) }}</p>
                                        </div>
                                    @endif

                                    @if (!empty($cc['hours']))
                                        <div class="rounded-2xl border p-4 space-y-1.5" style="background-color: var(--surface-bg); border-color: var(--border-ink);">
                                            <p class="text-[11px] font-bold uppercase tracking-wider ink-muted">Hours</p>
                                            <p class="text-sm font-semibold leading-relaxed">{{ $cc['hours'] }}</p>
                                        </div>
                                    @endif
                                </div>
                            </div>

                            <div class="lg:col-span-5 primary-panel p-8 sm:p-12 flex flex-col justify-between gap-6">
                                <div class="space-y-2">
                                    <p class="text-xs font-bold uppercase tracking-widest opacity-80">Direct Actions</p>
                                    <p class="font-display text-2xl font-bold">{{ $project->business_name }}</p>
                                    @if ($heroCity)
                                        <p class="text-sm opacity-80">{{ $heroCity }}</p>
                                    @endif
                                </div>

                                <div class="space-y-3">
                                    @if (!empty($cc['phone']))
                                        <a href="tel:{{ preg_replace('/[^+\d]/', '', $cc['phone']) }}"
                                            class="w-full inline-flex items-center justify-center gap-2 {{ $btnRadius }} px-5 py-3.5 text-sm font-bold shadow-md transition hover:opacity-95 accent-btn">
                                            <span>Call {{ $cc['phone'] }}</span>
                                        </a>
                                    @endif

                                    @if (!empty($cc['email']))
                                        <a href="mailto:{{ $cc['email'] }}"
                                            class="w-full inline-flex items-center justify-center {{ $btnRadius }} border border-white/25 bg-white/10 px-5 py-3 text-xs font-bold hover:bg-white/15 transition">
                                            Send an Email
                                        </a>
                                    @endif

                                    @if ($mapsHref)
                                        <a href="{{ $mapsHref }}" target="_blank" rel="noopener noreferrer"
                                            class="w-full inline-flex items-center justify-center {{ $btnRadius }} border border-white/25 bg-white/10 px-5 py-3 text-xs font-bold hover:bg-white/15 transition">
                                            Directions on Google Maps ↗
                                        </a>
                                    @endif

                                    @if ($websiteHref || !empty($cc['social_links']))
                                        <div class="pt-3 border-t border-white/15 flex flex-wrap gap-2">
                                            @if ($websiteHref)
                                                <a href="{{ $websiteHref }}" target="_blank" rel="noopener noreferrer"
                                                    class="rounded-lg border border-white/25 px-3 py-1.5 text-xs font-semibold hover:bg-white/10">Official Website ↗</a>
                                            @endif
                                            @foreach ($cc['social_links'] ?? [] as $social)
                                                @if ($socialHref = $safeUrl($social))
                                                    <a href="{{ $socialHref }}" target="_blank" rel="noopener noreferrer"
                                                        class="rounded-lg border border-white/25 px-3 py-1.5 text-xs font-semibold hover:bg-white/10">
                                                        {{ parse_url($socialHref, PHP_URL_HOST) ?: 'Social' }} ↗
                                                    </a>
                                                @endif
                                            @endforeach
                                        </div>
                                    @endif
                                </div>
                            </div>
                        </div>
                    </div>
                </section>
            @endif
        @endforeach
    </main>

    {{-- Accessible Gallery Lightbox --}}
    <div x-show="currentLightbox" x-cloak
        role="dialog" aria-modal="true" aria-label="Gallery photo viewer"
        @click="closeLightbox()"
        class="fixed inset-0 z-50 bg-black/90 flex flex-col items-center justify-between gap-3 p-4 sm:p-8">
        <div class="w-full max-w-5xl flex items-center justify-between gap-3" @click.stop>
            <span class="text-xs font-semibold text-white/90" x-text="galleryItems.length ? ((lightboxIndex + 1) + ' / ' + galleryItems.length) : ''"></span>
            <button type="button" x-ref="lightboxClose" @click="closeLightbox()"
                class="rounded-full border border-white/35 bg-black/80 px-4 py-2 text-xs font-bold text-white hover:bg-white hover:text-black cursor-pointer">
                Close ✕
            </button>
        </div>

        <div class="flex-1 min-h-0 w-full flex items-center justify-center" @click.stop>
            <img :src="currentLightbox?.url" :alt="currentLightbox?.alt || ''"
                class="max-h-[72vh] max-w-full rounded-2xl border border-white/20 shadow-2xl object-contain">
        </div>

        <div x-show="galleryItems.length > 1" @click.stop class="w-full max-w-xs flex items-center justify-center gap-3 pb-2">
            <button type="button" @click="prevLightbox()" aria-label="Previous photo"
                class="flex-1 rounded-full border border-white/35 bg-black/80 px-4 py-2.5 text-xs font-bold text-white hover:bg-white hover:text-black cursor-pointer">
                ← Prev
            </button>
            <button type="button" @click="nextLightbox()" aria-label="Next photo"
                class="flex-1 rounded-full border border-white/35 bg-black/80 px-4 py-2.5 text-xs font-bold text-white hover:bg-white hover:text-black cursor-pointer">
                Next →
            </button>
        </div>
    </div>

    {{-- Multi-Column Modern Footer (Verified Contact Lines Only) --}}
    <footer class="surface-alt border-t py-14">
        <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 grid grid-cols-1 md:grid-cols-12 gap-10 pb-10 border-b" style="border-color: var(--border-ink);">
            <div class="md:col-span-5 space-y-3">
                <a href="#" class="wordmark inline-flex items-center gap-3" aria-label="{{ $project->business_name }}">
                    <svg class="h-8 w-8 shrink-0" viewBox="0 0 48 48" role="img" aria-hidden="true" xmlns="http://www.w3.org/2000/svg">
                        <rect x="2" y="2" width="44" height="44" rx="12" fill="{{ $primaryColor }}"/>
                        <rect x="5" y="5" width="38" height="38" rx="9" fill="none" stroke="{{ $accentColor }}" stroke-width="1.5"/>
                        <text x="24" y="30" text-anchor="middle" fill="{{ $primaryBtnText }}"
                            style="font-family: var(--font-display); font-weight: 700; font-size: {{ mb_strlen($initials) > 1 ? '15px' : '19px' }}; letter-spacing: 0.06em;">{{ $initials }}</text>
                    </svg>
                    <span class="font-display text-xl font-bold" style="color: var(--text-ink);">{{ $project->business_name }}</span>
                </a>
                @if ($heroCity)
                    <p class="text-xs ink-muted">{{ $heroCity }}</p>
                @endif
            </div>

            <div class="md:col-span-7 grid grid-cols-2 sm:grid-cols-3 gap-6 text-xs">
                @if (!empty($ccGlobal['phone']))
                    <div>
                        <p class="font-bold uppercase tracking-wider ink-muted text-[11px]">Phone</p>
                        <a href="tel:{{ preg_replace('/[^+\d]/', '', $ccGlobal['phone']) }}" class="mt-1.5 inline-block font-semibold hover:underline">{{ $ccGlobal['phone'] }}</a>
                    </div>
                @endif
                @if (!empty($ccGlobal['email']))
                    <div>
                        <p class="font-bold uppercase tracking-wider ink-muted text-[11px]">Email</p>
                        <a href="mailto:{{ $ccGlobal['email'] }}" class="mt-1.5 inline-block font-semibold hover:underline break-all">{{ $ccGlobal['email'] }}</a>
                    </div>
                @endif
                @if (!empty($ccGlobal['address']) || !empty($ccGlobal['city']))
                    <div>
                        <p class="font-bold uppercase tracking-wider ink-muted text-[11px]">Location</p>
                        <p class="mt-1.5 font-semibold">{{ trim(($ccGlobal['address'] ?? '') . (!empty($ccGlobal['address']) && !empty($ccGlobal['city']) ? ', ' : '') . ($ccGlobal['city'] ?? '')) }}</p>
                    </div>
                @endif
                @if (!empty($ccGlobal['hours']))
                    <div>
                        <p class="font-bold uppercase tracking-wider ink-muted text-[11px]">Schedule</p>
                        <p class="mt-1.5 font-semibold">{{ $ccGlobal['hours'] }}</p>
                    </div>
                @endif
                @if ($footerWebsite = $safeUrl($ccGlobal['website'] ?? null))
                    <div>
                        <p class="font-bold uppercase tracking-wider ink-muted text-[11px]">Website</p>
                        <a href="{{ $footerWebsite }}" target="_blank" rel="noopener noreferrer" class="mt-1.5 inline-block font-semibold hover:underline">{{ parse_url($footerWebsite, PHP_URL_HOST) ?: 'Website' }} ↗</a>
                    </div>
                @endif
            </div>
        </div>

        <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 pt-6 flex flex-wrap items-center justify-between gap-3 text-xs ink-muted">
            <span>© {{ date('Y') }} {{ $project->business_name }}</span>
            <span>Built strictly from verified business facts.</span>
        </div>
    </footer>

    <script>
        document.addEventListener('DOMContentLoaded', () => {
            if (!('IntersectionObserver' in window)) return;
            document.documentElement.classList.add('reveal-ready');
            const obs = new IntersectionObserver((entries) => {
                entries.forEach((e) => {
                    if (e.isIntersecting) {
                        e.target.classList.add('is-visible');
                        obs.unobserve(e.target);
                    }
                });
            }, { threshold: 0.08 });
            document.querySelectorAll('.reveal').forEach((el) => obs.observe(el));
        });
    </script>
</body>
</html>
