<?php

use App\Models\Contact;
use App\Models\Tag;
use App\Models\Transaction;
use App\Models\User;
use Livewire\Features\SupportLockedProperties\CannotUpdateLockedPropertyException;
use Livewire\Livewire;

test('shows separate contact balances excluding ordinary and foreign transactions', function () {
    $user = User::factory()->create();
    $contact = Contact::factory()->for($user)->create();
    Transaction::factory()->loan()->for($user)->for($contact)->create(['amount' => 6000000000]);
    Transaction::factory()->loan()->income()->for($user)->for($contact)->create(['amount' => 1000000000]);
    Transaction::factory()->debt()->income()->for($user)->for($contact)->create(['amount' => 8000]);
    Transaction::factory()->debt()->for($user)->for($contact)->create(['amount' => 3000]);
    Transaction::factory()->for($user)->for($contact)->create(['amount' => 90000]);
    Transaction::factory()->loan()->for($contact)->create(['amount' => 70000]);
    Transaction::factory()->loan()->for($user)->create(['amount' => 40000]);

    $this->actingAs($user)->get(route('contacts.show', $contact))->assertOk()
        ->assertViewHas('loanBalance', 5000000000)->assertViewHas('debtBalance', 5000)
        ->assertSee('5,000,000,000')->assertSee('5,000');
});

test('preserves negative balances after overpayment', function (string $ledgerType, bool $isIncome) {
    $user = User::factory()->create();
    $contact = Contact::factory()->for($user)->create();
    Transaction::factory()->for($user)->for($contact)->create([
        'ledger_type' => $ledgerType, 'is_income' => $isIncome, 'amount' => 2500,
    ]);

    Livewire::actingAs($user)->test('contact-ledger', ['contactId' => $contact->id, 'ledgerType' => $ledgerType])
        ->assertSet('balance', -2500)->assertSee('-2,500');
})->with(['loan repayment' => ['loan', true], 'debt repayment' => ['debt', false]]);

test('opens the protected history with its own editor and empty state', function (string $ledgerType, string $routeName) {
    $user = User::factory()->create();
    $contact = Contact::factory()->for($user)->create();

    $this->actingAs($user)->get(route($routeName, $contact))->assertOk()->assertViewIs('contacts.history')
        ->assertSeeLivewire('contact-ledger')->assertSee($contact->name)
        ->assertSee('No '.$ledgerType.' transactions yet')->assertSee('0 transactions shown')
        ->assertSee('id="add-'.$ledgerType.'-transaction-modal"', false)
        ->assertSee('id="add-transaction-modal"', false);
})->with(['loans' => ['loan', 'contacts.loans'], 'debts' => ['debt', 'contacts.debts']]);

test('redirects guests away from histories', function (string $routeName) {
    $this->get(route($routeName, Contact::factory()->create()))->assertRedirect(route('login'));
})->with(['contacts.loans', 'contacts.debts']);

test('hides foreign and missing contact histories', function (string $routeName) {
    $user = User::factory()->create();

    $this->actingAs($user)->get(route($routeName, Contact::factory()->create()))->assertNotFound();
    $this->get(route($routeName, 999999))->assertNotFound();
})->with(['contacts.loans', 'contacts.debts']);

test('lists only the selected contact and ledger in ordered infinite batches', function (string $ledgerType) {
    $user = User::factory()->create();
    $contact = Contact::factory()->for($user)->create();
    foreach (range(1, 26) as $number) {
        Transaction::factory()->for($user)->for($contact)->create([
            'ledger_type' => $ledgerType, 'amount' => 100, 'description' => sprintf('Ledger entry %02d', $number),
            'created_at' => '2026-12-01 12:00:00',
        ]);
    }
    Transaction::factory()->for($user)->for($contact)->create(['description' => 'Ordinary payment']);
    Transaction::factory()->for($user)->for($contact)->create([
        'ledger_type' => $ledgerType === 'loan' ? 'debt' : 'loan', 'description' => 'Other ledger',
    ]);
    Transaction::factory()->for($user)->create(['ledger_type' => $ledgerType, 'description' => 'Other contact']);
    Transaction::factory()->for($contact)->create(['ledger_type' => $ledgerType, 'description' => 'Other account']);
    $descriptions = array_map(fn (int $number): string => sprintf('Ledger entry %02d', $number), range(26, 1));

    Livewire::actingAs($user)->test('contact-ledger', ['contactId' => $contact->id, 'ledgerType' => $ledgerType])
        ->assertSeeInOrder(array_slice($descriptions, 0, 12))->assertDontSee('Ledger entry 14')
        ->assertSee('2,600')->assertSee('12 transactions shown')
        ->call('loadMore')->assertSeeInOrder(array_slice($descriptions, 0, 24))->assertDontSee('Ledger entry 02')
        ->call('loadMore')->assertSeeInOrder($descriptions)->assertSee('26 transactions shown')
        ->assertDontSee('Load more transactions')->call('loadMore')->assertSet('visibleCount', 36)
        ->assertDontSee('Ordinary payment')->assertDontSee('Other ledger')->assertDontSee('Other contact')->assertDontSee('Other account');
})->with(['loan', 'debt']);

