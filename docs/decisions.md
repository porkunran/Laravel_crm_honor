# Decisions

Approved with the Milestone 1 plan. Where another document disagrees with this file, this file wins.

## Decided at kickoff

| Topic | Decision |
| --- | --- |
| Lead stages | 6 open stages: New, Contacted, Qualified, Visit scheduled, Visit done, Negotiation. Closed: Won, Lost, Disqualified |
| Call status | Separate from stage: Callback, RNR 1/2/3, Not responding, Future prospect. Set from the log-call outcome, shown on lead cards, filterable on the Leads list. Future prospect requires a revisit date and creates a follow-up for it |
| Excel leads | Name, Mobile, Source required. Other gaps import as "Incomplete" with an automatic first call. Automatic sources work the same way |
| Match outreach | Sending marks the match Contacted with a 2-day reminder. A lead opens on a reply or when the executive taps New lead |
| Visibility | Owning any lead of a customer gives read-only access to their full history. You act only on your own leads |

## Business-rule gaps

| # | Gap or conflict | Rule |
| --- | --- | --- |
| 1 | Project is required, but Scenario 1 has a customer no project fits | "Any / not sure" (as in the design) is stored as no project. One such open lead per customer |
| 2 | Nothing says what happens to a Won lead when its booking is cancelled | Lead becomes Lost, reason "Booking cancelled". Commission is reversed. The original booking still counts in its month; the cancellation is shown separately |
| 3 | When unanswered calls go to the manager, and what the next action is then | 3 retries: after 2 hours, the next day, then +3 days. The 4th missed call sets "Not responding" and gives the manager a "Manager review" follow-up. The gaps and the number of retries can be changed in Settings |
| 4 | A 2-hour RNR retry or 15-minute alert can fall after 8 pm | It moves to 9 am the next day. The first-response clock runs only 9 am–8 pm |
| 5 | Future prospects would be flagged stale after 7 days | Not stale until the revisit date passes |
| 6 | "Do not contact" stops follow-up prompts, but open leads need one | Setting it closes the customer's open leads as Lost, "Opted out" |
| 7 | Lost leads stay in matching: CLAUDE.md says all, one table lists only two reasons. "Bought elsewhere" is excluded forever in one place, 12 months in another | All lost reasons stay in. Bought elsewhere is excluded for 12 months (a setting). Opted out is excluded always |
| 8 | Scoring has no rule for missing details, minimum-only budgets, or carpet vs saleable | Missing = 0 points, shown as "not given". Below minimum budget = full points within 10%, then partial. Area and rate use saleable. Price excludes GST and registration |
| 9 | Alert "once per customer–configuration" vs "once per requirement × unit type" | Requirement × unit type, as in CLAUDE.md. A price change updates the score without a second alert |
| 10 | "Sold out" when no unit is Available would trigger if the last unit is only blocked for 48 h | Sold out only when every unit is booked or sold |
| 11 | Second broker refused: per customer or per project? | Per customer, while any broker-credited lead is open. If the customer already has a non-broker lead, a manager decides |
| 12 | KYC files are for the "CRM team", but only three roles exist | A separate "manage booking documents" permission: admins have it, others only if granted |
| 13 | Executive enters a mobile that belongs to a colleague's customer | They see only the name and owner. The new enquiry goes to the existing owner |
| 14 | Mobile rule allows Indian numbers only; NRI buyers would be rejected | Form keeps the 10-digit rule. Automatic sources accept foreign numbers instead of losing the lead |
| 15 | Daily email runs Mon–Sat but the team works 7 days, so Saturday is never reported | Monday's email covers Saturday and Sunday |

## Conflicts between the documents

| Conflict | Resolution |
| --- | --- |
| Phone bottom nav differs between architecture and prompts | Home, Leads, Follow-ups, Matches, Reports (prompts and all designs). Search goes in the top bar |
| Telecaller → sales "handover" vs one team | No handover. Phase is only a label |
| "5 required fields" vs 6 | 6 |
| Unknown email senders: ignored vs never lost | Kept 30 days and viewable, outside the review queue |
| Unit status is never hand-edited, but the Excel sheet has a status column | Import may set Available only. Existing sales are entered as bookings |
| Instagram message button is in the scenarios, but Instagram messaging is a later phase | Not shown at launch |
| Sending a match opens a lead (architecture) vs marks it Contacted | Contacted; a lead on a reply, New lead or an interested call |
| Exports: executives cannot export, but list screens have CSV | Button and route are limited to managers and admins |

## Technical

