@php
    $theme = is_array($theme ?? null) ? $theme : [];
    $preset = in_array($theme['preset'] ?? '', ['luxury', 'classic', 'warm', 'bold', 'modern'], true)
        ? $theme['preset']
        : 'classic';

    $layoutStyle = $theme['layout_style'] ?? match ($preset) {
        'bold' => 'bold_studio',
        'warm' => 'menu_atelier',
        'modern' => 'bento_tech',
        default => 'editorial_split',
    };
    $fontPairing = $theme['font_pairing'] ?? match ($preset) {
        'bold' => 'bold_display',
        'warm' => 'warm_serif',
        'modern' => 'geometric',
        default => 'editorial',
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
        return $contrastRatio('#111111', $bgHex) >= $contrastRatio('#faf7f1', $bgHex)
            ? '#111111'
            : '#faf7f1';
    };

    $presetDefaults = match ($preset) {
        'luxury' => [
            'primary' => '#09090b',
            'accent' => '#d4af37',
            'secondary' => '#a18636',
            'surface' => '#09090b',
            'surface_alt' => '#101014',
            'card' => '#141418',
            'text' => '#f5f0e6',
            'muted' => '#c8c0b0',
        ],
        'warm' => [
            'primary' => '#3b1f14',
            'accent' => '#9a3412',
            'secondary' => '#7c2d12',
            'surface' => '#f8f1e7',
            'surface_alt' => '#efe3d2',
            'card' => '#f3e8d8',
            'text' => '#241914',
            'muted' => '#5c4b43',
        ],
        'bold' => [
            'primary' => '#09090b',
            'accent' => '#ef4444',
            'secondary' => '#27272a',
            'surface' => '#09090b',
            'surface_alt' => '#111318',
            'card' => '#14161d',
            'text' => '#fafafa',
            'muted' => '#d4d4d8',
        ],
        'modern' => [
            'primary' => '#0f172a',
            'accent' => '#0284c7',
            'secondary' => '#334155',
            'surface' => '#f8fafc',
            'surface_alt' => '#f1f5f9',
            'card' => '#ffffff',
            'text' => '#0f172a',
            'muted' => '#475569',
        ],
        default => [ // classic
            'primary' => '#1a1917',
            'accent' => '#7c2d12',
            'secondary' => '#44403c',
            'surface' => '#faf7f1',
            'surface_alt' => '#f2ede3',
            'card' => '#f5f1e8',
            'text' => '#1a1917',
            'muted' => '#57534e',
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

    // Enforce readable body ink on both surface and card backgrounds; body text is never gold or gray-on-gray
    if ($contrastRatio($textColor, $surfaceColor) < 7.0) {
        $textColor = $isDark ? '#f5f0e6' : '#18181b';
    }
    if ($contrastRatio($mutedColor, $surfaceColor) < 4.5) {
        $mutedColor = $isDark ? '#d4cec2' : '#44403c';
    }

    $accentBtnText = $bestTextOn($accentColor);
    $primaryBtnText = $bestTextOn($primaryColor);
    $accentReadable = $contrastRatio($accentColor, $surfaceColor) >= 4.5
        ? $accentColor
        : ($isDark ? '#f5f0e6' : '#18181b');

    $selectionBg = $accentColor;
    $selectionInk = $accentBtnText;

    $googleFontsHref = match ($fontPairing) {
        'geometric' => 'https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600&family=Space+Grotesk:wght@500;600;700&display=swap',
        'warm_serif' => 'https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;500;600&family=Fraunces:opsz,wght@9..144,500;9..144,600;9..144,700&display=swap',
        'bold_display' => 'https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600&family=Syne:wght@600;700;800&display=swap',
        'modern' => 'https://fonts.googleapis.com/css2?family=Outfit:wght@500;600;700&family=Plus+Jakarta+Sans:wght@400;500;600&display=swap',
        default => 'https://fonts.googleapis.com/css2?family=Cormorant+Garamond:ital,wght@0,500;0,600;0,700;1,500&family=Plus+Jakarta+Sans:wght@400;500;600&display=swap',
    };

    $fontDisplayStack = match ($fontPairing) {
        'geometric' => "'Space Grotesk', system-ui, sans-serif",
        'warm_serif' => "'Fraunces', Georgia, serif",
        'bold_display' => "'Syne', system-ui, sans-serif",
        'modern' => "'Outfit', system-ui, sans-serif",
        default => "'Cormorant Garamond', Georgia, serif",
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
    // 1 photo lives large in the hero; 2+ photos form an editorial multi-frame gallery below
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

    // Pure geometric + monogram SVG favicon built strictly from the verified business name initials
    $faviconSvg = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 64 64">'
        . '<rect width="64" height="64" fill="' . $surfaceColor . '"/>'
        . '<rect x="5" y="5" width="54" height="54" fill="none" stroke="' . $accentColor . '" stroke-width="2"/>'
        . '<text x="32" y="40" text-anchor="middle" font-family="Georgia,serif" font-weight="600" font-size="' . (mb_strlen($initials) > 1 ? '22' : '28') . '" letter-spacing="1" fill="' . $textColor . '">'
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

    $isClassicCentered = $preset === 'classic';
    $isSharpEdges = in_array($preset, ['classic', 'warm', 'bold', 'modern'], true);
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
            --selection-bg: {{ $selectionBg }};
            --selection-ink: {{ $selectionInk }};
            --hairline: color-mix(in oklab, var(--text-ink) 14%, transparent);
            --hairline-strong: color-mix(in oklab, var(--text-ink) 26%, transparent);
            --hairline-accent: color-mix(in oklab, var(--brand-accent) 42%, transparent);
            --tint-surface: color-mix(in oklab, var(--brand-accent) 7%, var(--surface-bg));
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
            background-color: var(--selection-bg);
            color: var(--selection-ink);
        }

        a:focus-visible,
        button:focus-visible {
            outline: 2px solid var(--brand-accent);
            outline-offset: 3px;
        }

        .font-display {
            font-family: var(--font-display);
        }

        .hero-title {
            font-family: var(--font-display);
            font-size: clamp(2.85rem, 1.5rem + 4.9vw, 6.75rem);
            line-height: {{ $preset === 'bold' ? '0.94' : '1.02' }};
            letter-spacing: {{ $preset === 'bold' ? '-0.03em' : '-0.02em' }};
            text-wrap: balance;
        }

        .section-title {
            font-family: var(--font-display);
            font-size: clamp(2rem, 1.25rem + 2.5vw, 3.6rem);
            line-height: 1.08;
            text-wrap: balance;
        }

        .editorial-copy {
            max-width: 64ch;
            text-wrap: pretty;
            overflow-wrap: break-word;
        }

        .hairline-b {
            border-bottom: 1px solid var(--hairline);
        }

        .hairline-t {
            border-top: 1px solid var(--hairline);
        }

        .hairline-all {
            border: 1px solid var(--hairline);
        }

        .hairline-accent {
            border-color: var(--hairline-accent);
        }

        .ink-muted {
            color: var(--muted-ink);
        }

        .accent-label {
            color: var(--accent-readable);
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

        .editorial-alt {
            background-color: var(--surface-alt);
        }

        .editorial-link {
            position: relative;
            transition: color 180ms ease, opacity 180ms ease;
        }

        .editorial-link:hover {
            color: var(--accent-readable);
        }

        .reveal {
            opacity: 1;
            transform: none;
        }

        @media (prefers-reduced-motion: no-preference) {
            .reveal-ready .reveal {
                opacity: 0;
                transform: translateY(14px);
                transition: opacity 650ms cubic-bezier(0.22, 1, 0.36, 1), transform 650ms cubic-bezier(0.22, 1, 0.36, 1);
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
        <div class="text-xs font-medium py-2 px-4 text-center flex flex-wrap items-center justify-center gap-4 hairline-b"
            style="background-color: var(--brand-primary); color: var(--primary-ink);">
            <span>Preview Mode · Status: {{ str_replace('_', ' ', ucfirst($project->status)) }}</span>
            <a href="{{ route('projects.editor', $project) }}" class="underline font-semibold">← Return to Studio Editor</a>
        </div>
    @endif

    {{-- Sticky Editorial Navigation --}}
    <header class="sticky top-0 z-30 hairline-b" style="background-color: var(--surface-bg); border-color: {{ $preset === 'luxury' ? 'var(--hairline-accent)' : 'var(--hairline)' }};">
        <div class="max-w-7xl mx-auto px-5 sm:px-8 min-h-18 py-3.5 {{ $isClassicCentered ? 'flex items-center justify-between md:grid md:grid-cols-3' : 'flex items-center justify-between' }} gap-4">
            @if ($isClassicCentered)
                <div class="hidden md:flex items-center gap-6 text-[11px] uppercase tracking-[0.22em] font-medium ink-muted">
                    @if ($hasAboutSection)
                        <a href="#about" class="editorial-link py-1">About</a>
                    @endif
                    @if ($hasServicesSection)
                        <a href="#services" class="editorial-link py-1">Offerings</a>
                    @endif
                    @if ($hasGallerySection)
                        <a href="#gallery" class="editorial-link py-1">Gallery</a>
                    @endif
                </div>
            @endif

            {{-- Inline SVG Wordmark + Geometric Monogram --}}
            <a href="#" class="wordmark inline-flex items-center gap-3 min-w-0 {{ $isClassicCentered ? 'md:justify-self-center' : '' }}" aria-label="{{ $project->business_name }}">
                <svg class="h-9 w-9 shrink-0" viewBox="0 0 48 48" role="img" aria-hidden="true" xmlns="http://www.w3.org/2000/svg">
                    <rect x="2" y="2" width="44" height="44" fill="none" stroke="currentColor" stroke-width="1.25" opacity="0.35"/>
                    <rect x="6" y="6" width="36" height="36" fill="none" stroke="{{ $accentColor }}" stroke-width="1"/>
                    <text x="24" y="30" text-anchor="middle" fill="currentColor"
                        style="font-family: var(--font-display); font-weight: 600; font-size: {{ mb_strlen($initials) > 1 ? '15px' : '19px' }}; letter-spacing: 0.08em;">{{ $initials }}</text>
                </svg>
                <span class="truncate font-display text-lg sm:text-xl font-semibold tracking-wide" style="color: var(--text-ink);">
                    {{ $project->business_name }}
                </span>
            </a>

            @if (! $isClassicCentered)
                <nav aria-label="Primary navigation" class="hidden md:flex items-center gap-8 text-[11px] uppercase tracking-[0.22em] font-medium ink-muted">
                    @if ($hasAboutSection)
                        <a href="#about" class="editorial-link py-1">About</a>
                    @endif
                    @if ($hasServicesSection)
                        <a href="#services" class="editorial-link py-1">Offerings</a>
                    @endif
                    @if ($hasGallerySection)
                        <a href="#gallery" class="editorial-link py-1">Gallery</a>
                    @endif
                    @if ($hasContactSection)
                        <a href="#contact" class="editorial-link py-1">Contact</a>
                    @endif
                </nav>
            @endif

            <div class="flex items-center gap-3 {{ $isClassicCentered ? 'md:justify-self-end' : '' }}">
                @if ($isClassicCentered && $hasContactSection)
                    <a href="#contact" class="hidden md:inline-block editorial-link text-[11px] uppercase tracking-[0.22em] font-medium ink-muted mr-2">Contact</a>
                @endif

                @if ($hasContactSection && !empty($ccGlobal['phone']))
                    <a href="tel:{{ preg_replace('/[^+\d]/', '', $ccGlobal['phone']) }}"
                        class="hidden sm:inline-flex items-center border px-4 py-2 text-[11px] font-semibold uppercase tracking-[0.18em] transition hover:opacity-85 {{ $preset === 'luxury' ? 'hairline-accent' : '' }}"
                        style="border-color: {{ $preset === 'bold' ? 'var(--brand-accent)' : 'var(--hairline-strong)' }}; color: var(--text-ink);">
                        {{ $ccGlobal['phone'] }}
                    </a>
                @elseif ($hasContactSection)
                    <a href="#contact"
                        class="hidden sm:inline-flex items-center border px-4 py-2 text-[11px] font-semibold uppercase tracking-[0.18em] transition hover:opacity-85"
                        style="border-color: var(--hairline-strong); color: var(--text-ink);">
                        Inquire
                    </a>
                @endif

                <button type="button" x-ref="mobileMenuButton"
                    @click="mobileMenu ? closeMobileMenu(false) : openMobileMenu()"
                    aria-label="Toggle Menu"
                    :aria-expanded="mobileMenu.toString()"
                    aria-controls="mobile-menu-drawer"
                    class="md:hidden border px-3 py-1.5 text-xs font-semibold uppercase tracking-widest cursor-pointer"
                    style="border-color: var(--hairline-strong); color: var(--text-ink);">
                    <span x-text="mobileMenu ? 'Close' : 'Menu'"></span>
                </button>
            </div>
        </div>

        {{-- Mobile Focus-Trapping Drawer --}}
        <div id="mobile-menu-drawer" x-ref="mobileDrawer" x-show="mobileMenu" x-cloak
            role="dialog" aria-modal="true" aria-label="Site navigation"
            @keydown.tab="trapMenuFocus($event)"
            class="md:hidden hairline-t px-5 py-6 space-y-3 text-xs uppercase tracking-[0.22em] font-medium"
            style="background-color: var(--surface-bg); color: var(--text-ink);">
            <div class="flex items-center justify-between pb-3 hairline-b">
                <span class="text-[10px] font-semibold ink-muted">Contents</span>
                <button type="button" @click="closeMobileMenu(true)" aria-label="Close navigation menu"
                    class="border px-3 py-1 text-[11px] uppercase tracking-wider cursor-pointer"
                    style="border-color: var(--hairline-strong);">Close ×</button>
            </div>
            @if ($hasAboutSection)
                <a href="#about" @click="closeMobileMenu(false)" class="block py-2 hairline-b">About</a>
            @endif
            @if ($hasServicesSection)
                <a href="#services" @click="closeMobileMenu(false)" class="block py-2 hairline-b">Offerings</a>
            @endif
            @if ($hasGallerySection)
                <a href="#gallery" @click="closeMobileMenu(false)" class="block py-2 hairline-b">Gallery</a>
            @endif
            @if ($hasContactSection)
                <a href="#contact" @click="closeMobileMenu(false)" class="block py-2">Contact</a>
            @endif
        </div>
    </header>

    <main>
        @foreach ($sections as $section)
            {{-- HERO --}}
            @if ($section->section_key === 'hero')
                @php
                    $hc = $section->content ?? [];
                    $heroSubheadline = trim((string) ($hc['subheadline'] ?? ''));
                    $heroBadge = trim((string) ($hc['badge'] ?? ''));
                @endphp

                @if ($preset === 'classic')
                    {{-- CLASSIC: Ivory brochure spacing, centered editorial header + wide full-bleed photo or monogram plate --}}
                    <section class="py-16 sm:py-28 px-5 sm:px-8 hairline-b">
                        <div class="max-w-5xl mx-auto text-center space-y-7">
                            @if ($heroBadge !== '' || $heroCity)
                                <div class="inline-flex items-center gap-4 text-[11px] uppercase tracking-[0.28em] font-semibold accent-label">
                                    <span class="h-[1px] w-8" style="background-color: var(--brand-accent)"></span>
                                    <span>{{ $heroBadge ?: $heroCity }}</span>
                                    <span class="h-[1px] w-8" style="background-color: var(--brand-accent)"></span>
                                </div>
                            @endif

                            <h1 class="hero-title font-normal mx-auto">{{ $hc['headline'] ?: $project->business_name }}</h1>

                            @if ($heroSubheadline !== '')
                                <p class="editorial-copy mx-auto text-base sm:text-xl ink-muted font-normal">
                                    {{ $heroSubheadline }}
                                </p>
                            @endif

                            <div class="pt-3 flex flex-wrap items-center justify-center gap-4">
                                @if (!empty($hc['cta_text']))
                                    <a href="{{ $hc['cta_target'] ?? '#contact' }}"
                                        class="accent-btn px-7 py-3.5 text-xs font-semibold uppercase tracking-[0.2em] transition hover:opacity-90">
                                        {{ $hc['cta_text'] }}
                                    </a>
                                @endif
                                @if ($hasServicesSection)
                                    <a href="#services" class="border px-7 py-3.5 text-xs font-semibold uppercase tracking-[0.2em] transition hover:opacity-80"
                                        style="border-color: var(--hairline-strong);">
                                        View Index
                                    </a>
                                @endif
                            </div>

                            @if ($heroCity || $heroHours)
                                <div class="pt-6 hairline-t max-w-md mx-auto flex flex-wrap items-center justify-center gap-x-6 gap-y-2 text-[11px] uppercase tracking-[0.2em] ink-muted">
                                    @if ($heroCity)
                                        <span>{{ $heroCity }}</span>
                                    @endif
                                    @if ($heroCity && $heroHours)
                                        <span aria-hidden="true">·</span>
                                    @endif
                                    @if ($heroHours)
                                        <span>{{ $heroHours }}</span>
                                    @endif
                                </div>
                            @endif
                        </div>

                        <div class="max-w-7xl mx-auto mt-14 sm:mt-20">
                            @if ($coverPhoto)
                                <button type="button" @click="openLightbox(0)" class="group block w-full overflow-hidden hairline-all cursor-pointer"
                                    aria-label="Inspect primary business photograph">
                                    <img src="{{ route('assets.show', $coverPhoto) }}" alt="{{ $project->business_name }}" fetchpriority="high"
                                        class="w-full aspect-[16/9] max-h-[680px] object-cover transition-transform duration-700 group-hover:scale-[1.03]">
                                </button>
                            @else
                                @include('sites.partials.empty-hero-plate', ['project' => $project, 'initials' => $initials, 'heroCity' => $heroCity, 'preset' => $preset, 'accentColor' => $accentColor])
                            @endif
                        </div>
                    </section>

                @elseif ($preset === 'luxury')
                    {{-- LUXURY: Full-viewport obsidian stage, champagne hairlines, towering Cormorant Garamond, cream body text --}}
                    <section class="min-h-[82vh] flex items-center py-16 sm:py-24 px-5 sm:px-8 hairline-b" style="border-color: var(--hairline-accent);">
                        <div class="max-w-7xl mx-auto w-full grid grid-cols-1 lg:grid-cols-12 gap-12 lg:gap-16 items-center">
                            <div class="lg:col-span-7 space-y-7">
                                @if ($heroBadge !== '' || $heroCity)
                                    <p class="text-[11px] uppercase tracking-[0.3em] font-semibold" style="color: var(--brand-accent);">
                                        {{ $heroBadge ?: $heroCity }}
                                    </p>
                                @endif

                                <h1 class="hero-title font-semibold">{{ $hc['headline'] ?: $project->business_name }}</h1>

                                @if ($heroSubheadline !== '')
                                    <p class="editorial-copy text-base sm:text-lg" style="color: var(--text-ink);">
                                        {{ $heroSubheadline }}
                                    </p>
                                @endif

                                <div class="pt-4 flex flex-wrap items-center gap-5">
                                    @if (!empty($hc['cta_text']))
                                        <a href="{{ $hc['cta_target'] ?? '#contact' }}"
                                            class="border px-8 py-3.5 text-xs font-semibold uppercase tracking-[0.22em] transition hover:opacity-85"
                                            style="border-color: var(--brand-accent); background-color: var(--brand-accent); color: var(--accent-ink);">
                                            {{ $hc['cta_text'] }}
                                        </a>
                                    @endif
                                    @if ($hasServicesSection)
                                        <a href="#services" class="editorial-link text-xs uppercase tracking-[0.22em] font-medium py-2 hairline-b"
                                            style="border-color: var(--hairline-accent);">
                                            Curated Index →
                                        </a>
                                    @endif
                                </div>

                                @if ($heroCity || $heroHours)
                                    <div class="pt-6 hairline-t flex flex-wrap gap-x-8 gap-y-2 text-[11px] uppercase tracking-[0.22em] ink-muted" style="border-color: var(--hairline-accent);">
                                        @if ($heroCity)<span>{{ $heroCity }}</span>@endif
                                        @if ($heroHours)<span>{{ $heroHours }}</span>@endif
                                    </div>
                                @endif
                            </div>

                            <div class="lg:col-span-5">
                                @if ($coverPhoto)
                                    <button type="button" @click="openLightbox(0)"
                                        class="group relative block w-full p-2.5 border cursor-pointer"
                                        style="border-color: var(--hairline-accent);"
                                        aria-label="Inspect featured photograph">
                                        <div class="overflow-hidden">
                                            <img src="{{ route('assets.show', $coverPhoto) }}" alt="{{ $project->business_name }}" fetchpriority="high"
                                                class="w-full aspect-[4/5] object-cover transition-transform duration-700 group-hover:scale-[1.03]">
                                        </div>
                                    </button>
                                @else
                                    @include('sites.partials.empty-hero-plate', ['project' => $project, 'initials' => $initials, 'heroCity' => $heroCity, 'preset' => $preset, 'accentColor' => $accentColor])
                                @endif
                            </div>
                        </div>
                    </section>

                @elseif ($preset === 'bold')
                    {{-- BOLD: Enormous display type, hard edges, single saturated accent, architectural rules --}}
                    <section class="py-16 sm:py-24 px-5 sm:px-8 border-b-2" style="border-color: var(--hairline-strong);">
                        <div class="max-w-7xl mx-auto space-y-12">
                            <div class="flex flex-wrap items-center justify-between gap-4 pb-5 hairline-b">
                                <span class="text-[11px] font-bold uppercase tracking-[0.28em]" style="color: var(--brand-accent);">
                                    {{ $heroBadge ?: ($heroCity ?: $project->business_name) }}
                                </span>
                                @if ($heroCity || $heroHours)
                                    <span class="text-[11px] uppercase tracking-[0.2em] ink-muted">
                                        {{ trim(($heroCity ?: '') . ($heroCity && $heroHours ? ' / ' : '') . ($heroHours ?: '')) }}
                                    </span>
                                @endif
                            </div>

                            <h1 class="hero-title font-extrabold uppercase">{{ $hc['headline'] ?: $project->business_name }}</h1>

                            <div class="grid grid-cols-1 lg:grid-cols-12 gap-10 pt-4 items-end">
                                <div class="lg:col-span-5 space-y-6">
                                    @if ($heroSubheadline !== '')
                                        <p class="editorial-copy text-base sm:text-lg ink-muted">{{ $heroSubheadline }}</p>
                                    @endif
                                    <div class="flex flex-wrap gap-3">
                                        @if (!empty($hc['cta_text']))
                                            <a href="{{ $hc['cta_target'] ?? '#contact' }}"
                                                class="accent-btn px-7 py-4 text-xs font-bold uppercase tracking-[0.2em] transition hover:opacity-90">
                                                {{ $hc['cta_text'] }}
                                            </a>
                                        @endif
                                        @if ($hasServicesSection)
                                            <a href="#services" class="border-2 px-6 py-4 text-xs font-bold uppercase tracking-[0.2em] transition hover:opacity-80"
                                                style="border-color: var(--text-ink);">Index ↓</a>
                                        @endif
                                    </div>
                                </div>

                                <div class="lg:col-span-7">
                                    @if ($coverPhoto)
                                        <button type="button" @click="openLightbox(0)" class="group block w-full overflow-hidden border-2 cursor-pointer"
                                            style="border-color: var(--text-ink);" aria-label="Inspect featured photograph">
                                            <img src="{{ route('assets.show', $coverPhoto) }}" alt="{{ $project->business_name }}" fetchpriority="high"
                                                class="w-full aspect-[16/10] object-cover transition-transform duration-700 group-hover:scale-[1.03]">
                                        </button>
                                    @else
                                        @include('sites.partials.empty-hero-plate', ['project' => $project, 'initials' => $initials, 'heroCity' => $heroCity, 'preset' => $preset, 'accentColor' => $accentColor])
                                    @endif
                                </div>
                            </div>
                        </div>
                    </section>

                @elseif ($preset === 'modern')
                    {{-- MODERN: Tight Swiss architectural grid, lots of air, precise hairline alignment --}}
                    <section class="py-16 sm:py-28 px-5 sm:px-8 hairline-b">
                        <div class="max-w-7xl mx-auto">
                            <div class="grid grid-cols-1 lg:grid-cols-12 gap-8 lg:gap-0">
                                <div class="lg:col-span-8 lg:pr-12 space-y-8">
                                    @if ($heroBadge !== '' || $heroCity)
                                        <p class="text-[11px] font-semibold uppercase tracking-[0.24em] accent-label">
                                            {{ $heroBadge ?: $heroCity }}
                                        </p>
                                    @endif

                                    <h1 class="hero-title font-bold">{{ $hc['headline'] ?: $project->business_name }}</h1>

                                    @if ($heroSubheadline !== '')
                                        <p class="editorial-copy text-base sm:text-xl ink-muted">{{ $heroSubheadline }}</p>
                                    @endif

                                    <div class="pt-2 flex flex-wrap items-center gap-4">
                                        @if (!empty($hc['cta_text']))
                                            <a href="{{ $hc['cta_target'] ?? '#contact' }}"
                                                class="accent-btn px-7 py-3.5 text-xs font-semibold uppercase tracking-[0.18em] transition hover:opacity-90">
                                                {{ $hc['cta_text'] }}
                                            </a>
                                        @endif
                                        @if ($hasServicesSection)
                                            <a href="#services" class="hairline-all px-6 py-3.5 text-xs font-semibold uppercase tracking-[0.18em] editorial-link">
                                                View Offerings →
                                            </a>
                                        @endif
                                    </div>
                                </div>

                                <div class="lg:col-span-4 lg:border-l lg:pl-10 flex flex-col justify-between gap-8" style="border-color: var(--hairline);">
                                    @if ($coverPhoto)
                                        <button type="button" @click="openLightbox(0)" class="group block w-full overflow-hidden hairline-all cursor-pointer"
                                            aria-label="Inspect primary business photograph">
                                            <img src="{{ route('assets.show', $coverPhoto) }}" alt="{{ $project->business_name }}" fetchpriority="high"
                                                class="w-full aspect-[4/3] object-cover transition-transform duration-700 group-hover:scale-[1.03]">
                                        </button>
                                    @else
                                        @include('sites.partials.empty-hero-plate', ['project' => $project, 'initials' => $initials, 'heroCity' => $heroCity, 'preset' => $preset, 'accentColor' => $accentColor])
                                    @endif

                                    @if ($heroCity || $heroHours)
                                        <dl class="space-y-3 hairline-t pt-5 text-xs">
                                            @if ($heroCity)
                                                <div class="flex justify-between gap-4">
                                                    <dt class="uppercase tracking-[0.18em] ink-muted">Location</dt>
                                                    <dd class="font-medium text-right">{{ $heroCity }}</dd>
                                                </div>
                                            @endif
                                            @if ($heroHours)
                                                <div class="flex justify-between gap-4">
                                                    <dt class="uppercase tracking-[0.18em] ink-muted">Schedule</dt>
                                                    <dd class="font-medium text-right">{{ $heroHours }}</dd>
                                                </div>
                                            @endif
                                        </dl>
                                    @endif
                                </div>
                            </div>
                        </div>
                    </section>

                @else
                    {{-- WARM: Clay & cream editorial asymmetry, subtle paper tone, zero pastel startup bubbles --}}
                    <section class="py-16 sm:py-28 px-5 sm:px-8 hairline-b">
                        <div class="max-w-7xl mx-auto grid grid-cols-1 lg:grid-cols-12 gap-12 items-start">
                            <div class="lg:col-span-7 space-y-7">
                                @if ($heroBadge !== '' || $heroCity)
                                    <p class="text-[11px] font-semibold uppercase tracking-[0.26em] accent-label">
                                        {{ $heroBadge ?: $heroCity }}
                                    </p>
                                @endif

                                <h1 class="hero-title font-semibold">{{ $hc['headline'] ?: $project->business_name }}</h1>

                                @if ($heroSubheadline !== '')
                                    <p class="editorial-copy text-base sm:text-lg ink-muted">{{ $heroSubheadline }}</p>
                                @endif

                                <div class="pt-3 flex flex-wrap items-center gap-4">
                                    @if (!empty($hc['cta_text']))
                                        <a href="{{ $hc['cta_target'] ?? '#contact' }}"
                                            class="accent-btn px-7 py-3.5 text-xs font-semibold uppercase tracking-[0.2em] transition hover:opacity-90">
                                            {{ $hc['cta_text'] }}
                                        </a>
                                    @endif
                                    @if ($hasServicesSection)
                                        <a href="#services" class="hairline-b pb-1 text-xs font-semibold uppercase tracking-[0.2em] editorial-link">
                                            See Offerings →
                                        </a>
                                    @endif
                                </div>

                                @if ($heroCity || $heroHours)
                                    <div class="pt-6 hairline-t flex flex-wrap gap-x-8 gap-y-2 text-xs ink-muted">
                                        @if ($heroCity)<span>{{ $heroCity }}</span>@endif
                                        @if ($heroHours)<span>{{ $heroHours }}</span>@endif
                                    </div>
                                @endif
                            </div>

                            <div class="lg:col-span-5">
                                @if ($coverPhoto)
                                    <button type="button" @click="openLightbox(0)" class="group block w-full overflow-hidden hairline-all p-2 cursor-pointer"
                                        style="background-color: var(--surface-alt);" aria-label="Inspect featured photograph">
                                        <div class="overflow-hidden">
                                            <img src="{{ route('assets.show', $coverPhoto) }}" alt="{{ $project->business_name }}" fetchpriority="high"
                                                class="w-full aspect-[4/5] object-cover transition-transform duration-700 group-hover:scale-[1.03]">
                                        </div>
                                    </button>
                                @else
                                    @include('sites.partials.empty-hero-plate', ['project' => $project, 'initials' => $initials, 'heroCity' => $heroCity, 'preset' => $preset, 'accentColor' => $accentColor])
                                @endif
                            </div>
                        </div>
                    </section>
                @endif

            {{-- ABOUT --}}
            @elseif ($section->section_key === 'about' && $hasAboutSection)
                @php $ac = $section->content ?? []; @endphp
                <section id="about" class="reveal py-20 sm:py-28 px-5 sm:px-8 hairline-b">
                    <div class="max-w-7xl mx-auto grid grid-cols-1 lg:grid-cols-12 gap-10 lg:gap-14 items-start">
                        <div class="lg:col-span-4 space-y-4">
                            <p class="text-[11px] font-semibold uppercase tracking-[0.26em] accent-label">Overview</p>
                            <h2 class="section-title font-semibold">{{ $ac['heading'] ?: $project->business_name }}</h2>
                            <div class="w-12 h-[1px]" style="background-color: var(--brand-accent)"></div>
                        </div>

                        <div class="lg:col-span-8 {{ $isClassicCentered || $preset === 'modern' ? 'lg:border-l lg:pl-12' : '' }} space-y-8" style="border-color: var(--hairline);">
                            @if (!empty($ac['story']))
                                <p class="editorial-copy text-lg sm:text-xl leading-relaxed" style="color: var(--text-ink);">
                                    {{ $ac['story'] }}
                                </p>
                            @endif

                            @if (!empty($ac['highlights']))
                                <dl class="grid grid-cols-1 sm:grid-cols-2 gap-x-10 gap-y-5 pt-4 hairline-t">
                                    @foreach ($ac['highlights'] as $idx => $highlight)
                                        <div class="flex items-baseline gap-4 pb-4 hairline-b">
                                            <dt class="font-display text-sm font-semibold accent-label shrink-0">{{ str_pad((string) ($idx + 1), 2, '0', STR_PAD_LEFT) }}</dt>
                                            <dd class="text-sm leading-relaxed ink-muted">{{ $highlight }}</dd>
                                        </div>
                                    @endforeach
                                </dl>
                            @endif
                        </div>
                    </div>
                </section>

            {{-- SERVICES: Typographic Index (strictly verified names & verified prices, zero invented descriptions) --}}
            @elseif ($section->section_key === 'services' && $hasServicesSection)
                @php $sc = $section->content ?? []; @endphp
                <section id="services" class="reveal py-20 sm:py-28 px-5 sm:px-8 editorial-alt hairline-b">
                    <div class="max-w-7xl mx-auto grid grid-cols-1 lg:grid-cols-12 gap-12 items-start">
                        <div class="lg:col-span-4 space-y-3">
                            <p class="text-[11px] font-semibold uppercase tracking-[0.26em] accent-label">Index</p>
                            <h2 class="section-title font-semibold">{{ $sc['heading'] ?: 'Offerings' }}</h2>
                            @if (!empty($sc['subtitle']))
                                <p class="editorial-copy text-sm ink-muted">{{ $sc['subtitle'] }}</p>
                            @endif
                        </div>

                        <div class="lg:col-span-8">
                            <ul class="divide-y hairline-t hairline-b" style="border-color: var(--hairline);">
                                @foreach ($sc['items'] as $idx => $item)
                                    <li class="py-5 sm:py-6 flex items-baseline justify-between gap-6">
                                        <div class="flex items-baseline gap-5 min-w-0">
                                            <span class="text-[11px] font-semibold tracking-[0.18em] ink-muted tabular-nums shrink-0">
                                                {{ str_pad((string) ($idx + 1), 2, '0', STR_PAD_LEFT) }}
                                            </span>
                                            <span class="font-display text-xl sm:text-2xl font-medium" style="color: var(--text-ink);">
                                                {{ $item['name'] ?? '' }}
                                            </span>
                                        </div>
                                        @if (!empty($item['price']))
                                            <span class="shrink-0 text-sm sm:text-base font-semibold tabular-nums" style="color: var(--text-ink);">
                                                {{ $item['price'] }}
                                            </span>
                                        @endif
                                    </li>
                                @endforeach
                            </ul>
                        </div>
                    </div>
                </section>

            {{-- GALLERY: Shown only when 2+ uploaded photos exist, in mixed editorial proportions --}}
            @elseif ($section->section_key === 'gallery' && $hasGallerySection)
                @php $gc = $section->content ?? []; @endphp
                <section id="gallery" class="reveal py-20 sm:py-28 px-5 sm:px-8 hairline-b">
                    <div class="max-w-7xl mx-auto space-y-12">
                        <div class="grid grid-cols-1 lg:grid-cols-12 gap-6 items-end">
                            <div class="lg:col-span-8 space-y-2">
                                <p class="text-[11px] font-semibold uppercase tracking-[0.26em] accent-label">Selected Work</p>
                                <h2 class="section-title font-semibold">{{ $gc['heading'] ?: 'Gallery' }}</h2>
                            </div>
                            @if (!empty($gc['subtitle']))
                                <p class="lg:col-span-4 text-sm ink-muted editorial-copy">{{ $gc['subtitle'] }}</p>
                            @endif
                        </div>

                        <div class="grid grid-cols-1 md:grid-cols-12 gap-5 sm:gap-6">
                            @foreach ($galleryPhotos as $idx => $photo)
                                @php
                                    $photoUrl = route('assets.show', $photo);
                                    $pattern = $idx % 4;
                                    $spanClass = match ($pattern) {
                                        0 => 'md:col-span-7',
                                        1 => 'md:col-span-5',
                                        2 => 'md:col-span-5',
                                        default => 'md:col-span-7',
                                    };
                                    $ratioClass = match ($pattern) {
                                        0 => 'aspect-[16/10]',
                                        1 => 'aspect-[4/5]',
                                        2 => 'aspect-[4/3]',
                                        default => 'aspect-[16/10]',
                                    };
                                @endphp
                                <figure class="{{ $spanClass }}">
                                    <button type="button" @click="openLightbox({{ $idx }})"
                                        aria-label="View photo {{ $idx + 1 }} of {{ $galleryPhotos->count() }}"
                                        class="group block w-full overflow-hidden hairline-all cursor-pointer">
                                        <img src="{{ $photoUrl }}" alt="{{ $photo->caption ?: $project->business_name }}" loading="lazy"
                                            class="w-full {{ $ratioClass }} object-cover transition-transform duration-700 group-hover:scale-[1.03]">
                                    </button>
                                </figure>
                            @endforeach
                        </div>
                    </div>
                </section>

            {{-- CONTACT: Quiet hairline panel of verified facts only --}}
            @elseif ($section->section_key === 'contact')
                @php
                    $cc = $section->content ?? [];
                    $websiteHref = $safeUrl($cc['website'] ?? null);
                    $mapsHref = $safeUrl($cc['google_business_url'] ?? null);
                    $hasLocation = !empty($cc['address']) || !empty($cc['city']);
                @endphp
                <section id="contact" class="reveal py-20 sm:py-28 px-5 sm:px-8 hairline-b">
                    <div class="max-w-7xl mx-auto grid grid-cols-1 lg:grid-cols-12 gap-12 items-start">
                        <div class="lg:col-span-4 space-y-3">
                            <p class="text-[11px] font-semibold uppercase tracking-[0.26em] accent-label">Visit</p>
                            <h2 class="section-title font-semibold">{{ $cc['heading'] ?: 'Contact' }}</h2>
                        </div>

                        <div class="lg:col-span-8 hairline-all p-7 sm:p-10 space-y-8" style="background-color: var(--surface-alt);">
                            <div class="grid grid-cols-1 sm:grid-cols-2 gap-8 text-sm">
                                @if (!empty($cc['phone']))
                                    <div class="space-y-2">
                                        <p class="text-[10px] font-semibold uppercase tracking-[0.22em] ink-muted">Phone</p>
                                        <div class="flex items-center gap-3 flex-wrap">
                                            <a href="tel:{{ preg_replace('/[^+\d]/', '', $cc['phone']) }}" class="text-base font-medium underline underline-offset-4">
                                                {{ $cc['phone'] }}
                                            </a>
                                            <button type="button" @click="navigator.clipboard?.writeText(@js($cc['phone'])); copied = true; setTimeout(() => copied = false, 1800)"
                                                class="hairline-all px-2.5 py-0.5 text-[11px] uppercase tracking-wider ink-muted cursor-pointer">
                                                <span x-text="copied ? 'Copied' : 'Copy'"></span>
                                            </button>
                                        </div>
                                    </div>
                                @endif

                                @if (!empty($cc['email']))
                                    <div class="space-y-2">
                                        <p class="text-[10px] font-semibold uppercase tracking-[0.22em] ink-muted">Email</p>
                                        <a href="mailto:{{ $cc['email'] }}" class="inline-block text-base font-medium underline underline-offset-4 break-all">
                                            {{ $cc['email'] }}
                                        </a>
                                    </div>
                                @endif

                                @if ($hasLocation)
                                    <div class="space-y-2">
                                        <p class="text-[10px] font-semibold uppercase tracking-[0.22em] ink-muted">Address</p>
                                        <p class="text-base leading-relaxed">{{ trim(($cc['address'] ?? '') . (!empty($cc['address']) && !empty($cc['city']) ? ', ' : '') . ($cc['city'] ?? '')) }}</p>
                                    </div>
                                @endif

                                @if (!empty($cc['hours']))
                                    <div class="space-y-2">
                                        <p class="text-[10px] font-semibold uppercase tracking-[0.22em] ink-muted">Hours</p>
                                        <p class="text-base leading-relaxed">{{ $cc['hours'] }}</p>
                                    </div>
                                @endif
                            </div>

                            @if (!empty($cc['phone']) || !empty($cc['email']) || $mapsHref || $websiteHref || !empty($cc['social_links']))
                                <div class="pt-6 hairline-t flex flex-wrap gap-3">
                                    @if (!empty($cc['phone']))
                                        <a href="tel:{{ preg_replace('/[^+\d]/', '', $cc['phone']) }}"
                                            class="accent-btn px-6 py-3 text-xs font-semibold uppercase tracking-[0.18em] transition hover:opacity-90">
                                            Call {{ $cc['phone'] }}
                                        </a>
                                    @endif
                                    @if (!empty($cc['email']))
                                        <a href="mailto:{{ $cc['email'] }}" class="hairline-all px-5 py-3 text-xs font-semibold uppercase tracking-[0.18em] editorial-link">
                                            Email
                                        </a>
                                    @endif
                                    @if ($mapsHref)
                                        <a href="{{ $mapsHref }}" target="_blank" rel="noopener noreferrer" class="hairline-all px-5 py-3 text-xs font-semibold uppercase tracking-[0.18em] editorial-link">
                                            Directions ↗
                                        </a>
                                    @endif
                                    @if ($websiteHref)
                                        <a href="{{ $websiteHref }}" target="_blank" rel="noopener noreferrer" class="hairline-all px-5 py-3 text-xs font-semibold uppercase tracking-[0.18em] editorial-link">
                                            Official Website ↗
                                        </a>
                                    @endif
                                    @foreach ($cc['social_links'] ?? [] as $social)
                                        @if ($socialHref = $safeUrl($social))
                                            <a href="{{ $socialHref }}" target="_blank" rel="noopener noreferrer" class="hairline-all px-5 py-3 text-xs font-semibold uppercase tracking-[0.18em] editorial-link">
                                                {{ parse_url($socialHref, PHP_URL_HOST) ?: 'Link' }} ↗
                                            </a>
                                        @endif
                                    @endforeach
                                </div>
                            @endif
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
        class="fixed inset-0 z-50 bg-black/95 flex flex-col items-center justify-between gap-3 p-4 sm:p-8">
        <div class="w-full max-w-5xl flex items-center justify-between gap-3" @click.stop>
            <span class="text-xs font-medium tracking-widest uppercase text-white/80" x-text="galleryItems.length ? ((lightboxIndex + 1) + ' / ' + galleryItems.length) : ''"></span>
            <button type="button" x-ref="lightboxClose" @click="closeLightbox()"
                class="border border-white/40 bg-black px-4 py-2 text-xs font-semibold uppercase tracking-widest text-white hover:bg-white hover:text-black cursor-pointer">
                Close ×
            </button>
        </div>

        <div class="flex-1 min-h-0 w-full flex items-center justify-center" @click.stop>
            <img :src="currentLightbox?.url" :alt="currentLightbox?.alt || ''"
                class="max-h-[74vh] max-w-full border border-white/20 object-contain">
        </div>

        <div x-show="galleryItems.length > 1" @click.stop class="w-full max-w-xs flex items-center justify-center gap-3 pb-2">
            <button type="button" @click="prevLightbox()" aria-label="Previous photo"
                class="flex-1 border border-white/40 bg-black px-4 py-2.5 text-xs font-semibold uppercase tracking-widest text-white hover:bg-white hover:text-black cursor-pointer">
                ← Prev
            </button>
            <button type="button" @click="nextLightbox()" aria-label="Next photo"
                class="flex-1 border border-white/40 bg-black px-4 py-2.5 text-xs font-semibold uppercase tracking-widest text-white hover:bg-white hover:text-black cursor-pointer">
                Next →
            </button>
        </div>
    </div>

    {{-- Designed Footer: Wordmark + Verified Contact Lines Only --}}
    <footer class="py-14 sm:py-16 px-5 sm:px-8 editorial-alt">
        <div class="max-w-7xl mx-auto flex flex-col md:flex-row md:items-start justify-between gap-10 pb-10 hairline-b">
            <div class="space-y-3">
                <a href="#" class="wordmark inline-flex items-center gap-3" aria-label="{{ $project->business_name }}">
                    <svg class="h-8 w-8 shrink-0" viewBox="0 0 48 48" role="img" aria-hidden="true" xmlns="http://www.w3.org/2000/svg">
                        <rect x="2" y="2" width="44" height="44" fill="none" stroke="currentColor" stroke-width="1.25" opacity="0.35"/>
                        <rect x="6" y="6" width="36" height="36" fill="none" stroke="{{ $accentColor }}" stroke-width="1"/>
                        <text x="24" y="30" text-anchor="middle" fill="currentColor"
                            style="font-family: var(--font-display); font-weight: 600; font-size: {{ mb_strlen($initials) > 1 ? '15px' : '19px' }}; letter-spacing: 0.08em;">{{ $initials }}</text>
                    </svg>
                    <span class="font-display text-xl font-semibold tracking-wide" style="color: var(--text-ink);">{{ $project->business_name }}</span>
                </a>
            </div>

            <div class="grid grid-cols-1 sm:grid-cols-2 md:grid-cols-3 gap-x-10 gap-y-4 text-xs">
                @if (!empty($ccGlobal['phone']))
                    <div>
                        <p class="uppercase tracking-[0.2em] ink-muted text-[10px]">Phone</p>
                        <a href="tel:{{ preg_replace('/[^+\d]/', '', $ccGlobal['phone']) }}" class="mt-1 inline-block font-medium editorial-link">{{ $ccGlobal['phone'] }}</a>
                    </div>
                @endif
                @if (!empty($ccGlobal['email']))
                    <div>
                        <p class="uppercase tracking-[0.2em] ink-muted text-[10px]">Email</p>
                        <a href="mailto:{{ $ccGlobal['email'] }}" class="mt-1 inline-block font-medium editorial-link break-all">{{ $ccGlobal['email'] }}</a>
                    </div>
                @endif
                @if (!empty($ccGlobal['address']) || !empty($ccGlobal['city']))
                    <div>
                        <p class="uppercase tracking-[0.2em] ink-muted text-[10px]">Location</p>
                        <p class="mt-1 font-medium">{{ trim(($ccGlobal['address'] ?? '') . (!empty($ccGlobal['address']) && !empty($ccGlobal['city']) ? ', ' : '') . ($ccGlobal['city'] ?? '')) }}</p>
                    </div>
                @endif
                @if (!empty($ccGlobal['hours']))
                    <div>
                        <p class="uppercase tracking-[0.2em] ink-muted text-[10px]">Schedule</p>
                        <p class="mt-1 font-medium">{{ $ccGlobal['hours'] }}</p>
                    </div>
                @endif
                @if ($footerWebsite = $safeUrl($ccGlobal['website'] ?? null))
                    <div>
                        <p class="uppercase tracking-[0.2em] ink-muted text-[10px]">Website</p>
                        <a href="{{ $footerWebsite }}" target="_blank" rel="noopener noreferrer" class="mt-1 inline-block font-medium editorial-link">{{ parse_url($footerWebsite, PHP_URL_HOST) ?: 'Website' }} ↗</a>
                    </div>
                @endif
            </div>
        </div>

        <div class="max-w-7xl mx-auto pt-6 flex flex-wrap items-center justify-between gap-3 text-[11px] ink-muted">
            <span>© {{ date('Y') }} {{ $project->business_name }}</span>
            <span>Published exclusively from verified business information.</span>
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
