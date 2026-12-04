<?php

use App\Models\Contact;
use App\Models\Tag;
use App\Models\Transaction;
use App\Models\User;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Pagination\Paginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Attributes\On;
use Livewire\Component;

new class extends Component
{
    public bool $isOpen = false;

    #[Locked]
    public ?int $fixedContactId = null;

    #[Locked]
    public ?string $ledgerType = null;

    #[Locked]
    public string $editorPrefix = 'transaction';

    #[Locked]
    public ?string $editingLedgerType = null;

    #[Locked]
    public ?int $editingContactId = null;

    #[Locked]
    public ?int $editingTransactionId = null;

    #[Locked]
    public int $contactsVisibleCount = 12;

    #[Locked]
    public int $editorVersion = 0;

    public string $amount = '';

    public string $description = '';

    public ?string $tagId = null;

    public ?string $contactId = null;

    public function boot(): void
    {
        abort_unless(auth()->check(), 403);
    }

    public function mount(?int $fixedContactId = null, ?string $ledgerType = null): void
    {
        abort_unless(($ledgerType === null && $fixedContactId === null)
            || (in_array($ledgerType, ['loan', 'debt'], true) && $fixedContactId !== null), 404);

        $this->fixedContactId = $fixedContactId;
        $this->ledgerType = $ledgerType;

        if ($fixedContactId !== null) {
            $this->currentUser()->contacts()->findOrFail($fixedContactId);
            $this->editorPrefix = $ledgerType.'-transaction';
        }
    }

    #[Computed]
    public function hasFixedContact(): bool
    {
        return $this->ledgerType !== null || $this->editingLedgerType !== null;
    }

    /** @return Collection<int, Tag> */
    #[Computed]
    public function tags(): Collection
    {
        return $this->currentUser()->tags()->orderBy('name')->orderBy('id')->get();
    }

    /** @return Paginator<int, Contact> */
    #[Computed]
    public function contacts(): Paginator
    {
        return $this->currentUser()->contacts()->orderBy('name')->orderBy('id')
            ->simplePaginate($this->contactsVisibleCount, page: 1);
    }

    #[Computed]
    public function selectedContact(): ?Contact
    {
        return blank($this->contactId) ? null : $this->currentUser()->contacts()->find($this->contactId);
    }

    public function loadMoreContacts(): void
    {
        if ($this->isOpen && $this->contacts->hasMorePages()) {
            $this->contactsVisibleCount += 12;
            unset($this->contacts);
        }
    }

    #[On('open-{editorPrefix}-modal')]
    public function open(): void
    {
        $this->close();
        if ($this->fixedContactId !== null) {
            $this->currentUser()->contacts()->findOrFail($this->fixedContactId);
            $this->contactId = (string) $this->fixedContactId;
        }
        $this->isOpen = true;
    }

    #[On('edit-{editorPrefix}')]
    public function edit(int $transactionId): void
    {
        $transaction = $this->findEditableTransaction($transactionId)->load('tags');

        $this->close();
        $this->editingTransactionId = $transaction->id;
        $this->editingLedgerType = $transaction->ledger_type;
        $this->editingContactId = $transaction->contact_id;
        $this->amount = (string) $transaction->amount;
        $this->description = $transaction->description ?? '';
        $this->contactId = $transaction->contact_id === null ? null : (string) $transaction->contact_id;
        $tagId = $transaction->is_income ? null : $transaction->tags->first()?->id;
        $this->tagId = $tagId === null ? null : (string) $tagId;
        $this->isOpen = true;
    }

    public function save(bool $isIncome): void
    {
        abort_unless($this->isOpen, 403);

        if ($this->hasFixedContact) {
            $contactId = $this->fixedContactId ?? $this->editingContactId;
            if ($contactId !== null) {
                $this->currentUser()->contacts()->findOrFail($contactId);
            }
            $this->contactId = $contactId === null ? null : (string) $contactId;
        }

        $this->description = trim($this->description);
        $this->contactId = $this->contactId === '' ? null : $this->contactId;
        $this->tagId = $isIncome || $this->tagId === '' ? null : $this->tagId;
        $isEditing = $this->editingTransactionId !== null;

        DB::transaction(function () use ($isIncome): void {
            $validated = $this->validate([
                'amount' => ['required', 'regex:/^[0-9]{1,12}$/', 'integer', 'min:1', 'max:999999999999'],
                'description' => ['nullable', 'string', 'max:255'],
                'contactId' => ['nullable', 'integer', Rule::exists(Contact::class, 'id')->where('user_id', $this->currentUser()->id)],
                'tagId' => ['nullable', 'integer', Rule::exists(Tag::class, 'id')->where('user_id', $this->currentUser()->id)],
            ], [
                'amount.regex' => 'Enter a whole amount of up to 12 digits.',
                'contactId.exists' => 'Choose one of your contacts.',
                'tagId.exists' => 'Choose one of your tags.',
            ]);

            $transaction = $this->editingTransactionId === null
                ? $this->currentUser()->transactions()->make()
                : $this->findEditableTransaction($this->editingTransactionId);

            if ($this->editingTransactionId === null) {
                $transaction->ledger_type = $this->ledgerType;
            } else {
                abort_unless($transaction->ledger_type === $this->editingLedgerType
                    && ($transaction->ledger_type === null || $transaction->contact_id === $this->editingContactId), 404);
            }

            $transaction->fill([
                'amount' => $validated['amount'],
                'description' => $validated['description'] === '' ? null : $validated['description'],
                'contact_id' => $validated['contactId'],
                'is_income' => $isIncome,
            ])->save();
            $transaction->tags()->sync($validated['tagId'] === null ? [] : [$validated['tagId']]);
        });

        $this->close();
        $this->dispatch('transaction-saved', message: $isEditing ? 'Transaction updated.' : 'Transaction created.');
    }

    public function close(): void
    {
        $this->reset('isOpen', 'editingTransactionId', 'editingLedgerType', 'editingContactId', 'amount', 'description', 'tagId', 'contactId', 'contactsVisibleCount');
        $this->resetValidation();
        $this->editorVersion++;
        unset($this->tags, $this->contacts, $this->selectedContact, $this->hasFixedContact);
    }

    protected function findEditableTransaction(int $transactionId): Transaction
    {
        $query = $this->currentUser()->transactions();

        if ($this->ledgerType !== null) {
            $this->currentUser()->contacts()->findOrFail($this->fixedContactId);
            $query->where('contact_id', $this->fixedContactId)->where('ledger_type', $this->ledgerType);
        }

        return $query->findOrFail($transactionId);
    }

    protected function currentUser(): User
    {
        $user = auth()->user();

        abort_unless($user instanceof User, 403);

        return $user;
    }
};
?>