| Point | What we do |
| --- | --- |
| **"Never assume shell" vs `php artisan migrate`, `git pull` and Composer on the server** | Build locally and upload. Migrations run from a one-time cron command, or over SSH if your plan has it |
| Shared hosts often disable `proc_open`, which background scheduling needs | Run the queue inside the scheduler process, so it is not needed |
| 30-second polling would keep every session alive, so the 30-minute timeout never fires | Count only real user actions as activity |
| Medians cannot be summed from daily rows, and win/loss needs detail `daily_metrics` lacks | Counts and money come from `daily_metrics`. Medians and win/loss splits query leads directly |
| An embedded website form cannot hide an HMAC secret | HMAC for server-to-server posts. The embedded form is hosted by the CRM, with Turnstile when its keys are entered |
| 60 webhooks a minute per source could reject Meta or WhatsApp bursts | Limit applies to the public API. Correctly signed webhooks get a much higher limit |
| Undo import vs history that can never be deleted | Undo removes only untouched records. Anything worked on since is kept and listed |
| Erasing a customer must also cover copies | Also clears message text, raw payloads, import rows and KYC files |
| Later tables are needed earlier | `lead_sources` and basic `projects` move to M2, with a basic booking so Won works. M3 completes them |
| `audit_logs` vs activitylog; `role_permissions` vs spatie | Use the packages' own tables |

## Milestone 3: projects, visits, bookings, brokers

**Projects and units**

- A project being set up is a draft: only admins see it, and it is not offered for leads. Draft is a flag, not another status.
- Units have no price of their own. Price = saleable area × the unit type's rate.
- Executives block a unit for 48 hours and cannot extend it. Managers can block for longer, up to a limit in Settings (7 days unless changed), counted from the day they set it. Closing a lead frees the units blocked for it.
- A blocked unit can be booked only for the customer it is held for.

**Site visits**

- One visit per lead, tied to its Visit follow-up. One trip can cover the customer's other leads.
- A visit is finished only by the feedback form. No-show and cancelled visits create a call to plan a new date.
- Feedback has a fourth next step, "Follow up later". "Who decides" is an editable list.
- Reminders go out the day before and 2 hours before: email to the customer, in-app and email to the executive, with WhatsApp one tap away. Automatic WhatsApp needs the Cloud API (Milestone 4). A reminder is skipped if the visit was planned inside its window. Opted-out customers get none.

**Bookings**

- A unit is required once the project has units. Before that, the unit number is typed, and links itself when that unit is added.
- The payment plan must add up to the agreement value. Money received fills the milestones from the top. Paying more than the agreement value is refused.
- Payment reminders go out 7 days before the due date. A new date brings a new reminder.
- A registered booking cannot be cancelled.
- The lead's owner, their manager and the CRM team update a booking. Only managers and admins cancel it or take back a payment.
- "CRM team" is a switch on the person's form ("booking documents"). They see every booking and can open KYC files.
- Always required: PAN, Aadhaar, booking form. Also the agreement copy once the agreement is dated, and the loan letter once the loan is sanctioned.

**Brokers**

- Managers and admins keep the broker list. Only admins set rates, and approve and pay commission.
- When the source is Channel partner, the broker is required on the Add lead form. The broker must be in the register first.
- Excel and automatic leads may arrive without the broker's name. They are marked "Incomplete: broker", and Log call asks for it. The call can be saved without it, and the next call asks again.
- Naming the broker on such a lead gives the credit at once, because the source already says a broker brought it. On any other lead we already had, a manager decides.
- "Add to another project" carries the broker's credit over.
- Refused and waiting claims are kept. The enquiry itself is always saved.

## Milestone 4: lead sources, imports, WhatsApp

**Automatic leads**

- The mobile number decides who the customer is. The email decides only when no usable mobile came and exactly one customer has it.
- No name or no usable mobile, or a customer who asked not to be contacted: the enquiry waits in the review queue.
- An unknown project does not stop a lead. It is marked "Incomplete: project", what they asked about is kept in the message, and the executive chooses the project.
- Lines of a WhatsApp chat join the customer's open lead instead of counting as new enquiries. Messages from our own people's numbers are ignored.
- Only admins see Integrations and the review queue.

**WhatsApp**

- Free text only within 24 hours of the customer's last message, as WhatsApp requires. After that only an approved template, and only to customers who agreed. Writing to us counts as agreeing; otherwise the executive ticks it and is recorded. "Do not contact" withdraws it.
- Click-to-chat stays available next to sending from the CRM.
- WhatsApp alerts to executives (new lead, overdue; matches in Milestone 5) wait until 9 am when they arise at night.

**Excel**

- Imported leads do not start the 15-minute first-response clock, and each executive gets one alert for the whole file. If the importer ticks "These are new enquiries — start the first-call timer" (off by default), every row follows the normal live-lead rules: clock, escalation, and an alert for each lead.
- Managers and admins import leads. Only admins import projects, and only admins undo.
- "Update" changes name and email only, and only for customers the importer may edit.
- Imported units can only be Available. Units already sold are entered as bookings.
- Undo removes only what nobody has worked on since, for 24 hours.

