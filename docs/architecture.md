# Honour Housing CRM — Solution Architecture

Dec 20, 2026 · @Porkunran

## Context and decisions

This is the lead-first CRM for Honour Housing, a Chennai builder selling its own projects. It runs as a single Laravel 13 + Livewire 4 application on cPanel hosting, captures leads from seven channels at launch and reports daily, weekly and monthly through dashboards and HTML email.

| Decision | Choice | Effect on the architecture |
| --- | --- | --- |
| Business model | Builder / developer, own projects only | Project → tower → unit inventory is first-class; every lead is tied to a project or a requirement; bookings close the loop |
| Hosting | cPanel | Database queue and cache, cron-driven scheduler and workers, assets built before upload, polling instead of websockets |
| Launch lead sources | Website forms, manual entry, Excel import, portal emails (99acres, Magicbricks, Housing.com), Facebook/Instagram Lead Ads, WhatsApp Business API | One ingestion pipeline with an adapter per source; all seven ship in the first release |
| Report delivery | HTML email summaries + in-app report pages | Reports read from a daily metrics snapshot; no PDF or Excel attachments in phase 1 (CSV export stays available on list screens) |
| Users | 1–5 at launch, expandable | Roles and permissions in the database; no multi-branch or multi-company tenancy |

**Further decisions**

- **One team:** the same executive works a lead from enquiry to booking; there is no telecaller-to-sales handover for now. The telecalling and sales stage groups stay, so separate teams can be switched on later by role.
- **Alerts when the CRM is closed:** a notification centre (bell) holds every alert until it is read and shows them at the next login; the same alerts go by email, and urgent ones (new lead, overdue follow-up, new project match) also by WhatsApp to the executive’s own number.
- **Channel partners (brokers):** included at launch (see Channel partners).
- **Call tracking:** not needed. Calls are logged by the executive with the 3-tap log sheet; no telephony provider.

**Guiding principles**

- The customer is permanent; leads are opportunities against that customer.
- Every screen answers “what should I do next?” before “what are the numbers?”.
- Admins configure options, labels and custom fields; system behaviour hangs off fixed flags so configuration cannot break workflows or reports.
- Nothing slow runs in a web request: ingestion, matching, emails and reports run as queued jobs.
- Indian conventions everywhere: Asia/Kolkata time, ₹ with lakh/crore grouping, +91 phone numbers.

## Key business scenarios

The CRM is built around one promise: no enquiry or customer is ever lost, and the team can see every week whether it is growing or slipping. These five scenarios are the acceptance tests for that promise.

### 1. A closed customer comes back when a matching project launches

1. A customer enquires with a ₹45,00,000 budget for a 2 BHK on OMR. No current project fits.
2. The executive closes the lead as **Lost – No matching project**. The customer and their requirement stay active.
3. Weeks later an admin adds a new project with a 2 BHK configuration priced within that budget.
4. Matching runs within a minute and scores the customer (for example 92/100: location ✓, budget ✓, BHK ✓).
5. The assigned executive gets a **pop-up on whatever screen they are on**: “New project matches 3 of your past customers”, with the list, each score and the reasons. Managers and the admin see the same in a Matches inbox.
6. From the pop-up the executive can, per customer: **Send project details** (email, WhatsApp, Instagram where allowed), **Create lead**, **Schedule call** or **Dismiss** with a reason.
7. Sending marks the match Contacted and logs the message; a reply, New lead, or a logged call that shows interest opens a new lead against the same customer, linked to the old one. An unanswered match is repeated in the next morning’s daily email until someone acts on it.

### 2. One-click outreach from any lead, customer or match

Every record has Email, WhatsApp, Call and Instagram buttons. Pressing one opens a short composer with a ready template (project name, price, brochure link, executive name filled in), and sending logs it on the timeline automatically.

| Channel | How it sends | When it works | Limits |
| --- | --- | --- | --- |
| Email | Sent by the CRM through the email provider, with brochure link or PDF | Always, if the customer has an email | Opens and clicks can be tracked |
| WhatsApp (API) | Sent by the CRM through WhatsApp Cloud API | Customer has opted in; message uses a Meta-approved template outside a 24-hour reply window | Meta charges per template message; templates need approval in advance |
| WhatsApp (click-to-chat) | Opens WhatsApp on the executive’s phone or WhatsApp Web with the message pre-typed | Always, free; fallback when no opt-in or template | Executive presses Send in WhatsApp; the CRM logs that it was opened, not delivered |
| Instagram DM | Sent through Meta’s Instagram messaging API | Only when the customer messaged the business on Instagram within the last 24 hours | Instagram does not allow businesses to message people first; the button is disabled otherwise, with the reason shown |
| Phone call | `tel:` link on phone; outcome form appears after the call | Always | Call recording needs a telephony provider (later phase) |

### 3. Nothing slips through: the safety nets

| Risk | Safety net | Who is alerted |
| --- | --- | --- |
| New lead not contacted | First-response SLA (default 15 minutes); escalation if missed | Executive at 15 min, manager at 60 min |
| Lead with no assignee | Unassigned queue on manager dashboard; round-robin fallback | Manager |
| Open lead with no next follow-up | Cannot save a call outcome without a next step or a close reason | Executive, in the form |
| Overdue follow-up | Red until done or rescheduled; listed daily | Executive daily, manager when over 2 days |
| Lead untouched for 7 days | Marked stale on dashboards | Executive and manager |
| Portal email or webhook not understood | Ingestion review queue; integration health on admin dashboard | Admin |
| Closed or lost customer | Kept forever, rechecked against every new project | Owning executive via match pop-up |
| Executive leaves | Bulk reassign their customers and leads in one step | Manager |

### 4. A clean dashboard that still opens up every number

- **Top row, growth at a glance:** leads, first-response time, site visits, bookings, booking value and conversion %, each against the previous period with a green ▲ or red ▼ and the percentage change.
- **Middle, what to do now:** today’s follow-ups, overdue, uncontacted new leads, new matches.
- **Bottom, why it moved:** leads by source, funnel by stage, executive comparison, lost reasons, project-wise enquiries, trend over time.
- Every number and chart segment is clickable and opens the exact list behind it, so any figure can be checked lead by lead.
- One date filter (Today to Custom range, with a “compare to” option: previous period or same period last year) drives the whole page; source, project and executive filters sit beside it.
- A **Growth report** page shows month by month for the last 12 months: leads, visits, bookings, conversion, top and bottom sources, and lost reasons, with what improved and what declined listed at the top.

### 5. One click on a lead shows its full history

Opening a lead shows a single timeline of everything that ever happened with that customer, newest first:

- Every enquiry, from which source, with the original message and portal or ad details.
- Every call, email, WhatsApp, Instagram message and note, with who sent it and the outcome.
- Every follow-up: scheduled, done, missed or rescheduled.
- Every stage change, reassignment and close reason, with who did it and when.
- Site visits, projects recommended, matches found and bookings.
- Earlier leads of the same customer, including closed ones, so a returning customer’s past is never lost.

Filter chips on the timeline (Calls, Messages, Follow-ups, Stage changes, Notes) narrow it, and nothing on it can be edited or deleted afterwards, only added to.

**Returning customers.** A lead created from a match, a re-enquiry or “Add to another project” is linked to the customer’s earlier lead. Its timeline opens with a card (“Returning customer · earlier lead L-0871 · Porur · Lost in Aug: No matching project · Open earlier lead”), its first event says how it came back (“Matched to Skyline OMR, 92/100, WhatsApp sent by Priya”), and a switch above the timeline shows **This lead** or **All history**, where earlier leads’ events appear in grey with their project name.

## Benchmark: the current sample CRM

The sample CRM gets the real-estate workflow right but presents it as raw counts. The new CRM keeps its business model and goes further on follow-through, insight and mobile use.

**Kept from the sample**

- Two teams in the pipeline: telecallers qualify, sales closes.
- Detailed call outcomes: Call back, RNR (rang, no response), Not responding, Not interested, Future prospect.
- Office visits alongside site visits.
- Post-booking tracking: plan process, loan process, registration.
- Filters by employee, source and lead form, a NEW counter, and Excel import.
- A follow-up calendar with per-day counts and an overdue marker.
- Employee attendance (left out: not needed for now).

**Where the new CRM goes further**

| Area | Sample today | New CRM |
| --- | --- | --- |
| Dashboard | Count cards per stage, many showing 0; no comparison with any earlier period | Growth row with ▲/▼ against the previous period; work panels for today; every number opens its list |
| Pipeline view | 15 progress bars, one per status | Funnel by phase with conversion % between steps, plus a drag-and-drop board |
| Status choice | One flat list of 11 emoji statuses | Stages grouped by team; each outcome asks for its next step (RNR → auto retry call in 2 hours; Future prospect → date to revisit) |
| Lost leads | Lost and Sales lost are separate end states | One Lost with phase and reason; lost customers stay in matching and reappear when a project fits |
| Add Lead form | Raw rupee entry (2500000), browser date format (mm/dd/yyyy), budget optional | ₹ input that shows 25 L / 1.2 Cr, dd/mm/yyyy, duplicate-phone check while typing, 5 required fields only |
| Follow-ups | Calendar shows counts | Calendar plus today and overdue lists, one-tap call/WhatsApp, escalation when missed |
| Mobile layout | Desktop header stacked into a long column; filters and buttons take the first screen | Bottom navigation, filters in a slide-up sheet, Add Lead as a floating button, cards for lists |
| Outreach | Not visible | Email, WhatsApp and (where allowed) Instagram from any lead, all logged |
| Lead history | Not visible | One timeline per customer across all their leads |
| Matching | Not present | Pop-up and Matches inbox when a new project fits a past customer |
| Integrations | Source and form filters suggest some ingestion | Seven sources at launch with an integration health screen and a review queue |
| Look | Mixed emoji and icon styles; large footer on every screen | One icon set, colour-coded stage badges, light and dark themes, no footer inside the app |

## System architecture

The CRM is one Laravel application: screens and the ingestion pipeline share the same Actions and database, and cron is the only process the host must run.

*Diagram: One Laravel app on cPanel runs screens, ingestion and jobs (system architecture · one app, six parts, three services)*

Sales team · Browser and phone (PWA), polls every 30 s\
Lead sources · Website, Excel, portal emails, Meta, WhatsApp\
Laravel 13 + Livewire 4 app on cPanel\
Livewire screens and UI kit · Dashboards, lead workspace, pipeline board · Blade components, Tailwind v4 tokens\
Actions, queries, policies · CreateLead, ChangeStage, CreateBooking · Team-scoped authorization on every write\
Domain rules · Match scoring, lead assignment · Stage rules, phone normalization\
Ingestion pipeline · Webhooks, IMAP poller, source adapters · Normalize, dedupe, assign, notify\
Queued jobs · Ingest events, run matching · Rebuild metrics, send email reports\
Scheduler · One cron line runs schedule:run each minute · Starts queue:work --stop-when-empty\
MySQL 8 · Data, queue, cache, sessions\
Email provider · SMTP: SES, Brevo or Postmark\
External APIs · Meta Graph API, WhatsApp Cloud\
HTTPS\
webhooks, IMAP, uploads

Queued jobs call the same Actions as the screens, so a lead created by WhatsApp follows exactly the rules of one typed in by hand.

## cPanel runtime and deployment

Everything asynchronous runs from one cron entry, so the CRM needs nothing on cPanel beyond PHP, MySQL and cron. Steps: `docs/deploy-cpanel.md`.

| Concern | Standard Laravel setup | On cPanel |
| --- | --- | --- |
| Queue | Redis + Supervisor workers | `database` queue driver; the scheduler runs `queue:work --stop-when-empty --max-time=55` in its own process every minute |
| Scheduler | `schedule:run` cron | Same: `* * * * * php artisan schedule:run` (the only cron line) |
| Cache and sessions | Redis | `database` driver; switch to Redis by `.env` only if the host offers it |
| Real-time alerts | Reverb / websockets | Livewire `wire:poll.30s` on the notification bell and today’s follow-ups; browser notification when the tab is open |
| Front-end assets | `npm run build` on server | Built locally or in GitHub Actions; `public/build` deployed with the release (cPanel usually has no Node) |
| Outbound email | SMTP | Transactional provider (Amazon SES, Brevo or Postmark) over SMTP with SPF/DKIM; cPanel mail is a fallback only |
| Inbound email | — | A dedicated `leads@` mailbox on cPanel, read over IMAP every minute |
| File storage | S3 | `storage/app` on the account; brochures and imports behind authorised download routes |
| Webhooks | Public routes | `/webhooks/{source}` over HTTPS, signature-checked, answered in under 1 second and processed by a queued job |

**Deployment**

1. Document root points to `public/`; `.env` sits outside it.
2. A release is built locally (`composer install --no-dev --optimize-autoloader`, `npm run build`) and uploaded with `vendor` and `public/build` included.
3. Then, from a one-time cron command or SSH: `php artisan migrate --force`, `config:cache`, `route:cache`, `view:cache`, `queue:restart`.
4. Nightly `mysqldump` plus `storage/` archive via cron, kept 14 days, with a weekly off-server copy.

