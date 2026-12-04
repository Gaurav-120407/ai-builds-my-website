<!DOCTYPE html>
<html lang="en" class="dark">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>@yield('title', 'Atelier AI — Bespoke Website Studio')</title>
    <link rel="icon" type="image/svg+xml" href="{{ asset('favicon.svg') }}">
    <link rel="icon" type="image/png" sizes="64x64" href="{{ asset('favicon.png') }}">
    <link rel="shortcut icon" href="{{ asset('favicon.ico') }}">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Cormorant+Garamond:ital,wght@0,600;0,700;1,600&family=Plus+Jakarta+Sans:wght@400;500;600;700&display=swap" rel="stylesheet">
    @include('partials.tailwind-config')
    <script src="https://cdn.tailwindcss.com"></script>
    <script>
        document.addEventListener('alpine:init', () => {
            Alpine.data('multiFileUploader', () => ({
                files: [],
                dragging: false,
                statusMessage: '',
                nextKey: 1,
                addFiles(fileList) {
                    if (!fileList || fileList.length === 0) {
                        this.syncInput();
                        return;
                    }
                    const existing = new Set(
                        this.files.map((item) => `${item.file.name}:${item.file.size}:${item.file.lastModified}`)
                    );
                    let added = 0;
                    for (const file of Array.from(fileList)) {
                        const dedupeKey = `${file.name}:${file.size}:${file.lastModified}`;
                        if (existing.has(dedupeKey)) {
                            continue;
                        }
                        existing.add(dedupeKey);
                        const dot = file.name.lastIndexOf('.');
                        const ext = dot !== -1 ? file.name.slice(dot + 1).toUpperCase() : 'FILE';
                        const isImage = file.type.startsWith('image/');
                        const kb = file.size / 1024;
                        const sizeLabel = kb >= 1024 ? `${(kb / 1024).toFixed(1)} MB` : `${Math.max(1, Math.round(kb))} KB`;
                        this.files.push({
                            id: this.nextKey++,
                            file,
                            name: file.name,
                            ext,
                            sizeLabel,
                            isImage,
                            previewUrl: isImage ? URL.createObjectURL(file) : null,
                        });
                        added++;
                    }
                    this.syncInput();
                    if (added > 0) {
                        this.statusMessage = `${this.files.length} file(s) ready to upload.`;
                    }
                },
                removeFile(id) {
                    const idx = this.files.findIndex((item) => item.id === id);
                    if (idx === -1) return;
                    const [removed] = this.files.splice(idx, 1);
                    if (removed.previewUrl) {
                        URL.revokeObjectURL(removed.previewUrl);
                    }
                    this.syncInput();
                    this.statusMessage = this.files.length
                        ? `Removed ${removed.name}. ${this.files.length} file(s) remaining.`
                        : `Removed ${removed.name}. No files selected.`;
                },
                clearAll() {
                    for (const item of this.files) {
                        if (item.previewUrl) {
                            URL.revokeObjectURL(item.previewUrl);
                        }
                    }
                    this.files = [];
                    this.syncInput();
                    this.statusMessage = 'All selected files cleared.';
                },
                syncInput() {
                    const input = this.$refs.fileInput;
                    if (!input || typeof DataTransfer === 'undefined') return;
                    const dt = new DataTransfer();
                    for (const item of this.files) {
                        dt.items.add(item.file);
                    }
                    input.files = dt.files;
                    if (this.files.length === 0) {
                        input.value = '';
                    }
                },
                handleDrop(event) {
                    this.dragging = false;
                    this.addFiles(event.dataTransfer?.files);
                },
                destroy() {
                    for (const item of this.files) {
                        if (item.previewUrl) {
                            URL.revokeObjectURL(item.previewUrl);
                        }
                    }
                },
            }));
        });
    </script>
    <script defer src="https://cdn.jsdelivr.net/npm/alpinejs@3.x.x/dist/cdn.min.js"></script>
    <style>
        .visually-hidden {
            position: absolute;
            clip-path: inset(50%);
            overflow: hidden;
            width: 1px;
            height: 1px;
            margin: -1px;
            padding: 0;
            border: 0;
            white-space: nowrap;
        }
        body {
            font-family: 'Plus Jakarta Sans', system-ui, sans-serif;
            background-color: #08080a;
            color: #f4efe6;
        }
        a:focus-visible,
        button:focus-visible,
        input:focus-visible,
        select:focus-visible,
        textarea:focus-visible {
            outline: 2px solid #e5c158;
            outline-offset: 2px;
        }
        .font-display {
            font-family: 'Cormorant Garamond', Georgia, serif;
        }
        .gold-gradient-text {
            background: linear-gradient(135deg, #f7e3a1 0%, #d4af37 50%, #aa8220 100%);
            -webkit-background-clip: text;
            -webkit-text-fill-color: transparent;
        }
        .gold-btn {
            background: linear-gradient(135deg, #ecd078 0%, #d4af37 55%, #b58c24 100%);
            color: #09090b;
            box-shadow: 0 10px 30px -8px rgba(212, 175, 55, 0.45);
        }
        .gold-btn:hover {
            background: linear-gradient(135deg, #f5dc8e 0%, #dfb943 55%, #c49a2b 100%);
            box-shadow: 0 14px 34px -6px rgba(212, 175, 55, 0.6);
        }
        .obsidian-card {
            background: linear-gradient(180deg, rgba(22, 22, 28, 0.96) 0%, rgba(14, 14, 18, 0.98) 100%);
            border: 1px solid rgba(212, 175, 55, 0.2);
            box-shadow: 0 24px 60px -20px rgba(0, 0, 0, 0.85);
        }
        .gold-divider {
            height: 1px;
            background: linear-gradient(90deg, transparent, rgba(212, 175, 55, 0.45), transparent);
        }
        .ambient-bg {
            background-image:
                radial-gradient(ellipse 65% 40% at 50% -10%, rgba(212, 175, 55, 0.14), transparent 70%),
                radial-gradient(circle at 85% 20%, rgba(212, 175, 55, 0.06), transparent 45%),
                linear-gradient(to bottom, #08080a, #0b0b0f);
        }
        [x-cloak] { display: none !important; }
    </style>
</head>
<body class="ambient-bg min-h-screen antialiased selection:bg-[#d4af37]/30 selection:text-[#f7e3a1]">
    <header class="sticky top-0 z-40 border-b border-[#d4af37]/20 bg-[#09090c]/85 backdrop-blur-xl">
        <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 min-h-18 py-3.5 flex items-center justify-between gap-4">
            <a href="{{ route('projects.index') }}" class="flex items-center gap-3 group rounded-xl focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[#e5c158]">
                <div class="relative h-10 w-10 rounded-xl border border-[#d4af37]/50 bg-gradient-to-br from-[#1f1b12] to-[#0c0c10] flex items-center justify-center shadow-[0_0_20px_rgba(212,175,55,0.2)] group-hover:border-[#e8c96d] transition">
                    <span class="font-display text-xl font-bold gold-gradient-text tracking-wider">A</span>
                </div>
                <div>
                    <span class="block font-display text-xl font-bold tracking-wide text-[#f6f0e4] leading-none">ATELIER <span class="gold-gradient-text">AI</span></span>
                    <span class="block text-[10px] uppercase tracking-[0.22em] text-[#a79f91] mt-1">AI Builds My Website</span>
                </div>
            </a>

            <div class="flex items-center gap-4 text-xs">
                <a href="{{ route('projects.index') }}" class="rounded-lg px-2 py-1 text-[#d6cfc2] hover:text-[#ecd078] font-medium tracking-wide transition focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[#e5c158]">
                    Studio Home
                </a>
                <span class="hidden sm:inline-flex items-center gap-2 rounded-full border border-[#d4af37]/30 bg-[#d4af37]/10 px-3.5 py-1.5 text-[11px] font-semibold text-[#ecd078]">
                    <span class="h-1.5 w-1.5 rounded-full bg-[#e5c158] shadow-[0_0_8px_#e5c158]"></span>
                    Verified-Facts Engine
                </span>
            </div>
        </div>
    </header>

    <main class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-8 sm:py-10">
        @if (session('success'))
            <div class="mb-6 rounded-xl border border-emerald-500/35 bg-emerald-950/50 px-4 py-3.5 text-sm text-emerald-200 flex items-center gap-3 shadow-lg">
                <span class="h-2 w-2 rounded-full bg-emerald-400 shrink-0"></span>
                <span>{{ session('success') }}</span>
            </div>
        @endif

        @if (session('info'))
            <div class="mb-6 rounded-xl border border-[#d4af37]/40 bg-[#1a160c]/80 px-4 py-3.5 text-sm text-[#f3dfb0] flex items-center gap-3">
                <span class="h-2 w-2 rounded-full bg-[#d4af37] shrink-0"></span>
                <span>{{ session('info') }}</span>
            </div>
        @endif

        @if (session('error'))
            <div class="mb-6 rounded-xl border border-rose-500/40 bg-rose-950/60 px-4 py-3.5 text-sm text-rose-200">
                {{ session('error') }}
            </div>
        @endif

        @if ($errors->any())
            <div class="mb-6 rounded-xl border border-rose-500/40 bg-rose-950/60 px-4 py-3.5 text-sm text-rose-200">
                <p class="font-semibold text-rose-100 mb-1">Please check the following:</p>
                <ul class="list-disc list-inside space-y-0.5 text-xs">
                    @foreach ($errors->all() as $error)
                        <li>{{ $error }}</li>
                    @endforeach
                </ul>
            </div>
        @endif

        @yield('content')
    </main>
</body>
</html>
