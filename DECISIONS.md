# Engineering & Product Decisions (`DECISIONS.md`)

## 1. Key Architectural Choices

### Two-Stage AI Pipeline (Research -> Strict JSON Fact Extraction)
- **Choice:** Separated web search (`GeminiService::researchBusiness` with `googleSearch` tool) from structured fact extraction (`GeminiService::analyzeAndExtractFacts` with `responseMimeType: application/json` + multimodal PDF/image `inlineData`).
- **Why:** Mixing live search tools with strict JSON schema output in one call can be brittle, whereas separating them creates an auditable `raw_research` trail in MySQL and lets us combine web research, scraped websites, and uploaded PDFs/images into a single deterministic fact-checking pass.

### Mandatory Clarification Gate ("Golden Rule" Enforcement)
- **Choice:** Added an explicit `needs_clarification` state and `/projects/{id}/clarify` screen before generating website copy whenever there are 2+ candidate businesses, conflicting facts across sources, blocked social links, or missing essential details—paired with source provenance tags per field and a collapsible raw research/citation drawer.
- **Why:** Prompting an LLM alone ("don't hallucinate") is not enough when inputs disagree or scraping fails. Making ambiguity a first-class UI step—and deterministically enforcing `contact`, `services`, and valid photo IDs directly from `verified_facts` in `WebsiteBuilderService::enforceVerifiedSectionContent()`—guarantees zero invented phone numbers, emails, addresses, or fake services ever reach the published site.

### Direct Multimodal PDF/Image Reading via Gemini
- **Choice:** Instead of adding heavy native PHP/OS binary dependencies (`pdftotext`, Tesseract OCR) that break easily across environments, PDFs and menu/price-list images are stored locally and sent directly as base64 `inlineData` to Gemini alongside text/CSV extraction.
- **Why:** Works reliably out-of-the-box on Windows/Linux PHP 8.3 and reads scanned menus, formatted price tables, and screenshots accurately.

### Blade + Tailwind CSS + Alpine.js (Server-Rendered Monolith)
- **Choice:** Built the frontend using Laravel Blade, Tailwind Play CDN, and Alpine.js, with an embedded `iframe` preview in the editor.
- **Why:** Zero separate build-pipeline friction, full server-side validation, clean MySQL persistence, and fast iteration within the assignment timeline.

### Safe Asset Serving Route (`/assets/{asset}`)
- **Choice:** Uploaded photos and documents are stored on Laravel's `local` disk and served through `AssetController` instead of relying solely on `php artisan storage:link` symlinks.
- **Why:** Prevents broken images on Windows setups or environments where symlinks are disabled, while keeping raw source documents out of the public webroot.

---

## 2. What Was Cut (Scope Trade-Offs for Deadline)

- **User Authentication / Multi-Tenancy:** Skipped login/registration so reviewers and demo viewers can immediately create, edit, and publish websites without account friction.
- **Background Queue Workers:** Discovery runs synchronously with a loading indicator instead of dispatching queued jobs + polling/WebSockets. For a small number of uploaded files/links (10–15s), synchronous execution keeps local setup simple.
- **Freeform Drag-and-Drop Canvas & Custom Domains:** Sections support clean Up/Down ordering (`sort_order`), visibility toggles, photo management, and customizable `/site/{slug}` URLs rather than a heavy freeform drag-and-drop canvas or DNS/CNAME domain mapping.
- **Dedicated Search API (SerpAPI / Google Places API):** Used Gemini's built-in `googleSearch` grounding rather than requiring a second paid API key.

---

## 3. What's Next (If Continuing Into Production)

1. **Async Queue Processing + Progress Stream:** Move URL fetching, PDF OCR/extraction, and Gemini calls to Laravel Queues (Horizon/database queue) with live status updates.
2. **Google Places API + Verified Business Selection:** Integrate official Google Places autocomplete/details for richer structured hours, coordinates, and map embeds.
3. **Owner Auth & Custom Subdomains:** Add user accounts, team access, and wildcard subdomain routing (`{slug}.websites.co.in`).
4. **Prose-Level Fact Drift Scanner:** Beyond locking structured `contact`, `services`, and photo references deterministically, add a lightweight post-generation check scanning narrative `hero`/`about` prose against `verified_facts`.
5. **Production Asset Bundling & Sitemaps:** Compile Tailwind locally via Vite instead of Play CDN and auto-generate `sitemap.xml` for published sites.

---

## 4. Security & Reliability Guardrails