**Hosting checks before build:** PHP 8.3 confirmed on the account, so the build uses Laravel 13 + Livewire 4 installed by Composer (cPanel’s one-click Laravel 11 installer is not used), MySQL 8 (8.4 preferred), `pcntl` not required, `imap` or `ext-mbstring` + `ext-openssl` available, cron at 1-minute frequency allowed, outbound HTTPS to graph.facebook.com allowed.

## Domain model and database

The model has three centres: the customer (permanent), the lead (one opportunity) and the unit (what is sold). Requirements link customers to projects through matching; bookings close a lead as won.

*Diagram: Customers stay; leads and units meet through matching (data model · three groups joined by matching)*

Customer: permanent · customers, customer\_contacts · customer\_requirements · requirement\_localities · consents\
Lead: one opportunity · leads, lead\_status\_history · follow\_ups, activities · site\_visits · bookings (reserve a unit)\
Inventory: what is sold · projects, towers · unit\_configurations · units, price\_lists · project\_media\
Matching · customer\_project\_matches · score + criteria breakdown\
requirements\
configurations\
creates a new lead

One customer has many requirements and many leads; a lead points at a project and closes with a booking on one unit; matching pairs active requirements with unit configurations and turns a good match into a new lead.

| Group | Tables | Key rules |
| --- | --- | --- |
| People and access | `users`, `teams`, `roles`, `permissions` and the other spatie/laravel-permission tables | `users.team_id` + `teams.manager_id` give managers their team scope |
| Customers | `customers`, `customer_contacts`, `customer_requirements`, `requirement_localities`, `consents` | Unique index on normalized `primary_phone` (+91 E.164); soft delete only; requirement is independent of any lead |
| Leads | `leads`, `lead_status_history`, `lead_assignments`, `site_visits`, `bookings` | One open lead per customer per project; `stage_id` and `lost_reason_id` are FKs to master data; `first_contacted_at` drives the SLA metric |
| Work | `follow_ups`, `activities`, `notifications` | `activities` is polymorphic-free: nullable `lead_id`, required `customer_id`; follow-ups are never edited after completion, a reschedule closes one and opens the next |
| Projects | `projects`, `towers`, `unit_configurations`, `units`, `price_lists`, `project_media` | Configuration (2 BHK, 1,050–1,180 sq ft, ₹4,400/sq ft) is what matching reads; units carry status: available, blocked, booked, sold |
| Matching | `customer_project_matches` | Unique (`requirement_id`, `unit_configuration_id`); stores score, matched criteria JSON, status: new, contacted, dismissed, converted |
| Ingestion | `lead_sources`, `integrations`, `inbound_events` | `inbound_events` unique on (`integration_id`, `external_id`); raw payload kept 180 days |
| Configuration | `master_data_groups`, `master_data_options`, `custom_field_definitions`, `custom_field_options`, `custom_field_values` | Options carry `system_key` (e.g. `stage.won`) that code relies on; admins rename, reorder and deactivate but never delete a used option |
| Reporting | `daily_metrics` | One row per date × user × source × project; rebuilt nightly and after midnight for the day before |
| Governance | `activity_log`, `settings`, `localities` | `localities` is a self-referencing hierarchy: corridor → locality (OMR → Thoraipakkam) |

**Money and area:** amounts in rupees as `BIGINT` (no paise needed), rates as `DECIMAL(10,2)` per sq ft, and both carpet and saleable area are stored for every unit type and unit, rates are shown on both side by side, and every area column names its basis (`carpet_sqft`, `saleable_sqft`).

**Custom fields:** typed storage, one row per value with `value_string`, `value_number`, `value_date`, `value_option_id`; a composite index on (`definition_id`, `value_*`) makes them filterable. Core business fields (location, BHK, budget, area, price) are never custom fields.

## Lead lifecycle and pipeline

A lead moves through six open stages and ends in exactly one of three outcomes: Won (booking made), Lost (with a reason) or Disqualified (spam, duplicate, invalid contact). Admins can rename or add stages, but each stage maps to one fixed system meaning.

*Diagram: Every lead ends Won, Lost or Disqualified (lead stages · six open, three closed)*

New\
Contacted\
Qualified\
Site visit scheduled\
Site visit done\
Negotiation\
Won · booking made\
Lost · reason required\
Disqualified · spam, duplicate, invalid\
from any open stage\
Lost for no matching project: requirement stays active; a later match starts a new lead

| Default stage | System meaning | Entry rule | Next action the CRM prompts |
| --- | --- | --- | --- |
| New | `open.new` | Created by any source | Call within the first-response SLA (default 15 minutes in working hours) |
| Contacted | `open.contacted` | First call, WhatsApp or email logged | Qualify budget, location, BHK, timeline |
| Qualified | `open.qualified` | Requirement saved | Schedule a site visit |
| Site visit scheduled | `open.visit_scheduled` | A `site_visits` row with a date | Confirm a day before; reminder to executive |
| Site visit done | `open.visit_done` | Visit marked attended | Send price sheet; follow up in 2 days |
| Negotiation | `open.negotiation` | Unit shortlisted or offer discussed | Block a unit; get booking amount |
| Won | `closed.won` | `bookings` row created | Hand over to CRM/collections; unit becomes booked |
| Lost | `closed.lost` | Reason required | Requirement stays active for matching, except opted out (always) and bought elsewhere (12 months) |
| Disqualified | `closed.disqualified` | Reason required | Excluded from conversion metrics |

**Stages by team (default set, admin-editable)**

There is no handover: one executive works the lead end to end. Call back, RNR, Not responding and Future prospect are a separate call status, not stages.

| Phase | Owned by | Stages | System meaning |
| --- | --- | --- | --- |
| 1. Telecalling | Sales executive | New, Contacted, Qualified | `open.new` / `open.contacted` / `open.qualified` |
| 1 → 2 | Sales executive | Site visit scheduled | `open.visit_scheduled` |
| 2. Sales | Sales executive | Site visit done, Negotiation | `open.visit_done` / `open.negotiation` |
| 3. Post-booking | Sales / CRM team | Booked, Plan process, Loan process, Registration, Handover | `closed.won`, with post-booking steps tracked on the booking |
| Closed | Either team | Lost (reason + phase), Not interested, Disqualified | `closed.lost` / `closed.disqualified` |

RNR and Not responding schedule an automatic retry (default: 2 hours, then next day, then after 3 days); after the third miss the lead goes to the manager’s review list instead of being dropped. Future prospect requires a revisit date and keeps the requirement in matching.

