# Honour Housing CRM

Lead-first CRM for Honour Housing, a Chennai builder selling its own projects.
Full specification: `docs/architecture.md`. Decisions that settle its gaps and conflicts: `docs/decisions.md` (wins over both files). Screen designs: https://claude.ai/artifact/HiQY3fpYm7bxrJtSbaptip (exported PNGs, if present, are in `docs/screens/`).

Core promise: no enquiry or customer is ever lost. A customer is permanent; a lead is one opportunity. Every open lead always has exactly one next action.

## Stack (fixed)

- PHP 8.3 · Laravel 13 · Livewire 4 (class-based components in `app/Livewire`) · Alpine.js (bundled with Livewire) · Tailwind CSS 4 · Vite · MySQL 8 · Pest
- `composer.json` → `"config": {"platform": {"php": "8.3"}}`
- Approved packages only: laravel/fortify, spatie/laravel-permission, spatie/laravel-activitylog, webklex/laravel-imap, maatwebsite/excel, giggsey/libphonenumber-for-php, pestphp/pest (with its laravel, livewire and browser plugins), larastan/larastan, laravel/pint. Ask before adding anything else.
- Charts: ApexCharts mounted with Alpine. No other front-end framework.

## Hosting: cPanel (shared) — design for it

- No Redis, no Supervisor, no websockets, no Node on the server.
- `QUEUE_CONNECTION=database`, `CACHE_STORE=database`, `SESSION_DRIVER=database`.
- One cron line runs `schedule:run` every minute; the scheduler runs `queue:work --stop-when-empty --max-time=55` inside its own process each minute (no `proc_open`).
- Live updates use `wire:poll` (30 s), never websockets.
- Deploy = build locally (`composer install --no-dev --optimize-autoloader`, `npm run build`), upload, then `php artisan migrate --force` and cache commands. Never assume shell access on the server.
- Timezone `Asia/Kolkata`. Currency ₹ with lakh/crore display (45 L, 1.2 Cr). Dates shown dd/mm/yyyy. Phones stored as +91 E.164.

## Code conventions

- Writes go through single-purpose Action classes (`app/Actions/<Module>/<Verb><Noun>`) with `handle()`, wrapped in a DB transaction, firing events. No god "Service" classes. No repository layer.
- Reads that are reused go in Query classes (`app/Queries`). Models hold relationships, casts and scopes only.
- Livewire components gather input, authorize, call an Action, render. No business logic in Blade or Livewire.
- Validation rules live in Form Request / rule classes and are reused by Livewire (`validateOnly` on blur) and on save. Same rules for Excel import rows.
- Every model has a Policy; executives see own records, managers see team, admins all. Authorize every action server-side; hidden buttons are never the guard.
- Stages, sources, lost reasons and other dropdowns are database master data with a fixed `system_key` that code relies on. Never hard-code option labels.
- Money in rupees as BIGINT; rates DECIMAL(10,2); store both `carpet_sqft` and `saleable_sqft`.
- Soft deletes on all user-data models. `Model::preventLazyLoading()` outside production.
- UI: Blade components in `resources/views/components/ui/` (`<x-ui.button>`, `<x-ui.input>`, …). Design tokens in Tailwind v4 `@theme` in `resources/css/app.css`; dark theme via `.dark`. Inter font. Phone-first; bottom nav on phones.
- Errors: one Livewire request-failure hook shows snackbars; server errors logged with a reference ID shown to the user; no stack traces on screen. Buttons lock with "Saving…" while a request runs.
- Messages to users in plain words that say how to fix ("Enter a 10-digit mobile number").

## Business rules (decided — do not change without asking)

- One team: the same executive works a lead end to end (telecalling and sales stage groups exist; no handover).
- One lead per project per customer: a customer interested in two projects has two linked leads. Max one open lead per customer per project. "Add to another project" copies the requirement.
- Required to create a lead by hand: name, mobile, source, project, budget (minimum OR maximum, at least one; if both, min ≤ max), first follow-up. Excel and automatic sources need only name, mobile and source; other gaps are flagged "Incomplete".
- Duplicate check by normalized mobile. Existing customer → new enquiry added to them.
- First-response rule: 15 minutes, working hours 9 am–8 pm, all 7 days.
- RNR / Not responding → auto retry at 2 h, next day, +3 days; then a "Manager review" follow-up for the manager. Retries due after 8 pm move to 9 am.
- Stage and call status are separate: 6 open stages (New, Contacted, Qualified, Visit scheduled, Visit done, Negotiation); call status (Callback, RNR 1/2/3, Not responding, Future prospect) is set from the log-call outcome, shown on lead cards and filterable. Future prospect requires a revisit date and creates its follow-up.
- Closing a follow-up requires the next action or a close reason (Won / Lost with reason / Disqualified). Moving a follow-up 3 times notifies the manager.
- Lost leads keep the customer and requirement active for matching (except opted out, always; bought elsewhere, for 12 months).
- Matching: score out of 100 (location 30, budget 25, BHK 20, rate 10, area 10, possession 5), store ≥ 60, notify owner once per requirement × unit type. Triggers: new/changed unit type or price, new/changed requirement, cancelled booking, nightly run.
- Units: Available → Blocked (48 h, by executive) → Booked (booking entered) → Sold (registration). Never edited by hand. Cancellation returns unit to Available and re-runs matching.
- Bookings count immediately; manager notified. Payment plan = project template, editable per booking.
- Channel partners: commission rate per project (% or fixed), optional broker override; broker keeps credit until the lead closes; no broker login at launch.
- Alerts: in-app notification centre (shown at next login) + email; urgent ones (new lead, overdue, match) also WhatsApp to the executive.
- No call tracking/telephony. No attendance module.
- Lead sources at launch: website form API, manual, Excel import, portal emails (99acres, Magicbricks, Housing.com) via IMAP inbox fed by Gmail forwarding, Meta Lead Ads (Facebook/Instagram), WhatsApp Cloud API.
- Reports: daily/weekly/monthly HTML emails + in-app pages, all from a `daily_metrics` table. Win/loss analysis page.

## Definition of done (every task)

- [ ] `php artisan test` passes (feature test per Action and Livewire action, including a forbidden-user case)
- [ ] `vendor/bin/pint --test` clean · Larastan level 6 passes
- [ ] Migrations run up and down on fresh MySQL 8
- [ ] Screen checked at 375 px and desktop, light and dark
- [ ] No TODOs, placeholder buttons or mock data in delivered screens (seeders are fine)

## Working style

- Work one milestone at a time from `docs/prompts.md`. Plan first, list files to change, then implement.
- After each milestone report: files changed, migrations, features done, tests run and results, anything blocked on external accounts.
- Never claim an integration works without real credentials and an end-to-end test; build adapters with fake payload tests.
- Ask before changing a business rule above.