test('creates ledger transactions for the fixed contact with the correct balance direction', function (string $ledgerType, bool $isIncome, int $expectedBalance) {
    $user = User::factory()->create();
    $contact = Contact::factory()->for($user)->create(['name' => 'Sara Ahmadi']);
    $otherContact = Contact::factory()->for($user)->create(['name' => 'Other person']);

    Livewire::actingAs($user)->test('add-transaction-modal', ['fixedContactId' => $contact->id, 'ledgerType' => $ledgerType])
        ->dispatch('open-'.$ledgerType.'-transaction-modal')->assertSet('contactId', (string) $contact->id)
        ->assertSee('Contact: Sara Ahmadi')->assertDontSee('Other person')->assertDontSee('Choose a contact')
        ->set('contactId', (string) $otherContact->id)->set('amount', '1234567')->set('description', '  Settlement  ')
        ->call('save', $isIncome)->assertHasNoErrors()->assertSet('isOpen', false)
        ->assertDispatched('transaction-saved', message: 'Transaction created.');

    $this->assertDatabaseHas('transactions', [
        'user_id' => $user->id, 'contact_id' => $contact->id, 'ledger_type' => $ledgerType,
        'is_income' => $isIncome, 'amount' => 1234567, 'description' => 'Settlement',
    ]);
    $this->assertDatabaseCount('transactions', 1);
    expect($contact->ledgerBalance($ledgerType))->toBe($expectedBalance);
})->with([
    'lend money' => ['loan', false, 1234567], 'receive repayment' => ['loan', true, -1234567],
    'borrow money' => ['debt', true, 1234567], 'repay debt' => ['debt', false, -1234567],
]);

test('keeps ordinary transactions outside the contact ledgers', function () {
    $user = User::factory()->create();
    $contact = Contact::factory()->for($user)->create();

    Livewire::actingAs($user)->test('add-transaction-modal')->call('open')
        ->set('contactId', (string) $contact->id)->set('amount', '500')->call('save', false)->assertHasNoErrors();

    expect($user->transactions()->sole()->ledger_type)->toBeNull();
    expect($contact->ledgerBalance('loan'))->toBe(0);
    expect($contact->ledgerBalance('debt'))->toBe(0);
});

test('validates ledger entries and clears cancelled editor state', function () {
    $user = User::factory()->create();
    $contact = Contact::factory()->for($user)->create();

    Livewire::actingAs($user)->test('add-transaction-modal', ['fixedContactId' => $contact->id, 'ledgerType' => 'loan'])
        ->call('open')->set('amount', '1.5')->call('save', false)->assertHasErrors(['amount'])
        ->assertSee('Enter a whole amount of up to 12 digits.')->assertNotDispatched('transaction-saved')
        ->call('close')->call('open')->assertSet('amount', '')->assertSet('description', '')
        ->assertSet('contactId', (string) $contact->id)->assertHasNoErrors();

    $this->assertDatabaseCount('transactions', 0);
});

test('edits a ledger entry without moving its contact or classification', function (string $ledgerType) {
    $user = User::factory()->create();
    $contact = Contact::factory()->for($user)->create();
    $transaction = Transaction::factory()->for($user)->for($contact)->create(['ledger_type' => $ledgerType, 'amount' => 1000]);
    $tag = Tag::factory()->for($user)->create();
    $transaction->tags()->attach($tag);

    Livewire::actingAs($user)->test('add-transaction-modal', ['fixedContactId' => $contact->id, 'ledgerType' => $ledgerType])
        ->dispatch('edit-'.$ledgerType.'-transaction', transactionId: $transaction->id)->assertSet('amount', '1000')
        ->set('contactId', null)->set('amount', '2000')->call('save', true)->assertHasNoErrors()
        ->assertDispatched('transaction-saved', message: 'Transaction updated.');

    expect($transaction->fresh())->contact_id->toBe($contact->id)->ledger_type->toBe($ledgerType)
        ->amount->toBe(2000)->is_income->toBeTrue();
    $this->assertDatabaseCount('transactions', 1);
    $this->assertDatabaseCount('tag_transaction', 0);
})->with(['loan', 'debt']);

