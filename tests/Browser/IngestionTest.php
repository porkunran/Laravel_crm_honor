<?php

use App\Actions\Imports\CheckImport;
use App\Actions\Imports\RunImport;
use App\Actions\Imports\StartImport;
use App\Actions\WhatsApp\ReceiveWhatsAppMessage;
use App\Enums\DuplicateChoice;
use App\Enums\EventOutcome;
use App\Enums\EventStatus;
use App\Enums\ImportKind;
use App\Enums\IntegrationKind;
use App\Enums\TemplatePurpose;
use App\Enums\Theme;
use App\Models\Import;
use App\Models\InboundEvent;
use App\Models\Lead;
use App\Models\LeadForm;
use App\Models\ProjectAlias;
use App\Models\User;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;

const NO_SIDEWAYS_SCROLL = 'document.documentElement.scrollWidth <= window.innerWidth';

/** Every source connected, one of them failing, with arrivals, reviews and imports. @return array<string, int> */
function busyIntake(User $admin): array
{
    Storage::fake();
    [, $priya] = managerWithExecutive();
    $project = projectWithUnits('A101');
    $website = connected(IntegrationKind::Website);
    connected(IntegrationKind::PortalEmail, ['senders' => [['pattern' => '*@alerts-from-a-very-long-portal-name.example.com', 'portal' => 'housing']]])->update(['last_checked_at' => now()]);
    $meta = connected(IntegrationKind::Meta);
    $meta->update(['last_error' => 'The access token has expired or was withdrawn. Create a new one in Meta and save it here.', 'last_error_at' => now()]);
    $whatsApp = connected(IntegrationKind::WhatsApp);
    template(TemplatePurpose::Outreach, ['body' => 'Hello {{1}}, thank you for your interest in our homes. When is a good time to talk?']);
    ProjectAlias::create(['project_id' => $project->id, 'alias' => 'Skyline Phase Two by Honour', 'alias_key' => 'skylinephasetwobyhonour']);
    LeadForm::create(['integration_id' => $meta->id, 'external_id' => '777', 'name' => 'December offer: 2 and 3 BHK homes on OMR with brochure', 'questions' => [['key' => 'full_name', 'label' => 'Full name'], ['key' => 'phone_number', 'label' => 'Phone number'], ['key' => 'q', 'label' => 'When do you plan to buy your next home?']]]);

    $lead = enquire(['source_id' => source('facebook_ad')->id, 'form_name' => 'December offer: 2 and 3 BHK homes on OMR with brochure', 'project_unknown' => true]);
    $lead->update(['owner_id' => $priya->id]);
    $event = fn (array $data) => InboundEvent::create($data + ['integration_id' => $website->id, 'external_id' => uniqid(), 'source_key' => 'website', 'form_name' => 'Brochure form', 'payload' => ['name' => 'Karthik', 'mobile' => '98400', 'message' => 'Please call me about the two bedroom flats'], 'status' => EventStatus::Review, 'received_at' => now(), 'title' => 'Karthik Raman']);
    $event(['status' => EventStatus::Processed, 'outcome' => EventOutcome::NewLead, 'lead_id' => $lead->id, 'title' => $lead->customer->name]);
    $event(['problem' => '"98400" is not a mobile number we can call']);
    app(ReceiveWhatsAppMessage::class)->handle($event(['integration_id' => $whatsApp->id, 'status' => EventStatus::Processed, 'outcome' => EventOutcome::Message, 'lead_id' => $lead->id]), $lead, 'Is it available?', false);

    $import = function (array $rows) use ($admin): Import {
        $import = app(StartImport::class)->handle(ImportKind::Leads, workbook(['Sheet1' => [['Name', 'Mobile', 'Source', 'Project', 'Budget from', 'Budget to', 'Location'], ...$rows]], 'housing-expo-december-leads-final.xlsx'), $admin);

        return $import;
    };
    $mapping = $import([['Nisha', '9840011111', 'Walk-in', '', '', '', '']]);
    $preview = $import([['Nisha Prakash', '9840011112', 'Walk-in', $project->name, '45 L', '60 L', 'Perungudi'], ['Arun', '984001234', 'Walk-in', '', '60 L', '45 L', 'Perungudy'], ['Prem', '9840012345', 'Walk-in', '', '', '', '']]);
    app(CheckImport::class)->handle($preview, $preview->mapping, $admin);
    $done = $import([['Divya', '9840011113', 'Walk-in', '', '', '', ''], ['Bad', '12', 'Walk-in', '', '', '', '']]);
    app(CheckImport::class)->handle($done, $done->mapping, $admin);
    app(RunImport::class)->handle($done->refresh(), DuplicateChoice::Add, $admin);

    return ['MAPPING' => $mapping->id, 'PREVIEW' => $preview->id, 'DONE' => $done->id, 'LEAD' => $lead->id];
}