**One lead per project (decided).** A customer interested in two projects has two linked leads, each with its own stage, owner and follow-ups. “Add to another project” on a lead creates the second one in one tap, copying the requirement. The customer page shows all their leads; one site-visit trip can cover several projects. When one lead is booked, the CRM asks whether to close the customer’s other open leads as “Bought in our other project”. Only one open lead per customer per project is allowed.

**Project lifecycle**

| Status | How it gets there | What the CRM does |
| --- | --- | --- |
| Pre-launch | Admin adds the project and unit types | Matching starts; early enquiries collected |
| Selling | Units and price list added | Leads, forms and portal listings mapped; units move Available → Blocked → Booked → Sold |
| Sold out | Set automatically when every unit is booked or sold | Matching for it stops; its open leads are matched to the other projects |
| Handover | Admin, at possession | Only booking work continues: payments, registration, handover |
| Closed | Admin, after the last handover | Read-only; history and reports kept |

**Bringing old customers back to new projects**

- **Automatic:** matching on every new project, unit type, price change or cancelled booking (see the matching section).
- **Future prospect:** the revisit date brings the lead back as a follow-up, with matching projects suggested.
- **By hand:** a project’s Matches tab, or a customer filter (for example Lost · Budget mismatch · OMR · ₹40–50 L), then a WhatsApp template to the selected customers who agreed to messages.
- Customers are never deleted; they leave matching only if they opted out, or for 12 months after buying elsewhere.

**Rules the system enforces**

- An open lead always has a next follow-up; closing a follow-up without scheduling the next one asks for a reason.
- Moving backwards is allowed but logged in `lead_status_history`.
- A lead untouched for 7 days is flagged stale on the dashboard; the value is a setting.
- Reopening a closed lead creates a new lead against the same customer, keeping the history of the old one intact.

## Lead ingestion and integrations

Every source, from a website form to WhatsApp, ends in the same pipeline: store the raw event, normalize it, find or create the customer, attach or create the lead, assign it and alert the executive. A new source is a new adapter; nothing after the adapter changes.

*Diagram: Every lead source lands in one pipeline (ingestion pipeline · 6 steps for every source)*

Sources · Website form API · Manual entry, Excel · Portal emails (IMAP) · Meta Lead Ads · WhatsApp Cloud API\
Store raw event · repeat ID dropped\
Parse (adapter) · failures to review\
Normalize · +91 phone, project\
Match customer · by phone, then email\
Create or attach · one open per project\
Assign, notify · SLA clock starts

**Pipeline steps (one queued job per inbound event)**

1. **Receive:** webhook, IMAP poll or upload writes an `inbound_events` row with the raw payload; a repeat `external_id` is dropped.
2. **Parse:** the source’s adapter returns a `LeadData` object (name, phone, email, project hint, message, campaign, received time).
3. **Normalize:** phone to +91 E.164, email lower-cased, project hint mapped to a project by alias table.
4. **Match customer:** by phone, then email. Found → reuse; not found → create.
5. **Lead decision:** open lead for the same customer and project → add an activity (“re-enquired via 99acres”); otherwise create a new lead.
6. **Assign:** rule order: existing customer owner → project team → round-robin among active executives. Rules live in settings.
7. **Notify:** in-app alert + email to the assignee; the first-response SLA clock starts.
8. **Fail safely:** an event that cannot be parsed lands in an Ingestion review queue for an admin, never lost.

| Source | How it connects | Prerequisites | Notes |
| --- | --- | --- | --- |
| Website forms | `POST /api/leads` with HMAC signature; optional embeddable form | Shared secret per site | reCAPTCHA or Turnstile on the form |
| Manual entry | Quick Add (required: name, mobile, source, project, budget minimum or maximum, first follow-up) and full form | — | Duplicate warning as the phone number is typed |
| Excel / CSV import | Upload → column mapping → preview → queued import | Template file | Row-level error report; same dedupe rules as live sources |
| 99acres, Magicbricks, Housing.com | Lead-alert emails to `leads@`, read over IMAP each minute | Portal accounts forward alerts to that mailbox | One parser per sender, tested against saved sample emails; unparsed mails go to the review queue |
| Facebook / Instagram Lead Ads | Meta `leadgen` webhook → fetch lead by ID through the Graph API | Meta app, Business verification, page access token, `leads_retrieval` permission | Form questions mapped to CRM fields per form |
| WhatsApp Business API | Cloud API webhook for incoming messages; send API for replies | WhatsApp Business account, verified number, approved message templates | First message creates the lead; replies after 24 hours need an approved template; Meta charges per template message |

**Integrations screen:** each source shows enabled/disabled, last event received, last error, events today, a “send test” button and its credentials, stored encrypted with Laravel’s `encrypted` cast.

Facebook/Instagram DMs, Gmail/Outlook APIs and direct portal APIs are adapters for later phases; the contract above takes them without changes to the core.

## Customer–project matching engine

Matching scores every active requirement against every available unit configuration out of 100, stores matches of 60 or more, and alerts the owning executive once per requirement and unit type.

| Criterion | Default weight | Full points | Partial points | Zero |
| --- | --- | --- | --- | --- |
| Location | 30 | Same locality | Same corridor (e.g. both on OMR) | Different corridor |
| Total price vs budget | 25 | Within min–max budget | Up to 10% above max | More than 10% above |
| BHK | 20 | Exact | One BHK away | Two or more away |
| Rate per sq ft | 10 | At or below expected | Up to 5% above | More than 5% above |
| Area | 10 | Within min–max | Within 10% | Outside 10% |
| Possession vs purchase timeline | 5 | Possession before need date | Within 6 months after | Later |

Weights, tolerances and the 60-point threshold are settings, editable by admins. Each stored match keeps a JSON breakdown, so the screen can show “Location ✓, Budget ✓, BHK ✗ (wants 3, offered 2)”.

**Triggers**

- A configuration or price list is created or changed → match it against all active requirements (queued).
- A requirement is created or changed → match it against all available configurations (queued).
- Nightly full run at 02:00 as a safety net.

**Exclusions:** customers who opted out, customers with an open lead on that project, customers lost as Purchased elsewhere in the last 12 months, pairs an executive dismissed, requirements met by a booking, and customers who booked with us in the last 12 months (a setting) unless they have another active requirement.

**Scale check:** 20,000 requirements × 200 configurations is 4 million comparisons; a SQL pre-filter on corridor and budget band cuts that to a few thousand per run, well within a cron-driven worker.

## Site visits, bookings and marketing spend

Three modules close the loop from a scheduled visit to money received, and from ad spend to the bookings it bought.

### Site visit day

