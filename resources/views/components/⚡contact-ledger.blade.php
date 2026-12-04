<?php

use App\Models\Contact;
use App\Models\Transaction;
use App\Models\User;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Pagination\Paginator;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Attributes\On;
use Livewire\Component;

new class extends Component
{
    #[Locked]
    public int $contactId;

    #[Locked]
    public string $ledgerType;

    #[Locked]
    public int $visibleCount = 12;

    public string $status = '';

    public function boot(): void
    {
        abort_unless(auth()->check(), 403);
    }

    public function mount(int $contactId, string $ledgerType): void
    {
        abort_unless(in_array($ledgerType, ['loan', 'debt'], true), 404);
        $this->contactId = $contactId;
        $this->ledgerType = $ledgerType;
        $this->contact;
    }

    #[Computed]
    public function contact(): Contact
    {
        return $this->currentUser()->contacts()->findOrFail($this->contactId);
    }

    #[Computed]
    public function balance(): int
    {
        return $this->contact->ledgerBalance($this->ledgerType);
    }

    /** @return Paginator<int, Transaction> */
    #[Computed]
    public function transactions(): Paginator
    {
        return $this->ledgerQuery()->with([
            'contact' => fn ($query) => $query->where('user_id', $this->currentUser()->id),
            'tags' => fn ($query) => $query->where('user_id', $this->currentUser()->id)->orderBy('name')->orderBy('tags.id'),
        ])->latest()->orderByDesc('id')->simplePaginate($this->visibleCount, page: 1);
    }

    #[Computed]
    public function ownerName(): string
    {
        return $this->currentUser()->name;
    }

    public function loadMore(): void
    {
        if ($this->transactions->hasMorePages()) {
            $this->visibleCount += 12;
            unset($this->transactions);
        }
    }

    #[On('transaction-saved')]
    public function refreshTransactions(string $message = ''): void
    {
        unset($this->contact, $this->transactions, $this->balance);
        $this->status = $message;
    }

    public function delete(int $transactionId): void
    {
        $this->ledgerQuery()->findOrFail($transactionId)->delete();
        unset($this->transactions, $this->balance);
        $this->status = 'Transaction deleted.';
    }

    /** @return HasMany<Transaction, Contact> */
    protected function ledgerQuery(): HasMany
    {
        return $this->contact->transactions()->where('user_id', $this->currentUser()->id)->where('ledger_type', $this->ledgerType);
    }

    protected function currentUser(): User
    {
        $user = auth()->user();
        abort_unless($user instanceof User, 403);

        return $user;
    }
};
?>

<div class="flex flex-col gap-6" x-data="{ expandedTransactionId: null }">
    <header class="flex flex-col gap-3">
        <p class="text-sm text-galaxy-muted">Accounting Software</p>
        <a href="{{ route('contacts.show', $this->contact) }}" wire:navigate class="auth-link inline-flex min-h-11 items-center gap-2 self-start text-sm">
            <i class="bi bi-arrow-left" aria-hidden="true"></i> <span class="wrap-anywhere">{{ $this->contact->name }}</span>
        </a>
        <div class="flex items-center justify-between gap-3">
            <h1 class="text-2xl font-semibold tracking-tight">{{ $ledgerType === 'loan' ? 'Loan history' : 'Debt history' }}</h1>
            <button type="button" class="auth-button shrink-0 px-4" x-on:click="$dispatch('open-{{ $ledgerType }}-transaction-modal')" aria-haspopup="dialog" aria-controls="add-{{ $ledgerType }}-transaction-modal">
                <i class="bi bi-plus-lg" aria-hidden="true"></i> Add
            </button>
        </div>
    </header>

    <section class="contact-balance flex min-w-0 flex-col gap-3 rounded-3xl p-5" aria-label="{{ $ledgerType === 'loan' ? 'Total loan' : 'Total debt' }}">
        <h2 class="text-sm text-galaxy-muted">{{ $ledgerType === 'loan' ? 'Total loan' : 'Total debt' }}</h2>
        <p @class(['text-right text-3xl font-semibold tabular-nums wrap-anywhere', 'text-transaction-income' => $ledgerType === 'loan', 'text-transaction-expense' => $ledgerType === 'debt'])>{{ number_format($this->balance) }}</p>
        <p class="text-sm leading-6 text-galaxy-muted">{{ $ledgerType === 'loan' ? 'Money loaned, less repayments received.' : 'Money borrowed, less repayments made.' }}</p>
    </section>

    <p role="status" class="text-sm text-galaxy-accent" @if ($status === '') hidden @endif>{{ $status }}</p>

    <section aria-label="{{ $ledgerType === 'loan' ? 'Loan transactions' : 'Debt transactions' }}" class="flex flex-col gap-4">
        <p class="text-sm text-galaxy-muted">{{ $this->transactions->count() }} {{ Str::plural('transaction', $this->transactions->count()) }} shown <span class="text-xs">· Persian dates</span></p>
        @forelse ($this->transactions as $transaction)
            <x-transaction-card :$transaction :owner-name="$this->ownerName" :prefix="$ledgerType" :edit-event="'edit-'.$ledgerType.'-transaction'" :modal-id="'add-'.$ledgerType.'-transaction-modal'" wire:key="{{ $ledgerType }}-transaction-{{ $transaction->id }}" />
        @empty
            <div class="tag-empty flex flex-col gap-3 p-5">
                <h2 class="text-lg font-semibold">{{ $ledgerType === 'loan' ? 'No loan transactions yet' : 'No debt transactions yet' }}</h2>
                <p class="text-sm leading-6 text-galaxy-muted">{{ $ledgerType === 'loan' ? 'Record money you lend or a repayment you receive.' : 'Record money you borrow or a repayment you make.' }}</p>
                <button type="button" class="auth-link min-h-11 self-start" x-on:click="$dispatch('open-{{ $ledgerType }}-transaction-modal')" aria-haspopup="dialog" aria-controls="add-{{ $ledgerType }}-transaction-modal">Add transaction</button>
            </div>
        @endforelse
        @if ($this->transactions->hasMorePages())
            <div wire:key="{{ $ledgerType }}-more-{{ $visibleCount }}" wire:intersect.once.preserve-scroll="loadMore">
                <button type="button" class="tag-cancel w-full" wire:click="loadMore" wire:loading.attr="disabled">
                    <span wire:loading.remove wire:target="loadMore">Load more transactions</span>
                    <span wire:loading wire:target="loadMore">Loading transactions…</span>
                </button>
            </div>
        @endif
    </section>

    <livewire:add-transaction-modal :fixed-contact-id="$contactId" :ledger-type="$ledgerType" :key="'contact-ledger-editor-'.$contactId.'-'.$ledgerType" />
</div>
