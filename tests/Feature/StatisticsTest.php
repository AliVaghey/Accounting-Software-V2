<?php

use App\Models\Contact;
use App\Models\Tag;
use App\Models\Transaction;
use App\Models\User;
use Illuminate\Support\Carbon;
use Livewire\Livewire;

test('filters all results by both Persian dates and loads matching entries on demand', function () {
    $this->travelTo(Carbon::parse('2025-03-20 12:00:00', 'UTC'));
    $user = User::factory()->create();
    $tag = Tag::factory()->for($user)->create(['name' => 'Groceries']);
    $contact = Contact::factory()->for($user)->create(['name' => 'Corner Market']);
    $entries = Transaction::factory()->for($user);
    $entries->create(['description' => 'Before midnight', 'amount' => 9000, 'created_at' => '2025-03-19 20:29:59']);
    $entries->for($contact)->create(['description' => 'First second', 'amount' => 3000, 'created_at' => '2025-03-19 20:30:00'])->tags()->attach($tag);
    $entries->income()->create(['description' => 'Last second', 'amount' => 7000, 'created_at' => '2025-03-20 20:29:59']);
    $entries->create(['description' => 'Next midnight', 'amount' => 11000, 'created_at' => '2025-03-20 20:30:00']);

    Livewire::actingAs($user)->test('statistics-report')
        ->assertSee('1403/12/01')->assertSee('1403/12/30')->assertSee('3 transactions')
        ->assertDontSee('Last second')
        ->call('openCalendar', 'start')->assertSee('30 Esfand 1403')
        ->call('selectDay', 30)->assertSee('Apply to update the report.')->assertSee('3 transactions')
        ->call('applyDates')->assertSee('2 transactions')->assertSee('7,000')->assertSee('3,000')
        ->assertSee('Groceries')->assertSee('100.0%')->assertSee('Corner Market')->assertSee('30.0%')
        ->assertDontSee('Last second')
        ->call('toggleTransactions')
        ->assertSeeInOrder(['Last second', 'First second'])
        ->assertDontSee('Before midnight')->assertDontSee('Next midnight');
});

test('browses across the Persian new year and rejects reversed ranges without changing results', function () {
    $this->travelTo(Carbon::parse('2026-03-20 12:00:00', 'UTC'));
    $user = User::factory()->create();
    Transaction::factory()->for($user)->create(['description' => 'Still in the applied range']);

    Livewire::actingAs($user)->test('statistics-report')
        ->call('toggleTransactions')->assertSee('Still in the applied range')
        ->call('openCalendar', 'start')
        ->assertSee('29 Esfand 1404')->assertDontSee('30 Esfand 1404')
        ->call('stepCalendarMonth', 1)->assertSee('1 Farvardin 1405')
        ->call('selectDay', 1)
        ->call('applyDates')->assertHasErrors('dateRange')
        ->assertSee('Choose an end date on or after the start date.')
        ->assertSee('Still in the applied range')
        ->call('openCalendar', 'end')->call('showCalendarMonth', 1405, 1)->call('selectDay', 1)
        ->call('applyDates')->assertHasNoErrors()->assertDontSee('Still in the applied range')
        ->assertSee('Load transactions')
        ->call('toggleTransactions')->assertSee('No transactions in this date range.');
});

test('shows matching tag shares and only includes the current account in every breakdown and list', function () {
    $this->freezeTime();
    $user = User::factory()->create();
    $otherUser = User::factory()->create();
    $tag = Tag::factory()->for($user)->create(['name' => '<b>Food</b>', 'color' => '#a5d6c0']);
    $incomeTag = Tag::factory()->for($user)->create(['name' => 'Legacy income tag']);
    $foreignTag = Tag::factory()->for($otherUser)->create(['name' => 'Private tag']);
    $foreignContact = Contact::factory()->for($otherUser)->create(['name' => 'Private contact']);
    $contact = Contact::factory()->for($user)->create(['name' => '<em>Sam</em>']);
    Transaction::factory()->for($user)->for($contact)->create(['amount' => 7000])->tags()->attach($tag);
    Transaction::factory()->for($user)->for($foreignContact)->create(['amount' => 3000])->tags()->attach($foreignTag);
    Transaction::factory()->for($user)->for($contact)->income()->create(['amount' => 5000, 'description' => '<strong>Refund</strong>'])->tags()->attach($incomeTag);
    Transaction::factory()->for($otherUser)->for($contact)->create(['amount' => 99999, 'description' => 'Private transaction'])->tags()->attach($tag);

    Livewire::actingAs($user)->test('statistics-report')
        ->assertSee('3 transactions')->assertSee('10,000')->assertSee('5,000')
        ->assertSeeInOrder(['&lt;b&gt;Food&lt;/b&gt;', '7,000', '70.0%', 'Untagged', '3,000', '30.0%'], false)
        ->assertSeeInOrder(['&lt;em&gt;Sam&lt;/em&gt;', '12,000', '80.0%'], false)
        ->assertSee('stroke="#a5d6c0"', false)->assertSee('stroke-dasharray="70 100"', false)
        ->assertDontSee('Legacy income tag')
        ->call('toggleTransactions')
        ->assertSee('&lt;strong&gt;Refund&lt;/strong&gt;', false)->assertDontSee('<strong>Refund</strong>', false)
        ->assertDontSee('Legacy income tag')->assertDontSee('Private tag')->assertDontSee('Private contact')->assertDontSee('Private transaction');
});

test('paginates the loaded list while keeping all matching entries in the totals', function () {
    $this->freezeTime();
    $user = User::factory()->create();
    Transaction::factory()->for($user)->create(['description' => 'Older by ID', 'amount' => 1000]);
    Transaction::factory()->for($user)->count(20)->create(['description' => 'First page entry', 'amount' => 1000]);

    Livewire::actingAs($user)->test('statistics-report')
        ->assertSee('21 transactions')->assertSee('21,000')
        ->call('toggleTransactions')->assertSee('Page 1')->assertDontSee('Older by ID')
        ->call('nextPage', 'transactionPage')->assertSee('Page 2')->assertSee('Older by ID')->assertDontSee('First page entry')
        ->dispatch('transaction-saved')->assertSee('Page 1')->assertSee('First page entry');
});

test('refuses statistics component access without authentication', function () {
    Livewire::test('statistics-report')->assertForbidden();
});