1. **Schedule:** date and time, project, sales executive, number of visitors, pickup needed (address, cab or self-drive). The customer gets a WhatsApp confirmation, then reminders a day before and 2 hours before.
2. **Today’s visits:** the executive’s list for the day, with call and map buttons.
3. **Check-in:** one tap at the site records the arrival time and, if allowed, the phone’s location. A customer who does not come is marked No-show and the CRM asks for a new date.
4. **Feedback (required to close the visit):** interest (Hot, Warm, Cold); units shown, picked from inventory; what they liked; objections as chips (price, location, size, possession date, loan, vastu, other); who decides; next step (Negotiation, second visit, Lost with reason).
5. **Metrics:** visit show rate, visits per executive, visit-to-booking rate, top objections by project.

### Booking and after-booking

| Step | What is recorded | Alerts |
| --- | --- | --- |
| Booking | Unit, applicant and co-applicant, agreement value, booking amount, payment reference, date, executive | Unit turns Booked; lead turns Won; manager notified |
| Payment plan | Construction-linked or down-payment plan; milestones with due date and amount | 7 days before each due date, to the CRM team and the customer |
| Loan | Bank, loan amount, status: Applied, Sanctioned, Disbursed, with dates | Sanction pending over 15 days |
| Documents | KYC, booking form, agreement copies as files | Missing documents listed on the booking |
| Payments received | Amount, date, mode, receipt number, against a milestone | Overdue dues listed daily |
| Registration | Date, sub-registrar office, document number | — |
| Handover | Date, keys handed over, snag list status | — |
| Cancellation | Reason, refund amount and date | Unit returns to Available; matching re-runs |

KYC files are stored outside the web root, open only to admins and the assigned CRM team, and every download is in the audit log.

### Marketing spend and cost per booking

- **Campaigns:** each has a source, name, start and end dates, and spend in ₹. Portal packages (99acres, Magicbricks, Housing.com) are entered monthly; Meta campaigns are created automatically from the campaign name on incoming Lead Ads, and the admin adds their spend.
- **Report per source and per campaign:** leads, cost per lead, site visits, cost per visit, bookings, cost per booking, booking value, and return (booking value ÷ spend).
- **Later phase:** pull Meta ad spend automatically through Meta’s Marketing API.

**New tables:** `visit_feedback`, `booking_applicants`, `payment_milestones`, `payments`, `loans`, `booking_documents`, `campaigns`, `campaign_spend`. `site_visits` gains check-in time, location, pickup and no-show fields; `leads` gains `campaign_id`.

### Channel partners (brokers)

- **Broker register:** name, firm, mobile, email, RERA agent number, commission rate, active or inactive.
- **Tagging a lead:** a lead’s source can be Channel partner, with the broker picked from the register. A broker-brought customer who already exists in the CRM is flagged before saving, so ownership is decided at entry.
- **Protection period:** the broker keeps credit for a customer until that lead closes (Won, Lost or Disqualified). A second broker registering the same mobile while it is open is refused with the reason; after it closes, a new lead can be credited to any broker.
- **Commission:** rates are set per project (percentage of agreement value or a fixed amount), with an optional override per broker; a commission is created automatically on booking; status Pending, Approved, Paid, with date and reference; reversed if the booking is cancelled.
- **Reports:** leads, visits, bookings and commission by broker, and channel partners as a source in cost-per-booking and win/loss reports.

Brokers do not log in at launch: the team enters broker leads, and a broker portal (own customers and commission only) is a later phase. New tables: `channel_partners`, `partner_commissions`; `leads` gains `channel_partner_id` and `partner_registered_at`.

## Dashboards and reports

All charts and reports read one pre-aggregated table, `daily_metrics`, so dashboards load in under a second on shared hosting and the daily, weekly and monthly reports always agree with each other.

**How the numbers are built**

- `daily_metrics` holds one row per date × executive × source × project with counts: new leads, first contacts, median first-response minutes, follow-ups due/done/overdue, site visits scheduled/done, bookings, booking value, lost by reason.
- Today’s figures are computed live and cached 5 minutes; past days come from the table, rebuilt at 00:15 for the previous day.
- Weekly (Monday–Sunday) and monthly reports sum the daily rows, so a weekly total always equals its seven days.

**Dashboard by role**

| Role | Top row (KPI cards, each clickable to its filtered list) | Work panels | Charts |
| --- | --- | --- | --- |
| Sales executive | My new leads, due today, overdue, visits this week, bookings this month | Today’s follow-ups with call/WhatsApp buttons; overdue list; new matches for my customers | My funnel this month; my activity by day |
| Sales manager | Team leads, uncontacted over SLA, overdue, visits, bookings, conversion % | Leads breaching SLA; overdue by executive; unassigned leads | Leads by source; funnel by stage; executive leaderboard; weekly trend |
| Admin | All of the above + integration health | Ingestion review queue; failed events | Source cost-per-booking (when spend is entered); project-wise enquiries; lost reasons |

Filters on every dashboard: date range presets (Today, Yesterday, Last 7/30 days, This/Last month, Custom), project, source, executive, stage. Filters update the page in place and are kept in the URL so a view can be bookmarked.

**Charts:** ApexCharts, loaded through Alpine and fed by Livewire; line for trends, bars for source and executive comparisons, a horizontal funnel for stage conversion, a doughnut only for lost-reason share.

**Email reports**

| Report | Sent | To | Contents |
| --- | --- | --- | --- |
| Daily | 08:30 IST, Mon–Sat (Monday covers Saturday and Sunday) | Each executive (own data), managers (team), admin (all) | Yesterday’s new leads by source, today’s due follow-ups, overdue list, visits today, new matches |
| Weekly | Monday 09:00 IST | Managers, admin | Week vs previous week: leads, first-response time, visits, bookings, conversion; top and bottom sources; executive table |
| Monthly | 1st of month, 09:00 IST | Managers, admin | Month vs previous month and same month last year; funnel; project-wise bookings; lost reasons |

Each email is responsive HTML with a “Open in CRM” link to the matching in-app report page; recipients and send times are settings. The in-app report pages show the same layouts with drill-down and CSV export.

### Win / loss analysis

A dedicated report page shows why projects and leads succeed or fail; every figure opens the leads behind it.

| View | What it shows | Example finding |
| --- | --- | --- |
| Project success | Leads, visits, bookings, lost and win rate (bookings ÷ closed leads) per project | Skyline OMR 16%, Porur 9% ▼ |
| Funnel drop-off | Share reaching each stage; weakest step highlighted | 65% of qualified leads never book a visit |
| Lost reasons | Ranked, then split by project, source, executive, stage lost at and budget band | Budget mismatch is 38% of OMR losses, mostly ₹35–40 L buyers |
| Visit objections | Objection chips from visit feedback, by project | Price raised in 14 of 22 Porur visits |
| Demand gap | Requirements of customers lost as No matching project, grouped by location, BHK and budget | 46 customers want 2 BHK under ₹40 L in Pallikaranai or Medavakkam |
| Win patterns | Win rate by first-response time, source, executive and follow-up count; days from enquiry to booking | Called within 15 min: 9% win; after 2 h: 2% |
| Trend | All of the above month by month | Budget mismatch fell after the price revision |