test('preserves ledger association when editing from the general transaction list', function () {
    $user = User::factory()->create();
    $contact = Contact::factory()->for($user)->create();
    $otherContact = Contact::factory()->for($user)->create();
    $transaction = Transaction::factory()->loan()->for($user)->for($contact)->create();

    Livewire::actingAs($user)->test('add-transaction-modal')->call('edit', $transaction->id)
        ->assertDontSee('Choose a contact')->set('contactId', (string) $otherContact->id)
        ->set('amount', '1500')->call('save', false)->assertHasNoErrors();

    expect($transaction->fresh())->contact_id->toBe($contact->id)->ledger_type->toBe('loan')->amount->toBe(1500);
});

test('preserves classified transactions after their contact is deleted', function () {
    $user = User::factory()->create();
    $contact = Contact::factory()->for($user)->create();
    $otherContact = Contact::factory()->for($user)->create();
    $transaction = Transaction::factory()->loan()->for($user)->for($contact)->create(['amount' => 1000]);
    $contact->delete();

    Livewire::actingAs($user)->test('transaction-manager')->assertSee('No contact');
    Livewire::actingAs($user)->test('add-transaction-modal')->call('edit', $transaction->id)
        ->assertSee('Contact removed')->assertDontSee('Choose a contact')
        ->set('contactId', (string) $otherContact->id)->set('amount', '1200')->call('save', true)->assertHasNoErrors();

    expect($transaction->fresh())->contact_id->toBeNull()->ledger_type->toBe('loan')->amount->toBe(1200)->is_income->toBeTrue();
});

test('does not overwrite a classified transaction moved after its editor opened', function (string $attribute) {
    $user = User::factory()->create();
    $contact = Contact::factory()->for($user)->create();
    $transaction = Transaction::factory()->loan()->for($user)->for($contact)->create(['amount' => 1000]);
    $component = Livewire::actingAs($user)->test('add-transaction-modal')->call('edit', $transaction->id);
    $transaction->{$attribute} = $attribute === 'ledger_type' ? 'debt' : null;
    $transaction->save();

    $component->set('amount', '2000')->call('save', false)->assertNotFound()->assertNotDispatched('transaction-saved');

    expect($transaction->fresh()->amount)->toBe(1000);
})->with(['ledger_type', 'contact_id']);

test('refreshes full balances after saves and deletion while keeping the loaded range', function () {
    $user = User::factory()->create();
    $contact = Contact::factory()->for($user)->create();
    Transaction::factory()->loan()->for($user)->for($contact)->count(13)->create(['amount' => 100]);
    $component = Livewire::actingAs($user)->test('contact-ledger', ['contactId' => $contact->id, 'ledgerType' => 'loan'])
        ->call('loadMore')->assertSet('visibleCount', 24)->assertSet('balance', 1300);
    $transaction = Transaction::factory()->loan()->for($user)->for($contact)->create(['amount' => 1200, 'description' => 'New loan']);

    $component->dispatch('transaction-saved', message: 'Transaction created.')
        ->assertSet('balance', 2500)->assertSee('New loan')->assertSee('Transaction created.')
        ->call('delete', $transaction->id)->assertSet('balance', 1300)->assertDontSee('New loan')
        ->assertSee('Transaction deleted.')->assertSet('visibleCount', 24);

    $this->assertModelMissing($transaction);
    $this->assertModelExists($contact);
});

