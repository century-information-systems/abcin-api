# ABCIN — Feature batch: NIN verification, tournament scope & winners, About redesign, approval emails, dashboard charts, validation hardening

## Context

This is a single batch of fifteen requests spanning both repos (`abcin-api`, Laravel 12 · `abcin-web`, Angular 21, both on `dev`). They fall into six themes: a real identity check behind player verification, a local/international split plus historical winners for tournaments, a leaner and more image-led About page, approval notification email, customisable admin charts, and a round of form-validation and detail-page fixes.

The explicit constraint was *"check how the system and these integrations are connected and built currently — let's not do something redundant or unnecessarily bulky."* Exploration turned up several things that shape the plan:

- **Player verification is 100% manual today.** `PlayerService::verify()` (`app/Services/PlayerService.php:271`) only checks `if (! $player->nin)` before stamping `status='active'`, `verified_at`, `verified_by` and minting a `player_code`. There is no third-party identity call anywhere in the codebase. TruztCube slots in as a *gate* in front of that existing method, not a replacement for it.
- **There is exactly one HTTP-client wrapper pattern**, `app/Services/Paystack/PaystackClient.php` (`Http::baseUrl()->withToken()->withOptions(['force_ip_resolve' => 'v4'])->retry(3, 300)`). TruztCube copies it rather than inventing a second style.
- **Mail already works end to end** — `app/Mail/{OtpMail,PaymentReceiptMail,CoordinatorMessageMail}.php`, all `ShouldQueue`, all sent via `Mail::to($x)->queue(...)`, markdown views in `resources/views/emails/`, `QUEUE_CONNECTION=database`. Nothing new is needed structurally; the approval emails are three more Mailables in the same shape, plus switching `MAIL_MAILER` from `log` to `smtp`. **Do not** add `app/Notifications/` or a `notifications` table — the commented-out `// M12` line in `routes/api.php:36` is a different (in-app notification centre) feature and stays commented.
- **No charting library is installed.** All four existing "charts" are hand-rolled CSS-height divs (`admin-dashboard.component.ts:46`, `reports.component.ts:103`, `payments-management.component.ts:77`, `club-reports.component.ts:51`). Decision taken: add a library and migrate those four.
- **Gender is never aggregated anywhere.** `AdminReportService::summary()` has a reusable group-by closure and a `window()` helper — the new chart endpoint extends that rather than writing fresh queries in the controller.
- **`ClubResource` already exposes `logo_url`**, `members_count` and `officials`; the club details page simply isn't using them well.
- Angular 21 here is **client-side only** — `angular.json` has no `server`/`ssr`/`prerender` keys — so a canvas-based chart library needs no SSR guard.

### Known gap the user owns

The `leaders` table currently holds **four rows, all named "To be announced"**, with no photos. The real names (HRH Alhaji Abubakar Umar Ibn Suleiman, Alhaji Mohammed Lawal Bello, Kolo Jibrin Mamman) exist **only** as hardcoded prose in the About page section this plan deletes. Per the user's decision, the new combined leadership section is fully Content-Manager-driven and the real roster + photos will be supplied there. **Consequence to expect: until that roster is entered, the About page's leadership block will show placeholder cards.** The section therefore ships with a deliberate empty state ("Leadership profiles are being updated") rather than a grid of four "To be announced" cards, and the admin Content Manager gets a visible hint that these rows drive the public page.

---

## Phase 1 — TruztCube NIN verification (backend-led)

Config and client, mirroring Paystack exactly:

- `config/services.php`: add a `truztcube` block — `base_url` (default `https://api.truztcube.com/v1`), `api_key`, `enterprise_id`, `enabled` (bool, default false) — all from env. Add the four keys to `.env.example`. **Do not commit the test key**; it goes in local `.env` only.
- `app/Services/TruztCube/TruztCubeClient.php` — same private `client()` shape as `PaystackClient`: `Http::baseUrl(...)->withHeaders(['x-api-key' => ...])->withOptions(['force_ip_resolve' => 'v4'])->retry(2, 500)`. One public method `lookupNin(string $nin, string $idempotencyKey): array`, POSTing `/nin/raw/lookup` with `{nin, enterpriseId, requestReason}`.
- `app/Services/TruztCube/NinVerificationException.php` — maps status codes to operator-readable messages: 400 (bad NIN, not billed), 401 (bad key — config problem, surface as "verification service misconfigured"), 402/403 (wallet/entitlement), 429 (rate limited, retry later), 5xx (upstream, safe to retry). A 200 with a non-success body status is a *mismatch*, not an error.
- Idempotency key: `sha256("player:{$player->id}:{$player->nin}")` truncated — re-clicking Verify on the same player/NIN must not double-bill.