The monthly email adds “Top 3 reasons we lost leads this month” with their change from the month before.

## UI and UX architecture

The interface is a calm, card-based workspace in the style of modern SaaS tools (Linear, Attio, HubSpot’s newer screens): one accent colour, generous white space, light and dark themes, and every common sales action two taps or fewer from anywhere.

**Design system (one source of truth)**

- Tokens in Tailwind v4 `@theme` inside `resources/css/app.css`: colours (brand, neutral 50–950, success, warning, danger, info), type scale, spacing, radius, shadow, control heights. Dark theme = the same token names redefined under `.dark`.
- Font: Inter for UI, tabular numerals in tables and KPIs; ₹ values formatted by one helper (`₹45.6 L`, `₹1.2 Cr`).
- Components as Blade components (`<x-ui.button>`, `<x-ui.input>`, `<x-ui.select>`, `<x-ui.combobox>`, `<x-ui.date-picker>`, `<x-ui.modal>`, `<x-ui.slide-over>`, `<x-ui.table>`, `<x-ui.badge>`, `<x-ui.kpi-card>`, `<x-ui.empty-state>`, `<x-ui.toast>`), each with default, hover, focus, disabled, loading and error states.
- A `/styleguide` page, admin-only, renders every component in both themes; it is the visual test for changes.

**Layout**

| Area | Desktop / laptop | Tablet | Phone |
| --- | --- | --- | --- |
| Navigation | Left sidebar, collapsible to icons | Icon sidebar | Bottom bar: Home, Leads, Follow-ups, Search, More |
| Top bar | Global search (Ctrl+K command palette), Quick Add, notifications, profile | Same | Search and Quick Add as floating buttons |
| Lists | Data table with column picker, saved views, bulk actions | Table with fewer columns | Cards with name, project, stage, next follow-up, call/WhatsApp buttons |
| Record detail | Two columns: summary + next action left, tabbed timeline right | Stacked | Stacked with sticky action bar at the bottom |

**Key screens**

- **Lead workspace:** header with stage stepper; left panel with contact chips (tap to call, WhatsApp, email), requirement and next follow-up; right panel with one timeline of calls, messages, visits, stage changes and notes; “Log call” opens a 3-field slide-over that also schedules the next follow-up.
- **Pipeline board:** Kanban by stage with drag to move (asks for the reason when dropped on Lost); card colour edge shows follow-up state.
- **Follow-up calendar:** day, week, month and list views; overdue shown in red at the top of every view; drag to reschedule.
- **Project page:** hero with key facts, configuration table, unit availability grid by tower and floor (colour = available, blocked, booked, sold), enquiries and matching customers tabs.
- **Matches inbox:** grouped by project, score bar with the criteria breakdown on hover, one-click “Create lead” or “Dismiss”.

**Interaction standards:** optimistic updates with toasts, skeleton loaders for anything over 300 ms, unsaved-changes guard on forms, inline validation as fields lose focus, keyboard shortcuts (`N` new lead, `/` search, `F` follow-up), WCAG 2.2 AA contrast in both themes, and touch targets of at least 44 px on phones.

**Site visits page:** one monthly page with a Calendar / Table switch. Calendar shows each day’s visits as coloured chips (Scheduled, Done, No-show, Cancelled), “+N more” on busy days, drag to reschedule. Table lists date, time, customer, project, executive, visitors, pickup and status with Confirm, Reschedule or Feedback actions and CSV export. Both share the month, project and executive filters and a summary row (upcoming, done, no-show, show rate). On phones the same page shows the week strip and a list by day.

**Integrations page:** one card per source with status, leads this month and the last lead time. Facebook and Instagram Lead Ads show each lead form with its project and an on/off switch, the form-question-to-CRM-field mapping, and the latest events (new lead, added to an existing customer, sent to review). The portal email inbox shows its address, a parser per portal with counts, setup steps for forwarding from Gmail or Outlook, and emails waiting for review. Every lead from these sources appears in the Leads list within a minute, with its source and form name on the card.

**Project page tabs:** Overview, Units, Enquiries, Matches.

- **Enquiries:** counts by stage across the top (New, Contacted, Visit scheduled, Negotiation, Booked, Lost); a list of the project’s leads with customer, stage, executive, source, next follow-up and budget; filters by stage and executive; lost leads kept under their own filter with the reason.
- **Matches:** every past customer matched to this project with score, owner, earlier lead and why it closed, and the ✓/✗ criteria; status per match (New, Contacted, Converted to lead, Dismissed); a funnel at the top, such as 36 matched → 12 contacted → 5 leads → 1 booked.

**PWA:** web app manifest and icon so executives can add the CRM to their phone home screen; no offline mode in phase 1.

### Lead workspace and timeline

On a phone, the lead screen fits who, what’s next and a one-tap action into the first screen, and logging a call takes three taps.

*Diagram: Who, what's next and one-tap actions fit the first screen (lead workspace on a phone · mock-up with sample data)*

P · Prem Kumar · +91 98400 12345 · OMR, 2 BHK · Contacted · High · Priya · 3 days\
Call · WhatsApp · Email · Log\
Next: Callback · Today, 7:30 pm · in 2 hours · Done · Reschedule\
Activity · Details · Requirements · Matches\
All · Calls · Messages · Follow-ups\
TODAY · Call · Callback · Asked for price sheet on WhatsApp · Next: Today 7:30 pm · Priya · 2 h ago · WhatsApp sent · Price sheet: Skyline OMR, 2 BHK · Priya · 2 h ago · YESTERDAY · Stage: New → Contacted · Priya · 1 day ago · 18 DEC · Enquiry from 99acres · Wants 2 BHK on OMR, ₹45 L budget · System · 3 days ago\
Home · Leads · Follow-ups · Search · More\
Sticky header · Name, phone, stage, owner, lead age\
One-tap actions · Call, WhatsApp, Email, Log; each is logged\
Next action first · Turns red when overdue; Done or Reschedule\
History filters · Calls, messages, follow-ups, stage changes\
Compact timeline · One row per event, colour by type, by day\
Bottom navigation · Main menu within thumb reach on phones