**Kept for**

- Raw content 180 days, ignored emails 30 days, waiting enquiries until decided. Import files 180 days, or 30 if never imported.

**Ready-made website form**

- Hosted by the CRM and pasted into any website as one script or iframe line. Name and mobile are needed; email, project, budget and message are optional.
- It has no login or cookies, because browsers block those inside other websites. A token signed with the website secret takes their place.
- Spam: hidden field, 3-second minimum, limits per visitor, and Cloudflare Turnstile once its free keys are entered. If Cloudflare does not answer, the enquiry is let through.
- What the hidden field catches is kept under Ignored for 30 days. Other stopped visitors see why and keep what they typed.
- Numbers from outside India are accepted, as for other automatic leads.

## Milestone 5: matching, reports, marketing

**Matching**

- Sending project details marks the match Contacted, with a reminder after 2 days without a reply. A lead opens only when the customer replies on WhatsApp, when someone presses New lead, or when a logged call shows interest: Visit fixed, Callback or Future prospect. Connected marks the match Contacted, RNR leaves it waiting, Not interested and Wrong number dismiss it. The architecture file opened one on every send; that would fill the pipeline with leads nobody asked for.
- Something the customer or project does not state scores 0 for that point. A near fit earns half. Points and tolerances are settings, and the six points must add up to 100. Changed settings apply overnight.
- A project takes part while it takes enquiries and has a unit that is Available or Blocked, or no units entered yet.
- Left out: customers who opted out, customers with an open lead or live booking on that project, and customers who bought elsewhere in the last 12 months.
- A booking marks the requirement of its lead as fulfilled, and it stops matching. Unchanged copies made by "Add to another project" are the same need and are fulfilled with it. Other active requirements, such as an investor's second one, keep matching.
- Customers who booked with us in the last 12 months (a setting) are left out unless they have another active requirement.
- Cancelling the booking makes the requirement active again. Changing a fulfilled requirement on a lead that is still open does too.
- One alert per person and project, about a minute after the last change, so a price list with 10 changes sends one message. Each requirement and unit type is announced once, ever. Without an active owner the manager gets it; without any owner it waits in Matches.
- Untouched matches that stop fitting disappear. Dismissed ones stay dismissed.
- The inbox shows one row per customer and project, with the best unit type.

**Numbers**

- Every number has one definition, used for the table, for today and for the list behind it. A total therefore always equals its list.
- `daily_metrics` is counted again for all past days at 00:15, and every 5 minutes for past days whose records changed. Today is counted live and kept for 5 minutes.
- Conversion = bookings ÷ leads that were not disqualified. Win rate = won ÷ (won + lost). A cancelled booking still counts in the month it was made, and cancellations are counted separately.
- Visits and bookings count on the day they happen. The funnel instead follows the leads that came in during the period.
- A month or week that is still running is compared with the same number of days before.
- "Usual first response" is the median, in working minutes. Executives see "Contacted in time" instead.
- The dashboard has no stage filter: numbers of past days are not kept by stage. The Leads list and Pipeline have one.
- Win/loss and CSV exports of reports are for managers and admins. Every export is in the audit log.

**Report emails**

- Daily Monday to Saturday (Monday covers the weekend), weekly on Monday, monthly on the 1st. If the server was down, a report still goes out up to 3 hours late, and never twice.
- The "Top 3 reasons we lost leads" are a section of the monthly report, not a separate email.
- Addresses added in the settings get the whole company's weekly and monthly numbers.

**Marketing**

- Admins only. Spend is entered per campaign and month. Broker commission on bookings of the period, unless reversed, is added as spend of the lead's source.
- Return = booking value ÷ spend.
- Facebook and Instagram campaigns are created from their first lead. Portal leads do not name a package, so a package shows its spend only; its cost per lead is on the source. `utm_campaign` of website leads stays a note on the lead.

## Milestone 6: go-live

**Custom fields**

- Admins add fields for leads or customers: text, number, date or choice from a list. Answers are optional, so they never stop someone from saving a lead. What a field is for and its kind of answer cannot change later.
- A field or choice is hidden, never deleted; records keep their answers. Names of details the CRM already has (Budget, BHK, Location…) are refused, because matching and reports would not see them.
- They can be filtered in the Leads and Customers lists. They are not in Excel imports, matching or reports.

**Lead sources and calendar** (moved here from Milestone 2)