Persistence — one migration adding to `players`: `nin_verified_at` (nullable timestamp), `nin_verification_status` (nullable string: `pending|verified|mismatch|failed`), `nin_verification_payload` (nullable json — store only the name/DOB/gender fields needed for the mismatch comparison and an audit trail, **not** the full raw response; it contains more PII than we need).

Wiring into the existing flow — in `PlayerService::verify()`, before the current status flip:

- If `config('services.truztcube.enabled')` is false, behave exactly as today (so staging/CI and the 237 existing tests are unaffected).
- If enabled: call the client, compare returned surname/first name against `$player->name` with a tolerant match (normalise case/whitespace/ordering — exact string equality will fail on name-order differences and is the obvious bug to avoid here), record the outcome, and **block** verification on `mismatch`/`failed` with a message the admin can act on. Success proceeds into the existing code path untouched.

Frontend: the admin player drawer's existing Verify action needs no new control — it already POSTs to verify. It needs to render the new failure reasons (the endpoint will now return 422 with a reason) and show a small "NIN verified · <date>" line when `nin_verified_at` is present. Add the three new fields to `PlayerResource` and the Angular player model.

Tests: feature tests with `Http::fake()` for success, mismatch, 400, 401, 402 and 429; plus one asserting the disabled-config path is byte-identical to today's behaviour.

---

## Phase 2 — Tournament scope + winners

**Migration** — `tournaments.scope` enum-as-string (`local|international`, default `local`, indexed) and a new `tournament_winners` table: `tournament_id`, nullable `tournament_event_id`, nullable `player_id` (FK, for winners already in the system), required `player_name`, nullable `partner_name`, `club_name`, `photo_path`, `position` (int, default 1 — kept for future podium support even though only champions are captured now), `note`, `sort_order`.

**Historical tournaments.** Rather than add an `is_historical` column, fix `TournamentController::complete()`: compute `$hasEntries = $tournament->events()->whereHas('entries')->exists()` and wrap the existing "every bracket published, no null `winner_entry_id`" guard in `if ($hasEntries)`. A past tournament seeded with no entries can then be marked completed and have winners attached manually — no redundant state column.

**Model/resource**: `Tournament::winners()` hasMany ordered by `position, sort_order`; `TournamentWinner` model with `photo_url` accessor via the existing `FileStorageService`/`Storage::disk('public')` convention; `TournamentWinnerResource`; `scope` added to `TournamentResource`.

**Routes** (`routes/api/tournaments.php` — remember static segments must precede `{tournament}` wildcards): `GET|POST admin/tournaments/{tournament}/winners`, `PATCH|DELETE admin/tournament-winners/{winner}`. No new public route: add `->with(['winners'])` to the existing public `index()`/`show()`.

**Validation**: `scope` goes into `TournamentController::validated()` as `['required', Rule::in(['local','international'])]`. Winner photo upload reuses the existing image rules and `FileStorageService` used for `banner_path`.

**Admin UI**: extend the existing `results` step in `admin-tournaments.component.ts` (rename "Results & winners") rather than adding an eighth step — champion name, optional partner, club, photo upload, per event. Add the scope radio to the `details` step.

**Public UI**:
- `tournaments-v2-list.component.ts` (currently 27 lines, unfiltered) gets a `scope` signal and three filter chips (All / Local / International), filtered client-side off the already-fetched list. No routing change — this keeps working in the `embedded` player-portal reuse.
- New `winners-showcase.component.ts` on the landing page, placed after `app-world-rankings`: champion photo, name, tournament, year. Reuses the landing page's existing card/grid SCSS idiom.

---

## Phase 3 — About page: combine, cut, re-image

Target section order: `about-hero` → `section--intro` → **merged leadership** → `section--divisions` → `section--secretariat`.

