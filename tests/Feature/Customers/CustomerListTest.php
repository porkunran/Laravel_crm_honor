<?php

use App\Livewire\Customers\Index;
use App\Models\Customer;
use App\Models\Lead;
use Livewire\Livewire;

beforeEach(function () {
    [$this->manager, $this->priya] = managerWithExecutive();
    $customer = fn (string $name, string $phone, string $email) => Customer::factory()->create(['name' => $name, 'primary_phone' => $phone, 'email' => $email, 'owner_id' => $this->priya->id]);
    $this->open = $customer('Anitha R', '+919840011111', 'anitha@example.com');
    $this->lost = $customer('Bala K', '+919840022222', 'bk@example.org');
    $this->future = $customer('Charu M', '+919840033333', 'charu@example.net');
    Lead::factory()->ownedBy($this->priya)->create(['customer_id' => $this->open->id]);
    Lead::factory()->ownedBy($this->priya)->lost()->create(['customer_id' => $this->open->id]);
    Lead::factory()->ownedBy($this->priya)->lost()->create(['customer_id' => $this->lost->id]);
    Lead::factory()->ownedBy($this->priya)->create(['customer_id' => $this->future->id, 'call_status_id' => option('call_status.future_prospect')->id]);
    $this->shows = fn (Customer ...$expected) => fn ($customers) => $customers->pluck('id')->all() === array_map(fn (Customer $customer) => $customer->id, $expected);
});

test('customers are found by name, mobile and email', function (string $term) {
    Livewire::actingAs($this->priya)->test(Index::class)->set('search', $term)->assertViewHas('customers', ($this->shows)($this->lost))->assertSee(route('customers.show', $this->lost));
})->with(['bala', '98400 22222', '22222', '+91 98400 22222', 'bk@example.org']);

test('chips narrow the list and count', function () {
    Livewire::actingAs($this->priya)->test(Index::class)->assertViewHas('counts', ['all' => 3, 'open' => 2, 'lost' => 1, 'future' => 1])
        ->call('choose', 'open')->assertViewHas('customers', ($this->shows)($this->open, $this->future))
        ->call('choose', 'lost')->assertViewHas('customers', ($this->shows)($this->lost))
        ->call('choose', 'future')->assertViewHas('customers', ($this->shows)($this->future))
        ->call('choose', 'nonsense')->assertViewHas('customers', fn ($customers) => $customers->count() === 3);
});

test('managers filter by owner', function () {
    $unowned = Customer::factory()->create();
    Lead::factory()->ownedBy($this->manager)->create(['customer_id' => $unowned->id]);
    $unowned->update(['owner_id' => null]);

    Livewire::actingAs($this->manager)->test(Index::class)->assertViewHas('customers', fn ($customers) => $customers->count() === 4)
        ->set('owner', (string) $this->priya->id)->assertViewHas('customers', ($this->shows)($this->open, $this->lost, $this->future))
        ->set('owner', 'none')->assertViewHas('customers', ($this->shows)($unowned));
});

test('people only find customers they may see', function () {
    $stranger = executive();
    Livewire::actingAs($stranger)->test(Index::class)->assertSee('No customers yet')->set('search', 'Anitha')->assertSee('No customers match')
        ->set('search', '')->set('owner', (string) $this->priya->id)->assertViewHas('customers', ($this->shows)());
    $this->get(route('customers.show', $this->open))->assertForbidden();
    auth()->logout();
    $this->get(route('customers.index'))->assertRedirect('/login');
});