test('import, integration and lead screens fit and run cleanly', function (string $path, int $width, string $theme) {
    $admin = admin();
    $admin->update(['theme' => Theme::from($theme)]);
    $ids = busyIntake($admin);
    $this->actingAs($admin);

    visit(strtr($path, array_map(strval(...), $ids)))->resize($width, 900)->assertNoSmoke()->assertDontSee('Something went wrong')
        ->assertScript(NO_SIDEWAYS_SCROLL, true)->assertScript('document.documentElement.classList.contains("dark")', $theme === 'dark')
        ->screenshot(filename: 'm4-'.trim(preg_replace('/[^a-z0-9]+/i', '-', $path), '-')."-{$width}-{$theme}");
})->with(['/imports', '/imports/MAPPING', '/imports/PREVIEW', '/imports/DONE', '/settings/integrations', '/leads', '/leads/LEAD'])->with([375, 1440])->with(['light', 'dark']);

test('the sheets open and fit', function (int $width, string $theme) {
    $admin = admin();
    $admin->update(['theme' => Theme::from($theme)]);
    $ids = busyIntake($admin);
    $this->actingAs($admin);
    $shot = "{$width}-{$theme}";

    foreach (['connect' => ['[aria-label="Change WhatsApp Business"]', 'Verify token'], 'website' => ['[aria-label="Change Website forms"]', 'Form address'], 'review' => ['[aria-label="Open Karthik Raman"]', 'What we received'], 'form' => ['[aria-label^="Edit December offer"]', 'What each answer fills'], 'template' => ['[aria-label^="Edit Outreach"]', 'Used for']] as $name => [$button, $see]) {
        visit('/settings/integrations')->resize($width, 900)->click($button)->assertSee($see)->assertScript(NO_SIDEWAYS_SCROLL, true)->assertNoSmoke()->wait(0.4)->screenshot(filename: "m4-sheet-{$name}-{$shot}");
    }

    visit("/imports/{$ids['PREVIEW']}")->resize($width, 900)->click('[aria-label="Edit row 3"]')->assertSee('Save and check again')->assertScript(NO_SIDEWAYS_SCROLL, true)->assertNoSmoke()->wait(0.4)->screenshot(filename: "m4-sheet-row-{$shot}");
    visit("/leads/{$ids['LEAD']}")->resize($width, 900)->click('button:has-text("WhatsApp"):visible')->assertSee('Send from the CRM')->assertScript(NO_SIDEWAYS_SCROLL, true)->assertNoSmoke()->wait(0.4)->screenshot(filename: "m4-sheet-message-{$shot}");
})->with([375, 1440])->with(['light', 'dark']);

test('the ready-made form works inside another website, on a phone and a desktop', function (int $width, string $theme) {
    connected(IntegrationKind::Website);
    $project = projectWithUnits('A101');
    File::put(public_path('embed-test.html'), '<!DOCTYPE html><title>Another website</title><meta name="viewport" content="width=device-width"><body style="background:'.($theme === 'dark' ? '#161b26' : '#fff').'"><h1>Our homes</h1><div id="here"></div><script>const tag = document.createElement("script"); tag.src = "/enquiry-form.js"; tag.dataset.form = "Home page"; tag.dataset.theme = "'.$theme.'"; tag.dataset.project = '.json_encode($project->name).'; here.append(tag)</script>');

    try {
        $page = visit('/embed-test.html')->resize($width, 900)->assertScript(NO_SIDEWAYS_SCROLL, true);
        $page->assertScript('document.querySelectorAll("iframe").length', 1)->wait(1)->assertScript('(() => { const f = document.querySelector("iframe"), d = f.contentDocument; return d.documentElement.scrollHeight <= f.offsetHeight + 1 && d.documentElement.scrollWidth <= f.offsetWidth && d.querySelector("[name=project]").value !== "" })()', true)
            ->screenshot(filename: "m4-embed-{$width}-{$theme}");
    } finally {
        File::delete(public_path('embed-test.html'));
    }

    visit('/enquiry-form?form=Home+page&theme='.$theme)->resize($width, 900)->fill('#f-name', 'Nisha P')->fill('#f-mobile', '984')->wait(3)->click('button:has-text("Send enquiry")')->assertSee('Enter a 10-digit mobile number')->screenshot(filename: "m4-embed-error-{$width}-{$theme}")
        ->fill('#f-mobile', '98400 12345')->click('button:has-text("Send enquiry")')->assertSee('We have your enquiry')->assertNoSmoke()->assertScript(NO_SIDEWAYS_SCROLL, true)->screenshot(filename: "m4-embed-sent-{$width}-{$theme}");
    expect(Lead::sole()->form_name)->toBe('Home page');
})->with([375, 1440])->with(['light', 'dark']);