test('refuses editing and deleting entries outside the current ledger', function (string $outsideScope) {
    $user = User::factory()->create();
    $contact = Contact::factory()->for($user)->create();
    $attributes = ['ledger_type' => 'loan', 'contact_id' => $contact->id];
    $transaction = match ($outsideScope) {
        'ordinary' => Transaction::factory()->for($user)->create([...$attributes, 'ledger_type' => null]),
        'debt' => Transaction::factory()->for($user)->create([...$attributes, 'ledger_type' => 'debt']),
        'contact' => Transaction::factory()->for($user)->for(Contact::factory()->for($user))->create(['ledger_type' => 'loan']),
        'account' => Transaction::factory()->create($attributes),
    };

    Livewire::actingAs($user)->test('contact-ledger', ['contactId' => $contact->id, 'ledgerType' => 'loan'])
        ->call('delete', $transaction->id)->assertNotFound();
    Livewire::actingAs($user)->test('add-transaction-modal', ['fixedContactId' => $contact->id, 'ledgerType' => 'loan'])
        ->call('edit', $transaction->id)->assertNotFound();

    $this->assertModelExists($transaction);
})->with(['ordinary', 'debt', 'contact', 'account']);

test('rechecks contact ownership before saving a ledger entry', function (bool $deleteContact) {
    $user = User::factory()->create();
    $contact = Contact::factory()->for($user)->create();
    $component = Livewire::actingAs($user)->test('add-transaction-modal', ['fixedContactId' => $contact->id, 'ledgerType' => 'debt'])
        ->call('open')->set('amount', '700');
    if ($deleteContact) {
        $contact->delete();
    } else {
        $contact->user()->associate(User::factory()->create())->save();
    }

    $component->call('save', true)->assertNotFound()->assertNotDispatched('transaction-saved');

    $this->assertDatabaseCount('transactions', 0);
})->with(['deleted contact' => true, 'transferred contact' => false]);

test('rejects tampering with the ledger context', function (string $component, string $property, mixed $value) {
    $user = User::factory()->create();
    $contact = Contact::factory()->for($user)->create();
    $parameters = $component === 'contact-ledger'
        ? ['contactId' => $contact->id, 'ledgerType' => 'loan']
        : ['fixedContactId' => $contact->id, 'ledgerType' => 'loan'];

    expect(fn () => Livewire::actingAs($user)->test($component, $parameters)->set($property, $value))
        ->toThrow(CannotUpdateLockedPropertyException::class);
})->with([
    ['contact-ledger', 'contactId', 999999], ['contact-ledger', 'ledgerType', 'debt'],
    ['contact-ledger', 'visibleCount', 1000], ['add-transaction-modal', 'fixedContactId', 999999],
    ['add-transaction-modal', 'ledgerType', 'debt'], ['add-transaction-modal', 'editorPrefix', 'transaction'],
    ['add-transaction-modal', 'editingLedgerType', 'debt'], ['add-transaction-modal', 'editingContactId', 999999],
]);

test('refuses foreign contacts in directly mounted ledger components', function (string $component) {
    $contact = Contact::factory()->create();
    $parameters = $component === 'contact-ledger'
        ? ['contactId' => $contact->id, 'ledgerType' => 'loan']
        : ['fixedContactId' => $contact->id, 'ledgerType' => 'loan'];

    Livewire::actingAs(User::factory()->create())->test($component, $parameters)->assertNotFound();
})->with(['contact-ledger', 'add-transaction-modal']);

test('refuses an unknown ledger type', function () {
    $user = User::factory()->create();
    $contact = Contact::factory()->for($user)->create();

    Livewire::actingAs($user)->test('contact-ledger', ['contactId' => $contact->id, 'ledgerType' => 'invalid'])->assertNotFound();
    Livewire::test('add-transaction-modal', ['fixedContactId' => $contact->id, 'ledgerType' => 'invalid'])->assertNotFound();
});

test('escapes contact names and ledger descriptions', function () {
    $user = User::factory()->create();
    $contact = Contact::factory()->for($user)->create(['name' => '<script>privateName()</script>']);
    Transaction::factory()->loan()->for($user)->for($contact)->create(['description' => '<script>privateNote()</script>']);

    $this->actingAs($user)->get(route('contacts.show', $contact))->assertOk()
        ->assertSee($contact->name)->assertDontSee($contact->name, false);
    Livewire::actingAs($user)->test('contact-ledger', ['contactId' => $contact->id, 'ledgerType' => 'loan'])
        ->assertSee('<script>privateNote()</script>')->assertDontSee('<script>privateNote()</script>', false)
        ->assertSee($contact->name)->assertDontSee($contact->name, false);
});

test('refuses guest ledger components', function () {
    Livewire::test('contact-ledger', ['contactId' => 1, 'ledgerType' => 'loan'])->assertForbidden();
    Livewire::test('add-transaction-modal', ['fixedContactId' => 1, 'ledgerType' => 'loan'])->assertForbidden();
});
