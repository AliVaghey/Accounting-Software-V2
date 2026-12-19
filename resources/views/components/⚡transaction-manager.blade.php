<?php

use App\Models\Tag;
use App\Models\Transaction;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Pagination\Paginator;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Attributes\On;
use Livewire\Component;

new class extends Component
{
    private const array SORT_OPTIONS = [
        'latest' => 'Latest',
        'most-expensive' => 'Most expensive',
        'less-expensive' => 'Less expensive',
    ];

    #[Locked]
    public int $visibleCount = 12;

    public ?string $tagFilter = '';

    public ?string $sort = 'latest';

    public string $status = '';

    public function boot(): void
    {
        abort_unless(auth()->check(), 403);
    }

    /** @return Paginator<int, Transaction> */
    #[Computed]
    public function transactions(): Paginator
    {
        $user = $this->currentUser();
        $query = $user->transactions()->with([
            'contact' => fn ($query) => $query->where('user_id', $user->id),
            'tags' => fn ($query) => $query->where('user_id', $user->id)->orderBy('name')->orderBy('tags.id'),
        ]);

        if (filled($this->tagFilter)) {
            $tag = $this->filterTags->first(fn (Tag $tag): bool => (string) $tag->id === $this->tagFilter);
            if ($tag === null) {
                return new Paginator([], $this->visibleCount, 1);
            }

            $query->whereHas('tags', fn (Builder $tags) => $tags->whereKey($tag->id)->where('tags.user_id', $user->id));
        }

        match ($this->sort) {
            'most-expensive' => $query->orderByDesc('amount'),
            'less-expensive' => $query->orderBy('amount'),
            default => null,
        };

        return $query->latest()->orderByDesc('id')->simplePaginate($this->visibleCount, page: 1);
    }

    /** @return Collection<int, Tag> */
    #[Computed]
    public function filterTags(): Collection
    {
        return $this->currentUser()->tags()->orderBy('name')->orderBy('id')->get(['id', 'name']);
    }

    /** @return array<string, string> */
    #[Computed]
    public function sortOptions(): array
    {
        return self::SORT_OPTIONS;
    }

    public function updatedTagFilter(): void
    {
        $this->resetVisibleTransactions();
    }

    public function updatedSort(): void
    {
        if (! isset(self::SORT_OPTIONS[$this->sort])) {
            $this->sort = 'latest';
        }

        $this->resetVisibleTransactions();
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
        unset($this->transactions);
        $this->status = $message;
    }

    public function delete(int $transactionId): void
    {
        $this->currentUser()->transactions()->findOrFail($transactionId)->delete();

        unset($this->transactions);
        $this->status = 'Transaction deleted.';
    }

    protected function resetVisibleTransactions(): void
    {
        $this->reset('visibleCount');
        unset($this->transactions);
    }

    protected function currentUser(): User
    {
        $user = auth()->user();

        abort_unless($user instanceof User, 403);

        return $user;
    }
};
?>

<div class="flex flex-col gap-8" x-data="{ expandedTransactionId: null }">
    <header class="flex flex-col gap-5">
        <p class="text-sm text-galaxy-muted">Accounting Software</p>
        <div class="flex items-center justify-between gap-3">
            <h1 class="text-2xl font-semibold tracking-tight">Transactions</h1>
            <button type="button" class="auth-button px-4" x-on:click="$dispatch('open-transaction-modal')" aria-haspopup="dialog" aria-controls="add-transaction-modal">
                <i class="bi bi-plus-lg" aria-hidden="true"></i> Add
            </button>
        </div>
        <div class="grid grid-cols-[minmax(0,1fr)_minmax(0,1.15fr)] gap-3">
            <label class="flex min-w-0 flex-col gap-2 text-sm text-galaxy-muted">
                <span>Filter by tag</span>
                <select class="auth-input min-w-0 cursor-pointer truncate px-3 text-sm scheme-dark" wire:model.change.live="tagFilter">
                    <option value="">All tags</option>
                    @foreach ($this->filterTags as $tag)
                        <option value="{{ $tag->id }}" wire:key="tag-filter-{{ $tag->id }}">{{ $tag->name }}</option>
                    @endforeach
                </select>
            </label>
            <label class="flex min-w-0 flex-col gap-2 text-sm text-galaxy-muted">
                <span>Sort by</span>
                <select class="auth-input min-w-0 cursor-pointer px-3 text-sm scheme-dark" wire:model.change.live="sort">
                    @foreach ($this->sortOptions as $value => $label)
                        <option value="{{ $value }}" wire:key="transaction-sort-{{ $value }}">{{ $label }}</option>
                    @endforeach
                </select>
            </label>
        </div>
    </header>

    <p role="status" class="text-sm text-galaxy-accent" @if ($status === '') hidden @endif>{{ $status }}</p>

    <section aria-label="Your transactions" class="flex flex-col gap-4">
        <p aria-live="polite" class="text-sm text-galaxy-muted">{{ $this->transactions->count() }} {{ Str::plural('transaction', $this->transactions->count()) }} shown <span class="text-xs">· Persian dates</span></p>
        @forelse ($this->transactions as $transaction)
            <x-transaction-card :$transaction :owner-name="$this->ownerName" wire:key="transaction-{{ $transaction->id }}" />
        @empty
            <div class="tag-empty flex flex-col gap-3 p-6">
                @if (filled($tagFilter))
                    <h2 class="text-lg font-semibold">No transactions match this tag</h2>
                    <button type="button" class="auth-link self-start" wire:click="$set('tagFilter', '')" wire:loading.attr="disabled">Clear tag filter</button>
                @else
                    <h2 class="text-lg font-semibold">Add your first transaction</h2>
                    <p class="text-sm leading-6 text-galaxy-muted">Record an expense or income to start your personal ledger.</p>
                    <button type="button" class="auth-link self-start" x-on:click="$dispatch('open-transaction-modal')" aria-haspopup="dialog" aria-controls="add-transaction-modal">Add transaction</button>
                @endif
            </div>
        @endforelse

        @if ($this->transactions->hasMorePages())
            <div wire:key="transactions-more-{{ $visibleCount }}-{{ $sort }}-{{ $tagFilter }}" wire:intersect.once.preserve-scroll="loadMore">
                <button type="button" class="tag-cancel w-full" wire:click="loadMore" wire:loading.attr="disabled">
                    <span wire:loading.remove wire:target="loadMore">Load more transactions</span>
                    <span wire:loading wire:target="loadMore">Loading transactions…</span>
                </button>
            </div>
        @endif
    </section>
</div>