| Part | Sample today | New design |
| --- | --- | --- |
| Header | Large purple banner, about a quarter of the screen; no phone number | Compact sticky header: avatar, name, phone, stage chip, priority dot, owner, lead age; shrinks on scroll |
| Actions | Reached through Update tab and a form | Action bar always visible: Call, WhatsApp, Email, Log; on desktop also Schedule and Change stage |
| Next step | Not shown until the timeline | “Next action” card at the top: what, when, overdue in red, with Done and Reschedule buttons |
| Logging a call | Free-text form, then a date-time picker in mm/dd/yyyy | Bottom sheet: outcome chips (Connected, Callback, RNR, Not interested, Visit fixed), optional note, next-step chips (In 2 hrs, Tomorrow 10 am, Pick date); the stage updates from the outcome |
| Timeline entries | Large cards, note printed twice (description and reason), centred text, user badge | One compact row per event: type icon in its colour, title and outcome chip, one-line note (tap to expand), next follow-up chip, “Priya · 2 h ago” |
| Timeline structure | One flat list | Grouped by day (Today, Yesterday, 18 Dec), filter chips (All, Calls, Messages, Follow-ups, Stage changes, Notes), system events in a quieter style |
| Other information | Overview tab | Tabs below the next-action card: Activity, Details, Requirements, Matches, Documents |
| Floating button | Scroll-to-top button covers timeline text | No overlapping buttons; the action bar replaces it |

**Event colours (same in every screen):** calls blue, WhatsApp green, email violet, visits amber, stage changes grey, booking green with a check, overdue red.

## Excel import, validation and error messages

Every import, form field and server call follows one set of rules, so a bad row, a wrong phone number or a failed API call always tells the user what happened and what to do next.

### Excel import (leads and projects)

| Import | Template | Required columns | Duplicates |
| --- | --- | --- | --- |
| Leads | One sheet | Name, Mobile, Source | Existing mobile: skip, update the customer, or add a new enquiry to them (chosen per import) |
| Projects | One workbook, three sheets: Projects, Unit types, Units | Project: name, location, status. Unit type: project, BHK, area from/to, rate. Unit: project, tower, unit no, floor, unit type, status | Same project name or unit number: skip or update |

1. **Download template:** `.xlsx` with headers, one example row, and dropdown lists for Source, Status and BHK.
2. **Upload:** `.xlsx` or `.csv`, up to 10 MB and 5,000 rows per file.
3. **Map columns:** headers are matched automatically; unmatched ones are picked from a list; the mapping is remembered for next time.
4. **Check and preview:** every row runs through the same rules as the on-screen forms. The preview shows counts of ready, warning and error rows, and each error row with the exact cell and message (“Row 14, Mobile: 98400 1234 has 9 digits”).
5. **Import:** runs in the background; the user can leave the page and gets a notification when done.
6. **Result:** imported, updated, skipped and failed counts. **Download error rows** gives an Excel file of only the failed rows with an Error column, to fix and upload again.
7. **History and undo:** each import is listed with who ran it and when; an admin can undo an import within 24 hours, which removes only the records it created.

Accepted formats: mobile with or without +91, spaces or dashes; dates as dd/mm/yyyy; amounts as 4500000, 45 L, 45 lakh or 1.2 Cr; locations and projects matched to the master lists, with a “Did you mean Thoraipakkam?” suggestion when close.

### Field validation: same rules in the browser and on the server

- One rule set per form lives on the server (Laravel form request classes). Livewire checks each field as the user leaves it, and the server checks everything again on save, so a rule can never be skipped.
- An invalid field shows a red border, an icon and a message directly under it, linked for screen readers. On save, an error summary appears at the top with links to each field, and the cursor moves to the first one.
- What the user typed is never cleared by an error.
- Errors only the server can find (the mobile was just added by a colleague, the unit was booked a minute ago) are shown on the field they belong to; if none fits, as a banner at the top of the form.
- Messages say how to fix it, in plain words: “Enter a 10-digit mobile number”, not “The phone format is invalid”.

| Field | Rule | Message |
| --- | --- | --- |
| Mobile | 10 digits starting 6–9, +91 added automatically; duplicate check while typing | Enter a 10-digit mobile number |
| Email | Valid address, optional | Enter an email like name@example.com |
| Name | 2–100 characters | Enter the customer’s name |
| Budget | Minimum and maximum fields; at least one is required; if both are filled, minimum ≤ maximum; between ₹5 L and ₹50 Cr | Enter a minimum or maximum budget; maximum must be more than minimum |
| Area | From ≤ To; 100–20,000 sq ft | Check the area range |
| Rate | ₹500–₹50,000 per sq ft | Check the rate per sq ft |
| Follow-up date | Not in the past | Pick a time from now on |
| Notes | Up to 2,000 characters, with a counter | Shorten the note to 2,000 characters |
| File upload | Allowed types and size per field | Upload a PDF or image under 10 MB |

### App and API errors: banners and snackbars

| Situation | Shown as | Behaviour |
| --- | --- | --- |
| Saved, sent, imported | Green snackbar | Hides after 4 s; Undo where possible |
| Request failed (server error, timeout) | Red snackbar | Stays until closed; Retry button; reference ID for support |
| Validation failed on save | Error summary + field messages | Focus moves to the first error |
| No internet | Grey banner at the top | “You’re offline. Changes can’t be saved until you reconnect.” Save buttons disabled |
| Session expired (419/401) | Amber banner | “Sign in again”; the form’s data is kept |
| No permission (403) | Inline message or full page | Says who can grant access |
| Too many attempts (429) | Amber snackbar | Says how long to wait |
| Page or record missing (404) | Full page | Back to dashboard or search |
| Server down (500/503) | Full page | Reference ID, Try again, and a note that the team has been alerted |
| Integration failure | Admin banner + integration health | Names the source and the last error |

**How it is built:** one Livewire request-failure hook shows these snackbars instead of Livewire’s default error pop-up; every server error is logged with a reference ID that the user sees; buttons show a spinner and lock while saving so nothing is submitted twice; no technical error text or stack trace ever reaches the screen.

## Application code structure

Code is grouped by business module, writes go through Actions, and Livewire components only gather input, call an Action and render the result.

