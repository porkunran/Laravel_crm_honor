# Honour Housing CRM — build prompts for Claude Code

Use one prompt per session, in order. Start each session in plan mode, read the plan, then let it build.
Each prompt assumes `CLAUDE.md` and `docs/architecture.md` are in the repo. `docs/decisions.md` settles gaps and conflicts between them.

---

## 0. Kickoff (run once)

```
Read CLAUDE.md and docs/architecture.md fully. Do not write code yet.
Give me:
1. A short summary of what you will build, in your own words.
2. Anything in the docs that is unclear or contradicts itself.
3. The full database schema as a table list (columns, types, indexes, foreign keys) for all milestones.
4. The folder structure you will create.
Wait for my approval before starting Milestone 1.
```

## 1. Foundation

```
Milestone 1 — Foundation. Follow CLAUDE.md.
- New Laravel 13 app with Livewire 4, Tailwind 4, Pest, Pint, Larastan; composer platform php 8.3.
- .env.example for cPanel: database queue, cache and session drivers; Asia/Kolkata.
- Design system: Tailwind @theme tokens (indigo accent until the brand colours arrive), dark theme, Inter font, Blade UI components: button, input, select, combobox, textarea, date picker, modal, slide-over, table, badge, kpi-card, empty-state, toast/snackbar, banner. An admin-only /styleguide page showing all of them in both themes.
- App layout: sidebar on desktop, bottom nav on phones (Home, Leads, Follow-ups, Matches, Reports), top bar with search and notification bell.
- Auth with Fortify: login, 2FA required for admin and manager roles, 30-min idle timeout.
- Roles/permissions (spatie), teams (users.team_id, teams.manager_id), policies scaffold.
- Master data groups/options with system_key; settings table; audit log (activitylog).
- Global error handling: Livewire request-failure hook → snackbar with reference ID; offline and session-expired banners; 403/404/500 pages.
- Seeders: roles, admin user, master data (stages with system meanings, sources, lost reasons), Chennai localities hierarchy (corridor → locality).
Done when: styleguide renders, login + 2FA works, policies tested, Definition of done passes.
```

## 2. Core CRM

```
Milestone 2 — Core CRM. Follow CLAUDE.md and the Lead lifecycle, Key business scenarios and UI sections of docs/architecture.md.
- Customers, customer_requirements (+ requirement_localities), leads (one open per customer per project), lead_status_history, follow_ups, activities, notifications.
- Actions: CreateLead (dedupe by +91 mobile, existing customer → new enquiry), AssignLead (owner → project team → round-robin), ChangeStage, LogActivity, CompleteFollowUp (next action required), RescheduleFollowUp (manager notified after 3 moves), CloseLead (Won/Lost reason/Disqualified), AddLeadToAnotherProject.
- Screens: Leads list (search, chips, saved filters, cards on phone/table on desktop), Add lead (6 required fields, budget min OR max, duplicate warning while typing), Lead workspace (header, Call/WhatsApp/Email/Log actions, Next action card with Done/Move, tabs, timeline grouped by day with filter chips, "Returning customer" card and This lead / All history switch), Log-call bottom sheet (outcome chips → stage, next-step chips), Customer profile (all leads), Pipeline board (drag between stages, reason on Lost), Follow-ups (week strip, Overdue/Today/Done, calendar views).
- RNR auto-retry schedule; first-response 15-min timer (9 am–8 pm, 7 days); stale lead flag after 7 days.
- Notification centre (bell, unread, shown at next login) + email channel.
- Carried over from Milestone 1: the real bottom nav (Home, Leads, Follow-ups, Matches, Reports), the top bar search and the notification bell.
- Create the `lead_sources` table and seed it: Website, Walk-in, Phone call, Channel partner, Referral, 99acres, Magicbricks, Housing.com, Facebook ad, Instagram ad, WhatsApp, Excel import.
Done when: a lead can go New → Won or Lost on a phone with every step on the timeline; feature tests cover every Action and policy.
```

## 3. Projects, inventory, visits, bookings