- **Delete** `section--governance` (including the "Steered by clubs, for clubs" heading and its three hardcoded cards), `section--affiliations`, and `section--flagship`. **Do not** delete `src/app/shared/affiliations.ts` — `AFFILIATIONS` is still used by the landing page.
- **Merge** governance into the existing data-driven `section--leadership`. Each group (Board of Trustees, Executive Council, Past Chairmen) gets one short intro paragraph — a sentence of context, not the current multi-paragraph write-up — followed immediately by a photo grid. Photo-forward cards: larger portrait, name, position, term; bio behind a short truncation rather than full prose.
- **Dates in words, centred**: add `formatMonthYear()` to `src/app/shared/date-formats.ts` next to the existing `DATE_LONG`/`formatLongDateRange()` helpers, and use it for `term_start`/`term_end` (currently rendered raw as `{{ leader.term_start ?? '—' }}`). Term line centred under the name.
- **Empty state**: when a group has no published leaders (today's reality), render a single quiet "Leadership profiles are being updated" note instead of placeholder cards.
- **Images**: use the existing 12 photos in `public/images/` (`hero/*`, `news/*`) for the intro and divisions sections — no new assets needed. Leader portraits come from the Content Manager.
- Move the ~600 lines of inline styles out to `about-page.component.scss` (the `styleUrl` convention already used in sibling folders) as part of the same change — the file is 861 lines with inline template *and* styles and will be unmaintainable otherwise.

---

## Phase 4 — Players page: drop club crests

In `players-page.component.ts` (~lines 59–71) remove the `player-pill__club-logo` `<img>`/initials-fallback block from `.player-pill__avatars`, leaving only the player photo, and delete the now-unused `.player-pill__club-logo*` styles (~174–190). Club name stays as text — only the crest goes. Check whether `initialsOf()` is still referenced elsewhere in the component before removing it.

---

## Phase 5 — Form validation hardening

Fix the inconsistencies found, each in its own FormRequest — the `NigerianPhone` rule and the `prepareForValidation()` normalisation convention already exist and just aren't applied uniformly:

- `UpdatePlayerAccountRequest` — **real bug**: phone is missing both the `NigerianPhone` rule and `prepareForValidation()` normalisation, so a player can save a phone in a format that then fails login-by-phone. Highest priority item here.
- `Store/UpdateMemberRequest` — email has no uniqueness check; add `Rule::unique('users','email')` (ignoring self on update) and `NigerianPhone` + normalisation on phone.
- `RegisterExistingClubRequest` — `prepareForValidation()` normalises `chairman_phone` only; extend to `officials.*.phone`.
- `TournamentController::validated()` — `contact_phone` is a bare `['nullable','string','max:30']`; apply `NigerianPhone`.
- `clubs.state` / `tournaments.state` — free text despite `app/Support/NigerianStates.php` existing. Add `Rule::in(NigerianStates::all())` on write paths. **Check existing rows first** (`SELECT DISTINCT state`) — the imported roster may contain spellings that would start failing validation; normalise those in the same migration if so.

Frontend mirrors: the club "Add member" and admin "Add club / Add member" forms get matching client-side patterns and inline error text so the user sees the failure before submitting, not as a 422.

Tests: one validation test per fixed request, asserting both rejection of a bad value and acceptance of the normalised form.

---

## Phase 6 — Approval notification emails

Switch `MAIL_MAILER` to `smtp` and add `MAIL_HOST`/`MAIL_PORT`/`MAIL_USERNAME`/`MAIL_PASSWORD`/`MAIL_ENCRYPTION`/`MAIL_FROM_ADDRESS` to `.env.example` (values supplied by the user, set in their own `.env` — not committed).

Three new Mailables in the existing `OtpMail` shape (`ShouldQueue`, markdown view under `resources/views/emails/`):

| Mailable | Sent from | To |
|---|---|---|
| `ClubApprovedMail` | `ClubService::approve()` | club login email |
| `MembershipApprovedMail` | `ApprovalService::approveMembership()` | member |
| `PlayerVerifiedMail` | `PlayerService::verify()` | player (if they have an email) |

Each send site currently only does `Log::info` — add one `Mail::to($x)->queue(new YMail(...))` line each, wrapped so a mail failure never rolls back the approval itself. Content: what was approved, the new code (`LBC-001` / `P-2026-007`), and the next action (log in / renew / download certificate).

Tests: `Mail::fake()` assertions on all three approval paths, plus one asserting approval still succeeds when the mailer throws.

---

## Phase 7 — Customisable admin dashboard charts

**Library**: add `chart.js` (v4) and wrap it in one small in-house standalone component, `src/app/shared/chart/chart.component.ts` — a canvas, a `data`/`type`/`options` input, a `ChartConfiguration` effect that destroys and recreates on change, and an `ngOnDestroy` teardown. Chart.js is framework-agnostic, so it does not depend on an Angular-21-compatible wrapper package existing. The component keeps the existing accessibility contract the CSS-bar charts already have: `role="img"` + a computed `aria-label` summarising the series, and a visually-hidden data table fallback.

**Backend**: one new endpoint, `GET admin/dashboard/chart`, taking `metric` (`players|clubs`), `group_by` (`state|gender|club|category|status|month`) and the existing date-window params. Implementation extends `AdminReportService` and reuses its existing generic group-by closure and `window()` helper rather than adding ad-hoc queries to `AdminDashboardController`. Validate `group_by` against an allow-list — it interpolates into `selectRaw`.

**Frontend**: the admin dashboard gets a chart card with metric/group-by/period selects driving that endpoint. Then migrate the four existing CSS-bar charts (`admin-dashboard`, `reports`, `payments-management`, `club-reports`) onto the new component, keeping each one's current data source and aria-label text.

---

## Phase 8 — Club details page

Per the user's selections:

- **Bigger logo + roster strip** — promote `logo_url` (already on `ClubResource`) to a 120–140px crest in the page header, and add a player photo strip fed by the existing `GET /public/players?club={club_code}`. Zero backend change.
- **Club contact details** — expose the club's email/phone. These live on the linked `users` row, not `clubs`, so this needs a `ClubResource` addition reading through the relation. Flagging the judgement call: this makes a contact address public; scope it to the club's official contact email/phone only and confirm before shipping if these turn out to be personal numbers.
- **Member stats breakdown** — counts by category and gender for the club, reusing the same group-by pattern as Phase 7's service work.

---

## Phase 9 — Auth hero images per route

`src/app/shared/auth-shell.scss:38` hardcodes `url('/images/auth-hero.jpg')`. Change it to `var(--auth-hero, url('/images/auth-hero.jpg'))` — the exact custom-property pattern already demonstrated in `src/app/auth/auth-shell/auth-shell.scss:16` — then set `--auth-hero` per page in the register and register-club component SCSS. Login keeps the current photo as the fallback. Images come from the existing `public/images/hero/*` set.

---

## Plan availability outside Claude

As the first deliverable after approval, this plan is copied to `abcin-api/docs/feature-batch-2026-12.md` and committed, so it is readable in the repo and on GitHub, and sent to the user as a file.

---

## Sequencing

1. **Phase 5** (validation) — smallest, highest-confidence, and it fixes a live login-by-phone bug.
2. **Phase 6** (emails) — independent; needs SMTP credentials from the user to smoke-test for real.
3. **Phase 1** (TruztCube) — self-contained behind a config flag.
4. **Phase 2** (tournaments) — the largest; migration + admin UI + two public surfaces.
5. **Phases 3, 4, 9** (About, players page, auth hero) — frontend-only, can land together.
6. **Phase 7** (charts) — new dependency, so last on the frontend.
7. **Phase 8** (club details) — depends on Phase 7's service work for the stats breakdown.

Each phase is its own commit on `dev` in both repos.

## Verification

- **Backend, per phase**: `php artisan test` (237 existing tests must stay green) plus the new feature tests named above, then `./vendor/bin/pint --test`.
- **TruztCube**: unit-level via `Http::fake()` for every documented status code; then **one** real call against the test key from `php artisan tinker` to confirm the live contract (headers, body shape, 200-with-failure-status) before trusting the fakes. Confirm the disabled-flag path leaves current behaviour unchanged.
- **Mail**: `Mail::fake()` in tests; then one real queued send through the user's SMTP credentials with `php artisan queue:work` running, confirming delivery and that the markdown renders.
- **Frontend, per phase**: `npx ng build` and `npx ng lint`.
- **End-to-end (Playwright, `zz-` prefixed scratch specs, deleted after)**: create an international tournament → mark a past one complete with no entries → attach a champion with a photo → confirm it appears under the International chip and in the landing-page showcase. Separately: submit the member form with a malformed phone and a duplicate email and confirm inline errors, then the normalised form succeeds.
- **Manual**: About page at 320px / 768px / 1440px with the leadership groups both empty and populated; the admin chart card across every metric/group-by combination including empty result sets; club details with a club that has no logo and no players.
- **Staging**: `npx ng build --configuration=staging`, push `dev` on both repos.
