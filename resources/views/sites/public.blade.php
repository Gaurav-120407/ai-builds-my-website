@php
    $theme = is_array($theme ?? null) ? $theme : [];
    $preset = $theme['preset'] ?? 'modern';
    $layoutStyle = $theme['layout_style'] ?? match ($preset) {
        'bold' => 'bold_studio',
        'warm' => 'menu_atelier',
        'luxury' => 'editorial_split',
        'classic' => 'editorial_split',
        default => 'catalog_grid',
    };
    $fontPairing = $theme['font_pairing'] ?? match ($preset) {
        'bold' => 'bold_display',
        'warm' => 'warm_serif',
        'luxury', 'classic' => 'editorial',
        default => 'modern',
    };
    $isDark = in_array($preset, ['luxury', 'bold'], true);

    $normalizeHex = static function (?string $value, string $fallback): string {
        if (! is_string($value)) {
            return $fallback;
        }
        $trimmed = trim($value);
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

    $primaryColor = $normalizeHex($theme['primary_color'] ?? null, $isDark ? '#0f172a' : '#0f172a');
    $accentColor = $normalizeHex($theme['accent_color'] ?? null, $preset === 'luxury' ? '#d4af37' : '#0284c7');
    $secondaryColor = $normalizeHex($theme['secondary_color'] ?? null, $accentColor);

    $defaultSurface = match ($preset) {
        'luxury' => '#09090b',
        'bold' => '#0b1120',
        'warm' => '#fbf7f0',
        'classic' => '#fafafa',
        default => '#ffffff',
    };
    $defaultSurfaceAlt = match ($preset) {
        'luxury' => '#111115',
        'bold' => '#111827',
        'warm' => '#f3eadb',
        'classic' => '#f1f5f9',
        default => '#f8fafc',
    };
    $defaultCard = match ($preset) {
        'luxury' => '#16161b',
        'bold' => '#172033',
        'warm' => '#ffffff',
        'classic' => '#ffffff',
        default => '#ffffff',
    };

    $surfaceColor = $normalizeHex($theme['surface_color'] ?? null, $defaultSurface);
    $surfaceIsDark = $luminance($surfaceColor) < 0.35;
    $isDark = $surfaceIsDark;

    $surfaceAltColor = $normalizeHex($theme['surface_alt_color'] ?? null, $defaultSurfaceAlt);
    $cardColor = $normalizeHex($theme['card_color'] ?? null, $defaultCard);
    $textColor = $normalizeHex($theme['text_color'] ?? null, $isDark ? '#f8fafc' : '#0f172a');
    $mutedColor = $normalizeHex($theme['muted_color'] ?? null, $isDark ? '#cbd5e1' : '#475569');

    if ($contrastRatio($textColor, $surfaceColor) < 4.5) {
        $textColor = $bestTextOn($surfaceColor);
    }
    if ($contrastRatio($mutedColor, $surfaceColor) < 4.0) {
        $mutedColor = $isDark ? '#cbd5e1' : '#475569';
    }

    $accentBtnText = $bestTextOn($accentColor);
    $primaryBtnText = $bestTextOn($primaryColor);

    // Ensure accent text used directly as labels/numbers on surfaces meets WCAG readability
    $accentReadable = $contrastRatio($accentColor, $surfaceColor) >= 4.2
        ? $accentColor
        : ($isDark ? '#f8fafc' : $primaryColor);
    $accentCardReadable = $contrastRatio($accentColor, $cardColor) >= 4.2
        ? $accentColor
        : ($luminance($cardColor) < 0.35 ? '#f8fafc' : $primaryColor);

    $googleFontsHref = match ($fontPairing) {
        'geometric' => 'https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&family=JetBrains+Mono:wght@500;700&family=Space+Grotesk:wght@500;700&display=swap',
        'warm_serif' => 'https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;500;700&family=Fraunces:opsz,wght@9..144,600;9..144,700&display=swap',
        'editorial' => 'https://fonts.googleapis.com/css2?family=Cormorant+Garamond:wght@600;700&family=Plus+Jakarta+Sans:wght@400;500;600;700&display=swap',
        'bold_display' => 'https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700&family=Syne:wght@600;700;800&display=swap',
        default => 'https://fonts.googleapis.com/css2?family=Outfit:wght@500;600;700;800&family=Plus+Jakarta+Sans:wght@400;500;600;700&display=swap',
    };

    $fontDisplayStack = match ($fontPairing) {
        'geometric' => "'Space Grotesk', system-ui, sans-serif",
        'warm_serif' => "'Fraunces', Georgia, serif",
        'editorial' => "'Cormorant Garamond', Georgia, serif",
        'bold_display' => "'Syne', system-ui, sans-serif",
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

    $galleryLightboxData = $galleryPhotos->map(fn ($p) => [
        'url' => route('assets.show', $p),
        'alt' => $p->caption ?: $project->business_name,
    ])->values();

    $initial = mb_strtoupper(mb_substr(trim($project->business_name ?: 'B'), 0, 1));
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
        . '<rect x="3" y="3" width="58" height="58" rx="13" fill="none" stroke="' . $accentColor . '" stroke-width="2.5"/>'
        . '<text x="32" y="42" text-anchor="middle" font-family="Georgia,serif" font-weight="700" font-size="30" fill="' . $primaryBtnText . '">'
        . htmlspecialchars($initial, ENT_QUOTES, 'UTF-8')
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

    $cardRadiusClass = match ($layoutStyle) {
        'bento_tech' => 'rounded-2xl',
        'menu_atelier' => 'rounded-3xl',
        'bold_studio' => 'rounded-lg',
        'catalog_grid' => 'rounded-2xl',
        default => 'rounded-2xl',
    };
    $btnRadiusClass = match ($layoutStyle) {
        'menu_atelier' => 'rounded-full',
        'bold_studio' => 'rounded-lg uppercase tracking-wider',
        'bento_tech' => 'rounded-xl',
        default => 'rounded-xl',
    };
    $sectionLabels = match ($layoutStyle) {
        'bento_tech' => ['about' => 'Architecture & Story', 'services' => 'Platform & Plans', 'gallery' => 'Product Views', 'contact' => 'Connect'],
        'menu_atelier' => ['about' => 'Our Craft', 'services' => 'Menu & Selections', 'gallery' => 'In the Frame', 'contact' => 'Reservations & Orders'],
        'catalog_grid' => ['about' => 'Brand Story', 'services' => 'Catalog & Services', 'gallery' => 'Lookbook', 'contact' => 'Store & Support'],
        'bold_studio' => ['about' => 'The Studio', 'services' => 'Programs & Rates', 'gallery' => 'Highlights', 'contact' => 'Book & Visit'],
        default => ['about' => 'Story & Identity', 'services' => 'Curated Offerings', 'gallery' => 'Visual Showcase', 'contact' => 'Visit & Connect'],
    };
@endphp
<!DOCTYPE html>
<html lang="en" class="scroll-smooth">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="theme-color" content="{{ $surfaceColor }}">
    <link rel="icon" type="image/svg+xml" href="{{ $faviconDataUri }}">
    <title>{{ $project->business_name }}</title>
    <meta name="description" content="{{ $hero?->content['subheadline'] ?? $project->business_name }}">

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
            --surface-tint: color-mix(in oklab, var(--brand-accent) 11%, var(--surface-bg));
            --secondary-tint: color-mix(in oklab, var(--brand-secondary) 10%, var(--surface-bg));
            --border-ink: color-mix(in oklab, var(--text-ink) 13%, transparent);
            --border-accent: color-mix(in oklab, var(--brand-accent) 36%, transparent);
            --nav-bg: color-mix(in oklab, var(--surface-bg) 86%, transparent);
            --font-display: {!! $fontDisplayStack !!};
            --font-body: {!! $fontBodyStack !!};
        }

        body {
            background-color: var(--surface-bg);
            color: var(--text-ink);
            font-family: var(--font-body);
        }

        .font-display {
            font-family: var(--font-display);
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
            .accent-btn,
            .accent-badge {
                color: contrast-color(var(--brand-accent));
            }
        }

        .accent-badge {
            background-color: var(--brand-accent);
            color: var(--accent-ink);
        }

        .primary-panel {
            background-color: var(--brand-primary);
            color: var(--primary-ink);
        }

        .accent-rule {
            height: 1px;
            background: linear-gradient(90deg, var(--brand-accent), color-mix(in oklab, var(--brand-secondary) 45%, transparent));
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
            opacity: 0;
            transform: translateY(14px);
            transition: opacity 550ms ease, transform 550ms ease;
        }

        .reveal.is-visible {
            opacity: 1;
            transform: translateY(0);
        }

        @media (prefers-reduced-motion: reduce) {
            .reveal {
                opacity: 1;
                transform: none;
                transition: none;
            }
        }

        [x-cloak] {
            display: none !important;
        }
    </style>
</head>
<body class="antialiased selection:bg-sky-500/20"
    data-layout="{{ $layoutStyle }}"
    data-preset="{{ $preset }}"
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
        <div class="primary-panel text-xs font-semibold py-2 px-4 text-center flex items-center justify-center gap-4 border-b" style="border-color: var(--border-accent);">
            <span>Live Preview · Status: {{ str_replace('_', ' ', ucfirst($project->status)) }}</span>
            <a href="{{ route('projects.editor', $project) }}" class="underline font-bold rounded px-1.5 py-0.5 focus-visible:outline-none focus-visible:ring-2" style="color: var(--primary-ink);">← Return to Studio Editor</a>
        </div>
    @endif

    {{-- Top Navigation --}}
    <nav class="sticky top-0 z-30 backdrop-blur-xl site-nav">
        <div class="max-w-6xl mx-auto px-4 sm:px-6 min-h-18 py-3.5 flex items-center justify-between gap-4">
            <a href="#" class="flex items-center gap-3 group min-w-0 rounded-lg focus-visible:outline-none focus-visible:ring-2">
                <span class="shrink-0 inline-flex h-9 w-9 items-center justify-center {{ $layoutStyle === 'menu_atelier' ? 'rounded-full' : 'rounded-lg' }} font-display text-lg font-bold tracking-wider accent-badge shadow-sm">
                    {{ $initial }}
                </span>
                <span class="truncate font-display text-lg sm:text-xl font-bold tracking-tight" style="color: var(--text-ink);">
                    {{ $project->business_name }}
                </span>
            </a>

            <div class="hidden md:flex items-center gap-7 text-xs uppercase tracking-[0.15em] font-semibold ink-muted">
                @if ($about && (!empty($about->content['story']) || !empty($about->content['highlights'])))
                    <a href="#about" class="rounded px-1 py-0.5 transition hover:opacity-80" style="color: inherit;">About</a>
                @endif
                @if ($services && !empty($services->content['items']))
                    <a href="#services" class="rounded px-1 py-0.5 transition hover:opacity-80" style="color: inherit;">Offerings</a>
                @endif
                @if ($galleryPhotos->isNotEmpty())
                    <a href="#gallery" class="rounded px-1 py-0.5 transition hover:opacity-80" style="color: inherit;">Gallery</a>
                @endif
                @if ($contact)
                    <a href="#contact" class="rounded px-1 py-0.5 transition hover:opacity-80" style="color: inherit;">Contact</a>
                @endif
            </div>

            <div class="flex items-center gap-2">
                @if ($contact && !empty($contact->content['phone']))
                    <a href="tel:{{ preg_replace('/[^+\d]/', '', $contact->content['phone']) }}"
                        class="hidden sm:inline-flex accent-btn {{ $btnRadiusClass }} px-5 py-2 text-xs font-bold tracking-wide transition shadow-sm hover:opacity-90">
                        {{ $contact->content['phone'] }}
                    </a>
                @elseif ($contact)
                    <a href="#contact"
                        class="hidden sm:inline-flex accent-btn {{ $btnRadiusClass }} px-5 py-2 text-xs font-bold tracking-wide transition shadow-sm hover:opacity-90">
                        Get in Touch
                    </a>
                @endif

                <button type="button" x-ref="mobileMenuButton"
                    @click="mobileMenu ? closeMobileMenu(false) : openMobileMenu()"
                    aria-label="Toggle Menu"
                    :aria-expanded="mobileMenu.toString()"
                    aria-controls="mobile-menu-drawer"
                    class="md:hidden rounded-lg border px-3 py-1.5 text-xs font-semibold cursor-pointer"
                    style="border-color: var(--border-ink); background-color: var(--card-bg); color: var(--text-ink);">
                    <span x-text="mobileMenu ? '✕' : '☰'"></span>
                </button>
            </div>
        </div>

        {{-- Mobile Drawer --}}
        <div id="mobile-menu-drawer" x-ref="mobileDrawer" x-show="mobileMenu" x-cloak
            role="dialog" aria-modal="true" aria-label="Site navigation"
            @keydown.tab="trapMenuFocus($event)"
            class="md:hidden border-t px-4 py-4 space-y-2 text-xs uppercase tracking-widest font-semibold"
            style="border-color: var(--border-ink); background-color: var(--surface-bg); color: var(--text-ink);">
            <div class="flex items-center justify-between pb-2 border-b" style="border-color: var(--border-ink);">
                <span class="text-[11px] font-bold ink-muted">Navigation</span>
                <button type="button" @click="closeMobileMenu(true)" aria-label="Close navigation menu"
                    class="rounded-lg border px-2.5 py-1 text-xs font-bold cursor-pointer"
                    style="border-color: var(--border-ink); color: var(--text-ink);">
                    Close ✕
                </button>
            </div>
            @if ($about && (!empty($about->content['story']) || !empty($about->content['highlights'])))
                <a href="#about" @click="closeMobileMenu(false)" class="block rounded-lg px-2 py-2 hover:opacity-80">About</a>
            @endif
            @if ($services && !empty($services->content['items']))
                <a href="#services" @click="closeMobileMenu(false)" class="block rounded-lg px-2 py-2 hover:opacity-80">Offerings</a>
            @endif
            @if ($galleryPhotos->isNotEmpty())
                <a href="#gallery" @click="closeMobileMenu(false)" class="block rounded-lg px-2 py-2 hover:opacity-80">Gallery</a>
            @endif
            @if ($contact)
                <a href="#contact" @click="closeMobileMenu(false)" class="block rounded-lg px-2 py-2 hover:opacity-80">Contact</a>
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
                $heroHighlights = collect($about?->content['highlights'] ?? [])->take(3)->values();
                $heroBackdrop = match ($layoutStyle) {
                    'bento_tech' => 'background: radial-gradient(ellipse 68% 58% at 82% 14%, color-mix(in oklab, var(--brand-accent) 18%, transparent), transparent 65%), radial-gradient(ellipse 52% 48% at 15% 88%, color-mix(in oklab, var(--brand-secondary) 14%, transparent), transparent 68%), var(--surface-bg);',
                    'menu_atelier' => 'background: radial-gradient(circle at 78% 22%, var(--surface-tint), transparent 58%), var(--surface-bg);',
                    'bold_studio' => 'background: linear-gradient(135deg, var(--surface-bg) 0%, var(--surface-tint) 100%);',
                    'catalog_grid' => 'background: linear-gradient(180deg, var(--surface-tint) 0%, var(--surface-bg) 100%);',
                    default => 'background: radial-gradient(ellipse 65% 55% at 75% 15%, var(--surface-tint), transparent 65%), var(--surface-bg);',
                };
            @endphp
            <section class="relative overflow-hidden py-14 sm:py-24 border-b" style="{{ $heroBackdrop }} border-color: var(--border-ink);">
                @if ($layoutStyle === 'bento_tech')
                    <div class="pointer-events-none absolute inset-0 opacity-[0.06]"
                        style="background-image: radial-gradient(var(--brand-accent) 1px, transparent 1px); background-size: 28px 28px;"></div>
                @endif

                <div class="relative max-w-6xl mx-auto px-4 sm:px-6">
                    <div class="grid grid-cols-1 lg:grid-cols-12 gap-10 lg:gap-12 items-center">
                        <div class="lg:col-span-7 space-y-6">
                            @if (!empty($hc['badge']) || $heroCity)
                                <div class="inline-flex items-center gap-2.5 px-3.5 py-1.5 rounded-full text-xs font-bold uppercase tracking-[0.18em] border"
                                    style="background-color: var(--surface-tint); border-color: var(--border-accent); color: var(--accent-readable);">
                                    <span class="h-1.5 w-1.5 rounded-full" style="background-color: var(--brand-accent);"></span>
                                    <span>{{ $hc['badge'] ?: $heroCity }}</span>
                                </div>
                            @endif

                            <h1 class="font-display {{ $layoutStyle === 'bold_studio' ? 'text-4xl sm:text-6xl font-extrabold tracking-tight' : 'text-4xl sm:text-5xl lg:text-[3.5rem] font-bold leading-[1.08] tracking-tight' }}" style="color: var(--text-ink);">
                                {{ $hc['headline'] ?: $project->business_name }}
                            </h1>

                            @if (!empty($hc['subheadline']))
                                <p class="text-base sm:text-lg ink-muted max-w-2xl leading-relaxed">
                                    {{ $hc['subheadline'] }}
                                </p>
                            @endif

                            <div class="pt-2 flex flex-wrap items-center gap-3.5">
                                @if (!empty($hc['cta_text']))
                                    <a href="{{ $hc['cta_target'] ?? '#contact' }}"
                                        class="accent-btn {{ $btnRadiusClass }} px-7 py-3.5 text-sm font-bold tracking-wide shadow-md transition hover:opacity-95 hover:-translate-y-0.5">
                                        {{ $hc['cta_text'] }}
                                    </a>
                                @endif
                                @if ($services && !empty($services->content['items']))
                                    <a href="#services"
                                        class="{{ $btnRadiusClass }} border px-6 py-3.5 text-sm font-semibold transition hover:opacity-90"
                                        style="background-color: var(--card-bg); border-color: var(--border-ink); color: var(--text-ink);">
                                        {{ $layoutStyle === 'menu_atelier' ? 'Explore Menu →' : ($layoutStyle === 'catalog_grid' ? 'Browse Catalog →' : 'Explore Offerings →') }}
                                    </a>
                                @endif
                            </div>

                            @if ($heroCity || $heroHours)
                                <div class="pt-4 flex flex-wrap items-center gap-x-6 gap-y-2 text-xs ink-muted border-t" style="border-color: var(--border-ink);">
                                    @if ($heroCity)
                                        <span class="inline-flex items-center gap-1.5">
                                            <span class="h-1.5 w-1.5 rounded-full" style="background-color: var(--brand-accent)"></span>
                                            {{ $heroCity }}
                                        </span>
                                    @endif
                                    @if ($heroHours)
                                        <span class="inline-flex items-center gap-1.5">
                                            <span class="h-1.5 w-1.5 rounded-full" style="background-color: var(--brand-secondary)"></span>
                                            {{ $heroHours }}
                                        </span>
                                    @endif
                                </div>
                            @endif
                        </div>

                        <div class="lg:col-span-5">
                            @if ($coverPhoto)
                                <div class="relative">
                                    @if ($layoutStyle === 'bold_studio')
                                        <div class="absolute -bottom-3 -right-3 inset-x-3 top-3 rounded-xl pointer-events-none" style="background-color: var(--brand-accent); opacity: 0.28;"></div>
                                    @elseif ($layoutStyle === 'editorial_split')
                                        <div class="absolute -inset-3 rounded-2xl border opacity-45 pointer-events-none" style="border-color: var(--brand-accent);"></div>
                                    @endif
                                    <img src="{{ route('assets.show', $coverPhoto) }}" alt="{{ $project->business_name }}" fetchpriority="high"
                                        class="relative w-full aspect-[4/3] sm:h-[400px] object-cover {{ $cardRadiusClass }} shadow-2xl border"
                                        style="border-color: var(--border-ink);">
                                </div>
                            @elseif ($layoutStyle === 'bento_tech' && $heroHighlights->isNotEmpty())
                                <div class="grid grid-cols-1 gap-3">
                                    <div class="primary-panel rounded-2xl p-6 shadow-xl border" style="border-color: var(--border-accent);">
                                        <div class="flex items-center justify-between gap-4 mb-4">
                                            <span class="h-12 w-12 rounded-xl accent-badge flex items-center justify-center font-display text-2xl font-bold">{{ $initial }}</span>
                                            @if ($heroCity)
                                                <span class="text-[11px] uppercase tracking-[0.18em] font-semibold opacity-80">{{ $heroCity }}</span>
                                            @endif
                                        </div>
                                        <p class="font-display text-xl font-bold">{{ $project->business_name }}</p>
                                    </div>
                                    @foreach ($heroHighlights as $idx => $hl)
                                        <div class="surface-card rounded-2xl p-4 flex items-center gap-3 shadow-sm">
                                            <span class="h-7 w-7 shrink-0 rounded-lg accent-badge text-xs font-bold flex items-center justify-center">0{{ $idx + 1 }}</span>
                                            <p class="text-xs font-semibold leading-snug">{{ $hl }}</p>
                                        </div>
                                    @endforeach
                                </div>
                            @else
                                <div class="relative {{ $cardRadiusClass }} p-8 sm:p-10 shadow-xl surface-card">
                                    <div class="flex flex-col items-center text-center space-y-4">
                                        <div class="h-20 w-20 {{ $layoutStyle === 'menu_atelier' ? 'rounded-full' : 'rounded-2xl' }} flex items-center justify-center font-display text-4xl font-bold accent-badge shadow-md">
                                            {{ $initial }}
                                        </div>
                                        <div class="accent-rule w-24"></div>
                                        <p class="font-display text-2xl font-bold" style="color: var(--text-ink);">{{ $project->business_name }}</p>
                                        @if ($heroCity)
                                            <p class="text-xs font-bold uppercase tracking-[0.22em] accent-card-label">{{ $heroCity }}</p>
                                        @endif
                                        @if (!empty($contact?->content['phone']))
                                            <p class="text-sm font-semibold pt-1" style="color: var(--text-ink);">{{ $contact->content['phone'] }}</p>
                                        @endif
                                    </div>
                                </div>
                            @endif
                        </div>
                    </div>
                </div>
            </section>

        @elseif ($section->section_key === 'about')
            @php $ac = $section->content ?? []; @endphp
            @if (!empty($ac['story']) || !empty($ac['highlights']))
                <section id="about" class="reveal py-16 sm:py-24">
                    <div class="max-w-6xl mx-auto px-4 sm:px-6 grid grid-cols-1 lg:grid-cols-12 gap-10 items-start">
                        <div class="lg:col-span-4 space-y-3">
                            <p class="text-xs font-bold uppercase tracking-[0.22em] accent-label">{{ $sectionLabels['about'] }}</p>
                            <h2 class="font-display text-3xl sm:text-4xl font-bold leading-tight" style="color: var(--text-ink);">{{ $ac['heading'] ?: 'About Us' }}</h2>
                            <div class="w-14 h-[3px] rounded-full" style="background-color: var(--brand-accent)"></div>
                        </div>

                        <div class="lg:col-span-8 space-y-8">
                            @if (!empty($ac['story']))
                                <p class="text-base sm:text-lg leading-relaxed ink-muted">{{ $ac['story'] }}</p>
                            @endif

                            @if (!empty($ac['highlights']))
                                <div class="grid grid-cols-1 {{ $layoutStyle === 'bento_tech' ? 'sm:grid-cols-3' : 'sm:grid-cols-2' }} gap-4">
                                    @foreach ($ac['highlights'] as $idx => $highlight)
                                        <div class="surface-card {{ $cardRadiusClass }} p-5 flex items-start gap-3.5 shadow-sm {{ $layoutStyle === 'bold_studio' ? 'border-l-4' : '' }}"
                                            @if ($layoutStyle === 'bold_studio') style="border-left-color: var(--brand-accent);" @endif>
                                            <span class="font-display text-lg font-bold leading-none accent-card-label pt-0.5">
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
            @php
                $sc = $section->content ?? [];
                $servicesGridClass = match ($layoutStyle) {
                    'menu_atelier', 'bold_studio' => 'grid-cols-1 md:grid-cols-2 gap-6',
                    default => 'grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-5 subgrid-cards',
                };
            @endphp
            <section id="services" class="reveal py-16 sm:py-24 surface-alt border-y">
                <div class="max-w-6xl mx-auto px-4 sm:px-6 space-y-12">
                    <div class="flex flex-col sm:flex-row sm:items-end justify-between gap-4">
                        <div class="space-y-2">
                            <p class="text-xs font-bold uppercase tracking-[0.22em] accent-label">{{ $sectionLabels['services'] }}</p>
                            <h2 class="font-display text-3xl sm:text-4xl font-bold" style="color: var(--text-ink);">{{ $sc['heading'] ?: 'Services & Pricing' }}</h2>
                        </div>
                        @if (!empty($sc['subtitle']))
                            <p class="text-sm ink-muted max-w-md">{{ $sc['subtitle'] }}</p>
                        @endif
                    </div>

                    <div class="grid {{ $servicesGridClass }}">
                        @foreach ($sc['items'] as $idx => $item)
                            @if ($layoutStyle === 'menu_atelier')
                                <div class="surface-card {{ $cardRadiusClass }} p-6 shadow-sm flex flex-col justify-between gap-3 hover:-translate-y-0.5">
                                    <div class="flex items-start justify-between gap-4 border-b pb-3" style="border-color: var(--border-ink);">
                                        <h3 class="font-display text-xl font-bold leading-snug">{{ $item['name'] ?? '' }}</h3>
                                        @if (!empty($item['price']))
                                            <span class="shrink-0 rounded-full px-3.5 py-1 text-xs font-bold tracking-wide accent-badge">
                                                {{ $item['price'] }}
                                            </span>
                                        @endif
                                    </div>
                                    @if (!empty($item['description']))
                                        <p class="text-sm ink-muted leading-relaxed">{{ $item['description'] }}</p>
                                    @endif
                                </div>
                            @elseif ($layoutStyle === 'bold_studio')
                                <div class="surface-card {{ $cardRadiusClass }} p-6 shadow-sm flex items-start gap-4 hover:-translate-y-0.5">
                                    <span class="shrink-0 h-10 w-10 rounded-lg accent-badge font-display text-sm font-bold flex items-center justify-center">
                                        {{ str_pad((string) ($idx + 1), 2, '0', STR_PAD_LEFT) }}
                                    </span>
                                    <div class="flex-1 min-w-0 space-y-2">
                                        <div class="flex flex-wrap items-center justify-between gap-2">
                                            <h3 class="font-display text-xl font-bold leading-snug">{{ $item['name'] ?? '' }}</h3>
                                            @if (!empty($item['price']))
                                                <span class="text-sm font-bold accent-card-label">{{ $item['price'] }}</span>
                                            @endif
                                        </div>
                                        @if (!empty($item['description']))
                                            <p class="text-sm ink-muted leading-relaxed">{{ $item['description'] }}</p>
                                        @endif
                                    </div>
                                </div>
                            @else
                                <div class="group surface-card {{ $cardRadiusClass }} p-6 shadow-sm hover:-translate-y-0.5 subgrid-card">
                                    <div class="flex items-start justify-between gap-3">
                                        <div class="space-y-1">
                                            @if ($layoutStyle === 'bento_tech')
                                                <span class="block text-[11px] font-bold uppercase tracking-widest accent-card-label">{{ str_pad((string) ($idx + 1), 2, '0', STR_PAD_LEFT) }}</span>
                                            @endif
                                            <h3 class="font-display text-xl font-bold leading-snug">{{ $item['name'] ?? '' }}</h3>
                                        </div>
                                        @if (!empty($item['price']))
                                            <span class="shrink-0 rounded-full px-3 py-1 text-xs font-bold tracking-wide accent-badge">
                                                {{ $item['price'] }}
                                            </span>
                                        @endif
                                    </div>
                                    <div>
                                        @if (!empty($item['description']))
                                            <p class="text-sm ink-muted leading-relaxed">{{ $item['description'] }}</p>
                                        @endif
                                    </div>
                                    <div class="accent-rule opacity-35 group-hover:opacity-90 transition"></div>
                                </div>
                            @endif
                        @endforeach
                    </div>
                </div>
            </section>

        @elseif ($section->section_key === 'gallery' && $galleryPhotos->isNotEmpty())
            @php $gc = $section->content ?? []; @endphp
            <section id="gallery" class="reveal py-16 sm:py-24">
                <div class="max-w-6xl mx-auto px-4 sm:px-6 space-y-10">
                    <div class="space-y-2">
                        <p class="text-xs font-bold uppercase tracking-[0.22em] accent-label">{{ $sectionLabels['gallery'] }}</p>
                        <h2 class="font-display text-3xl sm:text-4xl font-bold" style="color: var(--text-ink);">{{ $gc['heading'] ?: 'Gallery' }}</h2>
                        @if (!empty($gc['subtitle']))
                            <p class="text-sm ink-muted">{{ $gc['subtitle'] }}</p>
                        @endif
                    </div>

                    <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-4">
                        @foreach ($galleryPhotos as $idx => $photo)
                            @php
                                $photoUrl = route('assets.show', $photo);
                                $isFeaturedTile = $idx === 0 && $galleryPhotos->count() >= 3 && in_array($layoutStyle, ['editorial_split', 'menu_atelier', 'bold_studio'], true);
                            @endphp
                            <button type="button" @click="openLightbox({{ $idx }})"
                                aria-label="View photo {{ $idx + 1 }} of {{ $galleryPhotos->count() }}"
                                class="group relative {{ $cardRadiusClass }} overflow-hidden surface-card shadow-md cursor-pointer {{ $isFeaturedTile ? 'sm:col-span-2 lg:row-span-2 min-h-[280px]' : '' }}">
                                <img src="{{ $photoUrl }}" alt="{{ $photo->caption ?: $project->business_name }}" loading="lazy"
                                    class="w-full {{ $isFeaturedTile ? 'h-full min-h-[320px] max-h-[540px]' : 'aspect-[4/3]' }} object-cover group-hover:scale-105 transition duration-500">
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
            @endphp
            <section id="contact" class="reveal py-16 sm:py-24 surface-alt border-t">
                <div class="max-w-6xl mx-auto px-4 sm:px-6">
                    <div class="{{ $cardRadiusClass }} surface-card p-8 sm:p-12 shadow-xl grid grid-cols-1 lg:grid-cols-12 gap-10 items-center">
                        <div class="lg:col-span-7 space-y-6">
                            <div class="space-y-2">
                                <p class="text-xs font-bold uppercase tracking-[0.22em] accent-card-label">{{ $sectionLabels['contact'] }}</p>
                                <h2 class="font-display text-3xl sm:text-4xl font-bold">{{ $cc['heading'] ?: 'Visit or Contact Us' }}</h2>
                            </div>

                            <div class="grid grid-cols-1 sm:grid-cols-2 gap-6 text-sm pt-2">
                                @if (!empty($cc['phone']))
                                    <div>
                                        <p class="text-[11px] font-bold uppercase tracking-[0.18em] ink-muted">Phone</p>
                                        <div class="mt-1.5 flex items-center gap-2 flex-wrap">
                                            <a href="tel:{{ preg_replace('/[^+\d]/', '', $cc['phone']) }}" class="text-base font-bold underline decoration-2 underline-offset-4" style="color: var(--text-ink);">
                                                {{ $cc['phone'] }}
                                            </a>
                                            <button type="button" @click="navigator.clipboard?.writeText(@js($cc['phone'])); copied = true; setTimeout(() => copied = false, 1800)"
                                                class="text-[11px] px-2 py-0.5 rounded border ink-muted cursor-pointer"
                                                style="border-color: var(--border-ink);">
                                                <span x-text="copied ? 'Copied' : 'Copy'"></span>
                                            </button>
                                        </div>
                                    </div>
                                @endif

                                @if (!empty($cc['email']))
                                    <div>
                                        <p class="text-[11px] font-bold uppercase tracking-[0.18em] ink-muted">Email</p>
                                        <a href="mailto:{{ $cc['email'] }}" class="mt-1.5 inline-block text-base font-bold underline decoration-2 underline-offset-4 break-all" style="color: var(--text-ink);">
                                            {{ $cc['email'] }}
                                        </a>
                                    </div>
                                @endif

                                @if ($hasLocation)
                                    <div>
                                        <p class="text-[11px] font-bold uppercase tracking-[0.18em] ink-muted">Location</p>
                                        <p class="mt-1.5 text-base leading-relaxed">{{ trim(($cc['address'] ?? '') . (!empty($cc['address']) && !empty($cc['city']) ? ', ' : '') . ($cc['city'] ?? '')) }}</p>
                                    </div>
                                @endif

                                @if (!empty($cc['hours']))
                                    <div>
                                        <p class="text-[11px] font-bold uppercase tracking-[0.18em] ink-muted">Hours</p>
                                        <p class="mt-1.5 text-base leading-relaxed">{{ $cc['hours'] }}</p>
                                    </div>
                                @endif
                            </div>
                        </div>

                        <div class="lg:col-span-5 {{ $cardRadiusClass }} border p-6 sm:p-7 space-y-3"
                            style="background-color: var(--surface-bg); border-color: var(--border-ink); color: var(--text-ink);">
                            <p class="text-xs font-bold uppercase tracking-[0.18em] accent-label">Direct Actions</p>

                            @if (!empty($cc['phone']))
                                <a href="tel:{{ preg_replace('/[^+\d]/', '', $cc['phone']) }}"
                                    class="w-full inline-flex items-center justify-center {{ $btnRadiusClass }} px-5 py-3 text-xs font-bold tracking-wide transition hover:opacity-90 accent-btn">
                                    Call {{ $cc['phone'] }}
                                </a>
                            @endif

                            @if (!empty($cc['email']))
                                <a href="mailto:{{ $cc['email'] }}"
                                    class="w-full inline-flex items-center justify-center {{ $btnRadiusClass }} border px-5 py-3 text-xs font-semibold transition hover:opacity-85"
                                    style="border-color: var(--border-accent); background-color: var(--card-bg); color: var(--text-ink);">
                                    Send an Email
                                </a>
                            @endif

                            @if ($mapsHref)
                                <a href="{{ $mapsHref }}" target="_blank" rel="noopener noreferrer"
                                    class="w-full inline-flex items-center justify-center {{ $btnRadiusClass }} border px-5 py-3 text-xs font-semibold transition hover:opacity-85"
                                    style="border-color: var(--border-ink); background-color: var(--card-bg); color: var(--text-ink);">
                                    Directions on Google Maps ↗
                                </a>
                            @endif

                            @if ($websiteHref || !empty($cc['social_links']))
                                <div class="pt-3 border-t flex flex-wrap gap-2" style="border-color: var(--border-ink);">
                                    @if ($websiteHref)
                                        <a href="{{ $websiteHref }}" target="_blank" rel="noopener noreferrer"
                                            class="rounded-lg border px-3 py-1.5 text-xs font-semibold hover:opacity-85"
                                            style="border-color: var(--border-ink); color: var(--text-ink);">Official Website ↗</a>
                                    @endif
                                    @foreach ($cc['social_links'] ?? [] as $social)
                                        @if ($socialHref = $safeUrl($social))
                                            <a href="{{ $socialHref }}" target="_blank" rel="noopener noreferrer"
                                                class="rounded-lg border px-3 py-1.5 text-xs font-semibold hover:opacity-85"
                                                style="border-color: var(--border-ink); color: var(--text-ink);">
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
            <span class="text-xs font-semibold text-white/90" x-text="galleryItems.length ? ((lightboxIndex + 1) + ' / ' + galleryItems.length) : ''"></span>
            <button type="button" x-ref="lightboxClose" @click="closeLightbox()"
                class="rounded-full border border-white/30 bg-black/75 px-4 py-2 text-xs font-bold text-white hover:bg-black cursor-pointer">
                Close ✕
            </button>
        </div>

        <div class="flex-1 min-h-0 w-full flex items-center justify-center" @click.stop>
            <img :src="currentLightbox?.url" :alt="currentLightbox?.alt || ''"
                class="max-h-[70vh] max-w-full rounded-2xl border border-white/20 shadow-2xl object-contain">
        </div>

        <div x-show="galleryItems.length > 1" @click.stop class="w-full max-w-xs flex items-center justify-center gap-3 pb-2">
            <button type="button" @click="prevLightbox()" aria-label="Previous photo"
                class="flex-1 rounded-full border border-white/30 bg-black/75 px-4 py-2.5 text-xs font-bold text-white hover:bg-black cursor-pointer">
                ← Prev
            </button>
            <button type="button" @click="nextLightbox()" aria-label="Next photo"
                class="flex-1 rounded-full border border-white/30 bg-black/75 px-4 py-2.5 text-xs font-bold text-white hover:bg-black cursor-pointer">
                Next →
            </button>
        </div>
    </div>

    <footer class="py-10 text-center text-xs ink-muted">
        <div class="accent-rule max-w-md mx-auto mb-6"></div>
        <p class="font-display text-base font-semibold" style="color: var(--text-ink);">{{ $project->business_name }}</p>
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