```
Milestone 3 — Projects and inventory. Follow the Projects, Site visits, bookings and Project page sections.
- projects (status: pre-launch, selling, sold out [automatic], handover, closed), towers, unit_configurations (carpet + saleable area, rate, units), units, price_lists, project_media.
- Add project flow: details → unit types (price range auto-calculated, carpet rate shown) → units (generate from towers/floors/flats-per-floor, Excel upload, or one by one) → review. Bulk price change.
- Unit status machine: Available → Blocked (48 h auto-release) → Booked → Sold; cancellation → Available. Concurrency safe: second booking of the same unit fails with a clear message.
- Project page: Overview, Units (availability grid by tower/floor), Enquiries tab (stage counts + leads), Matches tab (placeholder data source until Milestone 5 — build the UI against the real table).
- Site visits: schedule (pickup, visitors), WhatsApp/email reminders day before and 2 h before, check-in with optional location, No-show → reschedule prompt, required feedback form (interest, units shown, objection chips, liked, decision maker, loan, next step). Site visits page with Calendar/Table switch.
- Bookings: applicants, agreement value, booking amount, payment plan from project template (editable), milestones, payments, loan (bank, amount, status), documents (KYC stored outside web root, admin/CRM team only, downloads audited), registration, handover, cancellation with refund.
- Channel partners: register, project commission rates (% or fixed) + broker override, broker on lead (credit until lead closes; second claim refused), commission auto-created on booking (Pending/Approved/Paid; reversed on cancellation).
Done when: a booking marks the unit Booked and the lead Won, creates the commission, and payment reminders schedule correctly.
```

## 4. Lead ingestion

```
Milestone 4 — Ingestion. Follow the Lead ingestion and integrations section.
- inbound_events (unique integration_id + external_id, raw payload kept 180 days), lead_sources, integrations (encrypted credentials).
- InboundAdapter contract → LeadData DTO; one IngestInboundEvent job: store → parse → normalize → match customer → create/attach lead → assign → notify. Unparseable → review queue.
- Adapters: WebsiteForm (POST /api/leads, HMAC), ExcelImport (template download, column mapping saved, preview with row errors, duplicate choice, background import, error-rows download, undo within 24 h; also projects/units workbook), PortalEmail via IMAP (99acres, Magicbricks, Housing.com parsers with saved sample emails as test fixtures; unknown senders ignored), MetaLeadAds (leadgen webhook, X-Hub-Signature-256, fetch by ID via Graph API, form → project mapping, question → field mapping), WhatsAppCloud (incoming message creates lead; template sends for outreach and executive alerts).
- Integrations page (status cards, Meta forms + mapping + latest events, inbox parsers + review queue). Leads arrive in the Leads list within a minute with source and form name.
Done when: tests with fake payloads pass for every adapter; real end-to-end checks are listed as pending until credentials exist.
```

## 5. Matching, dashboards, reports

```
Milestone 5 — Matching and insight. Follow the matching engine, Dashboards and reports, Win/loss analysis and Marketing spend sections.
- MatchScorer (weights and tolerances from settings), customer_project_matches (score, criteria JSON, status), triggers and nightly run with SQL pre-filter, exclusions, once-per-pair notification.
- Match pop-up on any screen (wire:poll), Matches inbox, project Matches tab live, one-tap outreach marking the match Contacted with a reminder after 2 days; a linked lead opens only when the customer replies, on "New lead", or when a logged call shows interest (Visit fixed, Callback, Future prospect), Dismiss with reason, "Send to all", "Remind me tomorrow". WhatsApp alert to executive for new matches.
- daily_metrics rebuilt 00:15 IST; today live with 5-min cache.
- Role dashboards: growth KPI cards with ▲/▼ vs previous period (each opens its list), needs-attention panel, funnel, source chart, executive table, integration health (admin).
- Reports pages + HTML emails: daily 08:30 IST, weekly Monday 09:00, monthly 1st 09:00; recipients and times in settings.
- Win/loss page: project success, funnel drop-off, lost reasons with splits, visit objections, demand gap, win patterns, trend; monthly email "Top 3 reasons we lost leads".
- Marketing: campaigns + monthly spend entry; cost per lead / visit / booking and return per source and campaign; broker leads as a source.
Done when: report totals reconcile with list counts for a seeded test month; matching unit tests cover every criterion edge.
```

## 6. Hardening and go-live

```
Milestone 6 — Go-live. 
- Custom fields (typed value tables, filterable) on leads and customers.
- Follow-ups calendar: drag a follow-up to another day to reschedule it (moved from Milestone 2; same rules as Move).
- Lead sources screen for admins: add, rename, reorder, hide (moved from Milestone 2; sources with a system_key can't be removed).
- Import existing lead sheet(s) using the Excel importer; verify counts.
- Security pass: rate limits, webhook signatures, export permissions and logging, DPDP items (consent record, do-not-contact flag, erase/anonymize action).
- Performance pass: indexes, N+1 check, dashboard queries under 1 s on seeded 50k leads.
- Backups: nightly mysqldump + storage archive via cron, 14-day retention; perform and document a restore.
- docs/deploy-cpanel.md: local build, upload, .env, document root, cron line with PHP 8.3 path, migrate and cache commands, update procedure.
Done when: restore test passes and the deploy guide works on a fresh cPanel account.
```

---

## Tips

- Keep sessions to one milestone; if context gets long, start a new session — CLAUDE.md carries the rules.
- When something is off, say what you see and which section of docs/architecture.md it breaks.
- Commit after each milestone; ask Claude Code to write the commit message.