- Admins add, rename, order and hide sources. Leads that arrive by themselves keep their built-in source, also when it is renamed or hidden. At least one stays visible.
- Dragging a follow-up in the month calendar is the same as Move: the time stays, it counts towards the 3 moves, and a time that has passed is refused. On phones the calendar shows counts, and Move is used.

**Personal data (DPDP)**

- Every customer has a consent record from their first enquiry: from where, when, and who noted it. Consent to WhatsApp messages is separate. "Do not contact" and "Opted out" withdraw all of them.
- Only admins can erase a customer, by typing ERASE. It removes name, mobile, email, notes, messages, custom fields, papers and their copies in imports, stored enquiries, alerts and the audit log. The leads stay without a name, so reports still add up. It cannot be undone, and the same mobile later becomes a new customer.
- Refused while the customer has a booking that is not cancelled, a refund that is still due, or a running import. Amounts and dates of cancelled bookings are kept for the accounts.
- Backups still hold an erased customer for up to 14 days. After a restore, erasures made since that backup must be done again.

**Security**

- Downloads with customer details: 20 a minute per person, each written to the audit log.
- Pages cannot be shown inside other websites, except the enquiry form.
- KYC files and photos are only served by the CRM after a permission check.

**Speed**, measured with 50,160 leads (14,839 open) on a development Mac; shared hosting will be slower

- Home 0.4 to 0.65 seconds, Leads 0.2 to 0.3, everything else under 0.8. `scripts/speed.php` measures it again.
- Alerts about new matches are grouped in the database. Before, about 100,000 waiting matches ran out of memory and would have stopped all background work.

**Old lead sheets**

- Go in through Imports, up to 5,000 rows per file. The counts on the import page add up to the rows of the sheet.
- "Leads" is for lists of people to call: dated today, New. "Existing leads (history)" is for an export of the old CRM. It keeps the enquiry date, stage, call status, owner, last follow-up, lost reason and notes.
- Every old status is matched by a person to one of our stages, with a call status or a reason. Unknown people, sources, projects and lost reasons are matched on the same screen. The choices are kept for the next file; the old names stay on each lead's timeline.
- No first-response clock, no first call and no alerts to executives or managers. Only the person who started the import hears that it finished.
- Every open lead still has one next action (rule in CLAUDE.md). A next follow-up from today on is used, with its normal reminder. Without one, the lead gets "Review old lead" on a day the importer chooses (a week ahead by default), which never sends an alert.
- Reports use the original dates. A closed lead without a closed date counts on its last follow-up, or else its enquiry date. How fast and how often old leads were called is shown as "Not known (old CRM)".
- An old lead beyond New counts as contacted on its enquiry date, because the real day is not known.
- Won leads count as Won, without a booking: unit and price are not in a lead sheet. Booking counts and values do not include them. What the buyer wanted is no longer matched, until it is changed.
- The last follow-up is a line on the timeline, not a finished follow-up, so it does not change follow-up numbers.
- One open lead per customer and project: of two in the file the newest stays, and the older joins its timeline. A lead already open in the CRM is not changed.
- The same customer, project and enquiry date is the same lead, and is skipped. So a file can be imported again.
- People who left keep closed leads if they still have a (switched-off) user here. Their open leads wait for an owner.
- "Opted out" also sets "Do not contact", unless the customer enquired again later.
- Projects that fit old leads today are listed in Matches without an alert. What comes on sale later is alerted as usual.

## Tools and setup

- Packages added to the approved list: `laravel/fortify`; for tests only, `pest-plugin-laravel`, `pest-plugin-livewire` and `pest-plugin-browser`.
- Pest 4 and activitylog 4, because their next versions need PHP 8.4. Playwright is pinned to 1.59.1: the Pest browser plugin cannot start newer versions.
- Local MySQL 8.4 from Homebrew on port 3307. XAMPP's MariaDB is not used.
- MySQL 8.4 and MariaDB 10.6 are both supported; CI runs all tests on both. On MariaDB `.env` has `DB_CONNECTION=mariadb`.
- Business times (due, scheduled, blocked until, occurred, closed, ...) are `dateTime` columns, never `timestamp`. MariaDB before 10.10 adds ON UPDATE CURRENT_TIMESTAMP to the first `timestamp not null` of a table, so editing a visit moved it to "now". Only `timestamps()`, `softDeletes()` and Laravel's own tables use `timestamp`, always nullable. `DateColumnsTest` guards this.
- Database connections use +05:30. Changing that would shift `created_at` and `updated_at` but not the `dateTime` columns.
- This folder has its own Git repository.
- `maatwebsite/excel` 4 came one milestone early, for the unit upload.
- The menu lists only screens that exist.
- ApexCharts is pinned to 4.7.0. Later versions replaced the MIT licence with their own, which must be read before upgrading.