### Why Asset Downloads Are Limited to Photos
- **Choice:** `GET /assets/{asset}` serves files only when `kind === 'photo'`, the parent project exists, and the stored bytes pass `getimagesizefromstring` as JPEG, PNG, WEBP, or GIF (always sending `X-Content-Type-Options: nosniff`); `document` and `screenshot` rows always return `404`.
- **Why:** Visitors to `/site/{slug}` only need gallery and cover photos. Blocking documents and screenshots on the public asset route prevents guessing sequential asset IDs to download internal price lists, PDFs, or pasted-bio screenshots, and validating raster image signatures blocks disguised SVG/HTML XSS uploads.

### Why Redirects Are Checked Hop by Hop
- **Choice:** `SourceIngestionService` disables automatic HTTP client redirects, resolves relative `Location` headers manually for up to 3 hops, checks DNS resolution on every hop against loopback/private/link-local/CGNAT/reserved/metadata (`169.254.169.254`) IP ranges, and pins the connection to the validated IP.
- **Why:** Automatic redirect following lets a public URL or short link (`maps.app.goo.gl`, `g.co`) redirect into Herd's local machine, private RFC1918 networks, or cloud metadata endpoints—and re-resolving DNS mid-flight would permit DNS rebinding. Hop-by-hop validation keeps Google Maps short links working while blocking SSRF.

### Why Contact Fields and Services Are Overwritten in PHP After the Model Returns
- **Choice:** After Gemini returns generated or regenerated section JSON, `WebsiteBuilderService::enforceVerifiedSectionContent()` overwrites `contact` fields and `services.items` directly from `verified_facts`, filters `gallery.photo_ids` and `hero.cover_photo_id` against real project photo IDs, and strips unverified phone/email patterns from copy.
- **Why:** Model prompts and low temperatures reduce drift but are probabilistic. Treated as untrusted until verified, the model handles layout and prose tone while deterministic PHP code guarantees the rendered site matches user-confirmed facts.

### Why a Missing Phone Stays Blank
- **Choice:** When no source or owner confirmation provides a phone number (or email, address, hours, or services), the field stays `null`/empty in `verified_facts` and is omitted from the rendered contact section and `LocalBusiness` JSON-LD schema.
- **Why:** Showing a placeholder or guessed phone number on a real business site misleads customers and breaks trust. Omitting unverified fields cleanly enforces the golden rule.

### Why the Studio Has No Login While `/site/{slug}` Is Public
- **Choice:** The studio routes (`/`, `/projects/*`) have no authentication layer and rely on running locally under Laravel Herd, while `/site/{slug}` serves only `published` projects publicly (returning `404` for `draft`, `needs_clarification`, and `ready`).
- **Why:** Removing login friction keeps local setup, testing, and live demos fast on a single-operator machine while maintaining a clear boundary between unpublished drafts and intentionally published public pages.

### Why Tailwind Play CDN Stayed
- **Choice:** Both the studio layout (`layouts/app.blade.php`) and public site renderer (`sites/public.blade.php`) share a single Play CDN configuration partial (`partials/tailwind-config.blade.php`) loaded before `https://cdn.tailwindcss.com`, rather than adding a Vite/npm build pipeline.
- **Why:** Generated sites rely on arbitrary runtime hex colors (`--brand-primary`, `--brand-accent`) and dynamic section/preset classes stored in MySQL. Keeping Play CDN avoids Node build complexity during local Herd evaluation while ensuring custom spacing and fonts work uniformly across both layouts.

### Vercel Container Deployment & MySQL Asset Persistence
- **Choice:** Packaged the Laravel 13 application as a FrankenPHP Docker container (`Dockerfile`, `Caddyfile`, `vercel.json`) deployed on Vercel (`https://ai-builds-my-website-zeta.vercel.app`), paired with an external managed MySQL database (`DB_CONNECTION=mysql` with TLS via `DB_SSL=true`), `ASSET_DISK=database` storing uploaded asset bytes in `project_assets.file_data` (`LONGBLOB`), and all runtime secrets injected exclusively through Vercel Production environment variables.
- **Why:** Vercel's container filesystem is ephemeral and wiped between instances, so storing uploads on local disk would break published photos after scaling or redeploys. Running MySQL outside Vercel, saving uploads in MySQL in production (while keeping `ASSET_DISK=local` for local Herd and in-memory SQLite for tests), and keeping secrets out of the repository and container image keeps deployments stateless, reproducible, and secure.