test('a manager fixes and imports a file on a phone', function () {
    Storage::fake();
    $manager = manager();
    $this->actingAs($manager);
    $import = app(StartImport::class)->handle(ImportKind::Leads, workbook(['Sheet1' => [['Name', 'Mobile', 'Source', 'Budget from', 'Budget to'], ['Nisha', '9840011111', 'Walk-in', '60 L', '45 L']]]), $manager);

    visit("/imports/{$import->id}")->resize(375, 800)->click('button:has-text("Next: check the rows")')->assertSee('1 row needs fixing')->click('button:has-text("Swap")')->assertSee('Import 1 row')
        ->click('button:has-text("Import 1 row")')->assertSee('Import finished')->assertNoSmoke()->assertScript(NO_SIDEWAYS_SCROLL, true);
    expect(Lead::count())->toBe(1);
});

test('old leads are matched, checked and imported, on every screen size', function (int $width, string $theme) {
    Storage::fake();
    $admin = admin();
    $admin->update(['theme' => Theme::from($theme)]);
    $this->actingAs($admin);
    $rows = [['Name', 'Mobile', 'Created On', 'Lead Status', 'Source', 'Lead Owner', 'Reason', 'Remarks'],
        ['Nisha Prakash', '9840011111', '05/03/2025', 'Hot', 'Walk-in', 'Somebody Who Left Long Ago', '', 'Wants east facing'], ['Arun', '9840011112', '2025-04-06', 'Closed after many calls without any answer', 'Walk-in', '', 'Moved to another city for work', ''],
        ['Divya', '9840011113', '07/05/2025', 'Booked', 'Old hoarding', '', '', ''], ['Prem', '98400', '07/05/2025', 'RNR 2', 'Walk-in', '', '', '']];
    $import = app(StartImport::class)->handle(ImportKind::History, workbook(['Export' => $rows]), $admin);
    $shot = "{$width}-{$theme}";

    visit('/imports?kind=history')->resize($width, 900)->assertSee('Your export from the old CRM works as it is')->assertScript(NO_SIDEWAYS_SCROLL, true)->assertNoSmoke()->screenshot(filename: "history-upload-{$shot}");
    $page = visit("/imports/{$import->id}")->resize($width, 900)->click('button:has-text("Next: match old names")')->assertSee('Say what each name of your old CRM is here')->assertScript(NO_SIDEWAYS_SCROLL, true)
        ->click('button:has-text("Next: check the rows")')->assertSee('Choose what this is here')->wait(0.3)->screenshot(filename: "history-names-{$shot}");

    // Statuses with one row each stay in the order of the file.
    $page->select('[name="choices.status.1.stage"]', (string) option('stage.lost')->id)->assertSee('Reason, if the row has none')->select('[name="choices.status.1.reason"]', (string) option('lost_reason.not_responding')->id)
        ->select('[name="choices.lost_reason.0.to"]', (string) option('lost_reason.location')->id)->select('[name="choices.owner.0.to"]', '0')->select('[name="choices.source.0.to"]', (string) source()->id)
        ->click('button:has-text("Next: check the rows")')->assertSee('1 row needs fixing')->assertSee('Review old open leads by')->assertScript(NO_SIDEWAYS_SCROLL, true)->screenshot(filename: "history-preview-{$shot}")
        ->click('button:has-text("Import 3 rows")')->assertSee('Import finished')->assertScript(NO_SIDEWAYS_SCROLL, true)->assertNoSmoke();
    expect(Lead::count())->toBe(3);

    visit('/leads/'.Lead::whereNull('closed_at')->sole()->id)->resize($width, 900)->assertSee('Review old lead')->assertNoSmoke()->assertScript(NO_SIDEWAYS_SCROLL, true)->screenshot(filename: "history-lead-{$shot}");
})->with([375, 1440])->with(['light', 'dark']);