<dialog
    id="add-{{ $editorPrefix }}-modal"
    class="transaction-modal transaction-editor"
    aria-label="Add transaction"
    aria-labelledby="{{ $editorPrefix }}-editor-title"
    wire:ignore.self
    x-data
    x-effect="$wire.isOpen ? (!$el.open && $el.showModal()) : ($el.open && $el.close())"
    x-on:cancel.prevent="$wire.isOpen = false; $wire.close()"
    x-on:close="if (!$el.open && $wire.isOpen) { $wire.isOpen = false; $wire.close() }"
    x-on:click="if ($event.target === $el) { $wire.isOpen = false; $wire.close() }"
>
    @if ($isOpen)
        <div class="transaction-editor-frame" wire:key="transaction-editor-{{ $editorVersion }}" x-on:click.stop>
            <header class="flex shrink-0 items-center justify-between gap-3 px-5 py-4">
                <h2 id="{{ $editorPrefix }}-editor-title" class="text-xl font-semibold">{{ $editingTransactionId === null ? ($ledgerType === null ? 'Add transaction' : 'Add '.$ledgerType.' transaction') : 'Edit transaction' }}</h2>
                <button type="button" class="modal-close shrink-0" aria-label="Close transaction editor" wire:click="close">
                    <i class="bi bi-x-lg" aria-hidden="true"></i>
                </button>
            </header>

            <form id="{{ $editorPrefix }}-form" wire:submit="save(false)" class="transaction-editor-body flex flex-col gap-6 px-5 py-2">
                @if ($this->hasFixedContact)
                    <div class="flex flex-col gap-2">
                        <p class="text-sm font-medium wrap-anywhere">Contact: {{ $this->selectedContact?->name ?? 'Contact removed' }}</p>
                        <p class="text-sm leading-6 text-galaxy-muted">{{ ($ledgerType ?? $editingLedgerType) === 'loan' ? 'Expense: lend money. Income: receive a repayment.' : 'Income: borrow money. Expense: repay your debt.' }}</p>
                    </div>
                @endif
                <div class="flex flex-col gap-2" x-data="{
                    format(value) { return String(value ?? '').replace(/\B(?=(\d{3})+(?!\d))/g, ',') },
                    update(event) {
                        const field = event.target;
                        const digitsBeforeCaret = field.value.slice(0, field.selectionStart).replace(/[^0-9]/g, '').length;
                        const raw = field.value.replace(/[^0-9]/g, '');
                        field.value = this.format(raw);
                        let caret = 0, digits = 0;
                        while (caret < field.value.length && digits < digitsBeforeCaret) {
                            if (/[0-9]/.test(field.value[caret])) digits++;
                            caret++;
                        }
                        field.setSelectionRange(caret, caret);
                        $wire.amount = raw;
                    }
                }">
                    <label for="{{ $editorPrefix }}-amount" class="text-sm font-medium">Amount</label>
                    <input id="{{ $editorPrefix }}-amount" type="text" inputmode="numeric" autocomplete="off" autofocus required
                        class="auth-input text-2xl font-semibold tabular-nums" x-bind:value="format($wire.amount)" x-on:input="update($event)"
                        aria-invalid="{{ $errors->has('amount') ? 'true' : 'false' }}" aria-describedby="{{ $editorPrefix }}-amount-help{{ $errors->has('amount') ? ' '.$editorPrefix.'-amount-error' : '' }}">
                    <p id="{{ $editorPrefix }}-amount-help" class="text-xs text-galaxy-muted">Whole amounts. Up to 12 digits.</p>
                    @error('amount') <p id="{{ $editorPrefix }}-amount-error" role="alert" class="text-sm text-galaxy-error">{{ $message }}</p> @enderror
                </div>

                <div class="flex flex-col gap-2">
                    <label for="{{ $editorPrefix }}-description" class="text-sm font-medium">Description <span class="text-galaxy-muted">(optional)</span></label>
                    <textarea id="{{ $editorPrefix }}-description" wire:model="description" maxlength="255" rows="2" class="auth-input resize-y py-3" aria-invalid="{{ $errors->has('description') ? 'true' : 'false' }}" @error('description') aria-describedby="{{ $editorPrefix }}-description-error" @enderror></textarea>
                    @error('description') <p id="{{ $editorPrefix }}-description-error" role="alert" class="text-sm text-galaxy-error">{{ $message }}</p> @enderror
                </div>

                <fieldset class="flex min-w-0 flex-col gap-3">
                    <legend class="mb-3 text-sm font-medium">Expense tag <span class="text-galaxy-muted">(optional)</span></legend>
                    <p class="text-xs text-galaxy-muted">Choose one tag for an expense. Income is saved without a tag.</p>
                    <div class="flex flex-wrap gap-2">
                        <label class="transaction-contact-option">
                            <input type="radio" name="{{ $editorPrefix }}-tag" wire:model="tagId" value="" class="size-4 shrink-0 accent-galaxy-accent">
                            <span>No tag</span>
                        </label>
                        @forelse ($this->tags as $tag)
                            <label class="transaction-tag-option" style="--tag-color: {{ $tag->color }}; --tag-ink: {{ $tag->foregroundColor() }}" wire:key="transaction-tag-{{ $tag->id }}">
                                <input type="radio" name="{{ $editorPrefix }}-tag" wire:model="tagId" value="{{ $tag->id }}" class="size-4 shrink-0 accent-black">
                                <span class="wrap-anywhere">{{ $tag->name }}</span>
                            </label>
                        @empty
                            <p class="text-sm text-galaxy-muted">No tags yet. You can add them on the Tags page.</p>
                        @endforelse
                    </div>
                    @error('tagId') <p role="alert" class="text-sm text-galaxy-error">{{ $message }}</p> @enderror
                </fieldset>

                @if (! $this->hasFixedContact)
                    <fieldset class="flex min-w-0 flex-col gap-3 pb-3">
                        <legend class="mb-3 text-sm font-medium">Contact <span class="text-galaxy-muted">(optional)</span></legend>
                        <p class="text-sm text-galaxy-muted" aria-live="polite">Selected: {{ $this->selectedContact?->name ?? 'No contact' }}</p>
                        <div class="transaction-contact-list" tabindex="0" aria-label="Choose a contact">
                            <label class="transaction-contact-option">
                                <input type="radio" name="transaction-contact" wire:model.live="contactId" value="" class="size-4 shrink-0 accent-galaxy-accent">
                                <span>No contact</span>
                            </label>
                            @forelse ($this->contacts as $contact)
                                <label class="transaction-contact-option" wire:key="transaction-contact-{{ $contact->id }}">
                                    <input type="radio" name="transaction-contact" wire:model.live="contactId" value="{{ $contact->id }}" class="size-4 shrink-0 accent-galaxy-accent">
                                    <span class="wrap-anywhere">{{ $contact->name }}</span>
                                </label>
                            @empty
                                <p class="px-3 py-2 text-sm text-galaxy-muted">No contacts yet.</p>
                            @endforelse
                            @if ($this->contacts->hasMorePages())
                                <div wire:key="transaction-contacts-more-{{ $contactsVisibleCount }}" wire:intersect.once.preserve-scroll="loadMoreContacts">
                                    <button type="button" class="tag-cancel w-full" wire:click="loadMoreContacts" wire:loading.attr="disabled">
                                        <span wire:loading.remove wire:target="loadMoreContacts">Load more contacts</span>
                                        <span wire:loading wire:target="loadMoreContacts">Loading contacts…</span>
                                    </button>
                                </div>
                            @endif
                        </div>
                        @error('contactId') <p role="alert" class="text-sm text-galaxy-error">{{ $message }}</p> @enderror
                    </fieldset>
                @endif
            </form>

            <footer class="transaction-editor-footer grid shrink-0 grid-cols-2 gap-3 p-5">
                <button type="submit" form="{{ $editorPrefix }}-form" class="transaction-save transaction-save-expense" wire:loading.attr="disabled">
                    <i class="bi bi-arrow-up-right" aria-hidden="true"></i> Save expense
                </button>
                <button type="button" class="transaction-save transaction-save-income" wire:click="save(true)" wire:loading.attr="disabled">
                    <i class="bi bi-arrow-down-left" aria-hidden="true"></i> Save income
                </button>
                <p class="col-span-2 text-center text-xs text-galaxy-muted" wire:loading wire:target="save">Saving transaction…</p>
            </footer>
        </div>
    @endif
</dialog>