```
app/
  Actions/        Leads/CreateLead, Leads/ChangeStage, FollowUps/CompleteFollowUp, Bookings/CreateBooking …
  Domain/         Matching/MatchScorer, Matching/MatchCriteria, Leads/AssignmentResolver, Support/PhoneNumber
  Enums/          SystemStage, FollowUpStatus, UnitStatus, MatchStatus
  Events/         LeadCreated, StageChanged, FollowUpDue, ConfigurationPriced
  Listeners/      RunMatchingForConfiguration, NotifyAssignee, RecordActivity
  Integrations/
    Contracts/    InboundAdapter (parse raw event → LeadData)
    Adapters/     WebsiteForm, ExcelImport, Portal99acresMail, MagicbricksMail, HousingMail, MetaLeadAds, WhatsAppCloud
    Pipeline/     IngestInboundEvent job, Normalizer, CustomerResolver, LeadResolver
    Http/         Webhook controllers + signature middleware
  Jobs/           RebuildDailyMetrics, SendDailyReport, SendWeeklyReport, SendMonthlyReport, PollLeadsMailbox
  Livewire/       Dashboard/, Leads/, Customers/, FollowUps/, Projects/, Matches/, Reports/, Settings/, Integrations/
  Models/         one per table; relationships, casts, scopes only
  Policies/       one per model; team scope lives here
  Queries/        DashboardMetrics, LeadListQuery, ReportQuery (read-side, no writes)
resources/views/components/ui/   design-system Blade components
resources/css/app.css            Tailwind v4 @theme tokens + dark theme
tests/Unit, tests/Feature, tests/Browser
```

**Conventions**

- Actions are single-purpose classes with `handle()`; they run in a DB transaction and fire events. No `LeadService` god classes.
- No repository layer: Eloquent models plus Query classes cover reads.
- Livewire class-based components (`app/Livewire`) for screens; Blade components for UI pieces; Alpine only for local UI state (menus, tabs, chart mounting).
- Approved packages: spatie/laravel-permission, spatie/laravel-activitylog, webklex/laravel-imap, maatwebsite/excel (import), giggsey/libphonenumber-for-php, Pest, Larastan, Pint. Anything else needs a reason in the PR.
- Every model with user data uses soft deletes; `Model::preventLazyLoading()` outside production.

## Security, roles and compliance

Permissions are checked on the server for every action, and data visibility follows ownership: executives see their own customers and leads, managers see their team, admins see everything.

| Role | Sees | Can | Cannot |
| --- | --- | --- | --- |
| Sales executive | Own customers, leads, follow-ups; all projects and availability | Create and work leads, log activity, schedule follow-ups, block a unit for 48 hours | Export, reassign, delete, change settings |
| Sales manager | Team’s records | Reassign, bulk update, export team data, approve unit blocks over 48 hours | Change integrations, roles or master data |
| Admin | Everything | Users, roles, master data, custom fields, integrations, report recipients, matching weights | — |

**Controls**

- Laravel Fortify login with two-factor authentication required for admins and managers; 30-minute idle session timeout.
- Policies on every model plus Livewire `#[Locked]` properties and authorization in each action method; hidden buttons are never the only guard.
- Rate limits on login (5/minute), public API and webhooks (60/minute per source).
- Webhook signatures verified: HMAC for website forms, `X-Hub-Signature-256` for Meta and WhatsApp.
- Integration secrets stored with Laravel’s encrypted cast; `.env` outside the web root.
- Audit log for logins, exports, deletions, stage changes, reassignments and setting changes.
- Exports are permission-gated, logged and limited to the user’s visible records.

**Personal data (India DPDP Act)**

- Record consent and source for every customer (which form or channel, when).
- “Do not contact” flag stops follow-up prompts, matching alerts and WhatsApp sends.
- An admin “erase customer” action anonymizes name, phone and email while keeping counts in reports, so a deletion request does not break analytics.

## Testing and quality gates

A module counts as done only when its screens, actions, permissions and tests all pass together in CI.

| Level | Tool | Must cover |
| --- | --- | --- |
| Unit | Pest | Match scoring for every criterion and tolerance edge; phone normalization; assignment rules; each portal email parser against saved sample emails |
| Feature | Pest + Livewire test helpers | Every Action; every Livewire action, including a forbidden-user case per policy; webhook signature pass/fail; duplicate event dropped; report totals equal the sum of their days |
| Browser | Pest browser testing (Playwright) | Quick Add lead, log call + schedule follow-up, move a lead to Won with a booking, dashboard filter, phone layout of the lead workspace |

**Definition of done (checked in GitHub Actions on every push)**

- [ ] `php artisan test` passes
- [ ] `vendor/bin/pint --test` is clean
- [ ] Larastan at level 6 passes
- [ ] No lazy-loading violations in the test run
- [ ] Migrations run up and down on a fresh MySQL 8 database
- [ ] New screens checked on the styleguide in light and dark themes and at 375 px width

## Delivery milestones

The build runs in six milestones, each a working slice deployed to a staging subdomain on the same cPanel account and signed off before the next starts.

1. **Foundation:** project setup, CI, design system and styleguide, auth with 2FA, roles and teams, master data, settings, audit log, cPanel staging deploy. *Gate: styleguide approved; login and roles tested.*
2. **Core CRM:** customers, requirements, leads, stages, follow-ups, activity timeline, lead workspace, pipeline board, calendar, Quick Add, global search. *Gate: an executive can work a lead from New to Lost or Won on a phone.*
3. **Projects and inventory:** projects, towers, configurations, units, price lists, availability grid, unit blocking, site visits with check-in and feedback, bookings with payment, loan and document tracking. *Gate: a booking marks the unit booked and the lead Won.*
4. **Ingestion:** pipeline, website form API, Excel import, three portal email parsers, Meta Lead Ads, WhatsApp Cloud API, integrations screen, review queue. *Gate: a real test lead from each source lands, deduplicates and is assigned.*
5. **Matching, dashboards, reports:** matching engine and inbox, `daily_metrics`, role dashboards, marketing spend and cost per booking, report pages, daily/weekly/monthly emails. *Gate: report totals reconcile with list counts for a test month.*
6. **Hardening and go-live:** custom fields, data migration from existing sheets, performance and security checks, backups verified by a restore, user guide, production deploy. *Gate: restore test passes; users trained.*

## Open questions

None of these block the Foundation milestone; each has a default the build uses until it is answered.

- [ ] How many projects and units are live today, and is there an existing lead sheet to migrate? (Default: Excel import at go-live.)
- [ ] Area basis: both carpet and saleable area are stored, and rates are shown on both side by side (decided).
- [ ] Bookings count immediately when entered; the manager is notified (decided).
- [ ] Brand name is Honour Housing. Still needed: logo and brand colours. (Default: neutral indigo accent until they arrive.)
- [ ] Working hours for the first-response rule and alerts: 9 am–8 pm, all 7 days (decided).
- [ ] Who owns the Meta Business, WhatsApp Business and portal accounts, so credentials can be connected in milestone 4?
- [ ] Does the cPanel plan allow 1-minute cron, IMAP, PHP 8.3+ and outbound HTTPS? (Check before milestone 1 ends.)

* [ ] Attendance: not needed (decided).
* [ ] Payment plans: a template per project, editable per booking (decided).
