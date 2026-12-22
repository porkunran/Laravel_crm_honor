<?php

use App\Actions\CustomFields\SaveCustomField;
use App\Models\Customer;

/** What a desktop and a phone do with the Milestone 6 screens, by mouse and keyboard. */
test('a follow-up is dragged to another day in the month', function () {
    [, $priya] = managerWithExecutive();
    // The 15th and 16th are in the month on show, whatever today is.
    $this->travelTo(now()->addMonth()->setDate(now()->addMonth()->year, now()->addMonth()->month, 10)->setTime(12, 0));
    $lead = enquire(actor: $priya, next: callAt(now()->setDay(15)->setTime(11, 30)));
    $this->actingAs($priya);
    $chip = "[wire\\:key='chip-{$lead->nextFollowUp->id}']";

    $page = visit('/follow-ups?view=month')->resize(1440, 900)->drag($chip, "[wire\\:key='cell-".now()->setDay(16)->toDateString()."']")->waitForText('Follow-up moved to 16');
    $page->assertNoSmoke();

    expect($lead->fresh()->nextFollowUp->due_at->format('d H:i'))->toBe('16 11:30');
});

test('custom fields are filled in and a customer is erased on a phone', function () {
    $admin = admin();
    $field = app(SaveCustomField::class)->handle(null, ['label' => 'Employer', 'entity' => 'customer', 'type' => 'text']);
    $customer = Customer::factory()->create(['name' => 'Bala K']);
    $this->actingAs($admin);

    $page = visit("/customers/{$customer->id}")->resize(375, 800)->click('Edit more details')->fill('#f-values-f'.$field->id, 'TCS')->click('[role=dialog]:visible button[type=submit]')->waitForText('Details saved')->assertSee('TCS');
    $page->press('Erase personal data')->waitForText('It cannot be undone')->screenshot(filename: 'm6-erase-375')->fill('#f-eraseWord', 'ERASE')->click('[wire\\:click=erase]')->waitForText('Personal data was erased')->assertNoSmoke();

    expect($customer->fresh()->erased_at)->not->toBeNull();
});
