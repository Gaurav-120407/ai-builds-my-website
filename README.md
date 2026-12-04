# AI Builds My Website

**Live URL:** https://ai-builds-my-website-zeta.vercel.app

An operator studio for turning a small business's existing materials—a name and city, Google Business/Maps link, website or social links, PDFs, price lists, photos, and owner notes—into a multi-section public website backed by MySQL.

## The Golden Rule

The studio follows one strict rule: **never invent facts**.

- Every extracted fact carries provenance (`source`) on the verification screen alongside the collapsible **Raw Research** trail.
- Any fact that is missing—such as a phone number, email, address, hours, or price list—stays blank and is omitted from the generated site.
- Post-generation PHP guardrails (`WebsiteBuilderService::enforceVerifiedSectionContent`) lock `contact`, `services`, and photo references strictly to **Verified Facts** (`verified_facts`) during both initial generation and single-section regeneration.

## Stack

- **Backend:** Laravel 13 (PHP 8.3+)
- **Database:** MySQL (application persistence)
- **UI:** Server-rendered Blade views, Tailwind Play CDN, Alpine.js
- **AI & Search:** Google Gemini (`generateContent` + `googleSearch` grounding + multimodal PDF/image `inlineData`)

---

## Setup with Laravel Herd

1. Enter the Laravel application directory and install dependencies:
   ```bash
   cd laravel
   composer install
   ```
2. Copy `.env.example` to `.env` and generate the application key:
   ```bash
   cp .env.example .env
   php artisan key:generate
   ```
3. Configure `.env` with your Google AI Studio key and MySQL database:
   ```env
   DB_CONNECTION=mysql
   DB_HOST=127.0.0.1
   DB_PORT=3306
   DB_DATABASE=laravel
   DB_USERNAME=root
   DB_PASSWORD=

   GEMINI_API_KEY=your_key_here
   GEMINI_MODEL=gemini-3.5-flash-lite
   GEMINI_BASE_URL=https://generativelanguage.googleapis.com/v1beta
   ```
4. Create the MySQL database if it does not exist yet, then run migrations:
   ```bash
   php artisan migrate
   ```
5. Serve the app with **Laravel Herd** (parked directory / `.test` domain) or the built-in dev server:
   ```bash
   php artisan serve
   ```
   Then open your Herd URL or `http://127.0.0.1:8000`.

### Running Tests

The test suite (`phpunit.xml`) uses **SQLite in memory** (`:memory:`) and HTTP fakes, so running `php artisan test` does **not** require a MySQL server or a `GEMINI_API_KEY`:

```bash
php artisan test
```

---

## Operator Path

1. **Create (`/`):** Enter any mix of business name, city, Google Business/Maps link, social/website links, PDFs/price lists, photos, or owner notes, then click **Analyze Sources & Craft Website**.
2. **Clarify (`/projects/{id}/clarify`):** Review **Sources Inspected**, open **View Raw Research ▼** if needed, pick a matching candidate or resolve any conflicting radio options, supplement any `Blocked` social link inline, confirm **Verified Facts**, and click **Confirm Verified Facts & Generate Website**.
3. **Edit One Section (`/projects/{id}/editor`):** Expand a section (`hero`, `about`, `services`, `gallery`, `contact`), update copy/items/photos or reorder with `↑` / `↓`, and click **Save Section Changes**.
4. **Regenerate One Section (`/projects/{id}/editor`):** Enter an optional direction in a section's prompt box and click **↻ Regenerate**. Confirmed contact fields, services, and photo IDs remain locked to **Verified Facts**.
5. **Publish (`POST /projects/{id}/publish`):** Click **Publish to Public URL** (status moves from `Ready` to `Published`).
6. **Public URL (`/site/{slug}`):** Click **View Live Site ↗** to open `/site/{slug}`. Unpublishing returns the public URL to `404` while keeping the project saved as `Ready`.

---

## 5-Minute Demo Script

Fill in the two bracketed blanks below with real local businesses during recording. Do **not** type or invent phone numbers, street addresses, or reviews that were not extracted from sources or supplied by the real business.

### Business A: Name + City Only (Missing or Conflicting Fact -> Publish)
- **Fill in before recording:** Business Name = `[Real Business A Name]`, City = `[Real Business A City]`

**Click path:**
1. On **Studio Home** (`/`), type `[Real Business A Name]` into **Business Name** and `[Real Business A City]` into **City / Neighborhood**. Leave all other fields empty.
2. Click **Analyze Sources & Craft Website**.
3. On **Verify Facts** (`/projects/{id}/clarify`), click **View Raw Research ▼** to show the grounded web search notes.
4. Point out either:
   - a **Sources Disagree on Some Facts** radio group (select the verified source radio button), or
   - a field marked `Not found` (leave it blank so the generated site omits it rather than inventing it).
5. Click **Confirm Verified Facts & Generate Website**.
6. In **Studio Editor** (`/projects/{id}/editor`), expand `about`, adjust a heading or visible toggle, and click **Save Section Changes**.
7. Expand `hero`, enter a tone direction (e.g. `concise editorial tone`), click **↻ Regenerate**, and point out that confirmed phone/address/services stay intact.
8. Click **Publish to Public URL**, then click **View Live Site ↗** to open `/site/{slug}` and verify confirmed facts show while omitted fields do not appear.

### Business B: Blocked Social URL + Photo or Price List -> Supplement -> Publish
- **Fill in before recording:** Social URL = `[Real Business B Social URL that blocks automated scraping]` + 1 real photo or price-list file (`.jpg`/`.png`/`.pdf`/`.txt`/`.csv`)

**Click path:**
1. On **Studio Home** (`/`), paste `[Real Business B Social URL]` into **Social Media & Website Links**, and attach the real file under **PDFs & Price Lists** or **Business Photos**.
2. Click **Analyze Sources & Craft Website**.
3. On **Verify Facts** (`/projects/{id}/clarify`), locate the `blocked` source card under **Sources Inspected** and point out the plain blocked message instead of a crash or guessed bio.
4. Inside that blocked source card's inline form, paste real profile text or upload a real screenshot/file, then click **Re-analyze with Pasted Info / Screenshots**.
5. Review **Verified Facts** (and their provenance badges), then click **Confirm Verified Facts & Generate Website**.
6. In **Studio Editor** (`/projects/{id}/editor`), toggle **Desktop** / **Mobile** in the Live Preview pane, click **Publish to Public URL**, and click **View Live Site ↗** (`/site/{slug}`) to show the rendered photos/offerings.

---

## Trust Boundary

- **Local Studio Only (No Accounts):** `/`, `/projects`, and `/projects/{id}/*` are local Herd studio routes with no user login or multi-tenancy. Do not expose the studio routes to untrusted public traffic.
- **Public Internet Surface:** Only `/site/{slug}` (for `Published` projects) and `/assets/{asset}` (only when `kind === 'photo'` and the stored bytes validate as JPEG, PNG, WEBP, or GIF) are meant for public visitors. Uploaded PDFs, price lists, and clarification screenshots always return `404` on `/assets/{asset}`.
- **Local Preview:** `/projects/{id}/preview` lets the operator inspect `Draft`, `Needs clarification`, and `Ready` projects before publishing and is intended for local studio use only.
- **Secrets:** Never put `GEMINI_API_KEY` into the repository or commit `.env`. Keep `.env` untracked (`.gitignore`).
