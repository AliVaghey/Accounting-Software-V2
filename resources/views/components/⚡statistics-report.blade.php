<?php

use App\Models\Transaction;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Pagination\Paginator;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Attributes\On;
use Livewire\Component;
use Livewire\WithoutUrlPagination;
use Livewire\WithPagination;

new class extends Component
{
    use WithoutUrlPagination, WithPagination;

    private const string Tehran = 'Asia/Tehran';

    private const string PersianLocale = 'en_US@calendar=persian';

    #[Locked]
    public string $startDate;

    #[Locked]
    public string $endDate;

    #[Locked]
    public string $draftStartDate;

    #[Locked]
    public string $draftEndDate;

    #[Locked]
    public ?string $calendarFor = null;

    #[Locked]
    public int $calendarYear;

    #[Locked]
    public int $calendarMonth;

    #[Locked]
    public bool $transactionsLoaded = false;

    public function boot(): void
    {
        abort_unless(auth()->check(), 403);
    }

    public function mount(): void
    {
        [$year, $month] = $this->dateParts($this->today());
        $this->calendarYear = $year;
        $this->calendarMonth = $month;
        $this->draftStartDate = $this->startDate = $this->calendarDate(1);
        $this->draftEndDate = $this->endDate = $this->calendarDate($this->daysInCalendarMonth());
    }

    public function openCalendar(string $field): void
    {
        abort_unless(in_array($field, ['start', 'end'], true), 422);

        [$this->calendarYear, $this->calendarMonth] = $this->dateParts(
            $field === 'start' ? $this->draftStartDate : $this->draftEndDate,
        );
        $this->calendarFor = $field;
    }

    public function closeCalendar(): void
    {
        $this->calendarFor = null;
    }

    public function showCalendarMonth(int $year, int $month): void
    {
        if ($this->calendarFor !== null && $year >= 1000 && $year <= 2999 && $month >= 1 && $month <= 12) {
            $this->calendarYear = $year;
            $this->calendarMonth = $month;
        }
    }

    public function stepCalendarMonth(int $direction): void
    {
        abort_unless(in_array($direction, [-1, 1], true), 422);

        $month = ($this->calendarMonth + $direction + 11) % 12 + 1;
        $year = $this->calendarYear + match (true) {
            $direction === 1 && $month === 1 => 1,
            $direction === -1 && $month === 12 => -1,
            default => 0,
        };

        $this->showCalendarMonth($year, $month);
    }

    public function selectDay(int $day): void
    {
        abort_unless($this->calendarFor !== null && $day >= 1 && $day <= $this->daysInCalendarMonth(), 422);

        if ($this->calendarFor === 'start') {
            $this->draftStartDate = $this->calendarDate($day);
        } else {
            $this->draftEndDate = $this->calendarDate($day);
        }

        $this->closeCalendar();
        $this->resetErrorBag('dateRange');
    }

    public function applyDates(): void
    {
        $this->resetErrorBag('dateRange');

        if ($this->draftStartDate > $this->draftEndDate) {
            $this->addError('dateRange', 'Choose an end date on or after the start date.');

            return;
        }

        if ($this->datesChanged) {
            $this->startDate = $this->draftStartDate;
            $this->endDate = $this->draftEndDate;
            $this->transactionsLoaded = false;
            $this->resetPage('transactionPage');
            unset($this->datesChanged, $this->report, $this->transactions);
        }
    }

    public function toggleTransactions(): void
    {
        $this->transactionsLoaded = ! $this->transactionsLoaded;
        $this->resetPage('transactionPage');
        unset($this->transactions);
    }

    #[On('transaction-saved')]
    #[On('transaction-deleted')]
    public function refreshReport(): void
    {
        $this->resetPage('transactionPage');
        unset($this->report, $this->transactions);
    }

    #[Computed]
    public function datesChanged(): bool
    {
        return $this->startDate !== $this->draftStartDate || $this->endDate !== $this->draftEndDate;
    }

    /** @return array{months: list<string>, days: int, offset: int, today: string, selected: string} */
    #[Computed]
    public function calendar(): array
    {
        return [
            'months' => ['Farvardin', 'Ordibehesht', 'Khordad', 'Tir', 'Mordad', 'Shahrivar', 'Mehr', 'Aban', 'Azar', 'Dey', 'Bahman', 'Esfand'],
            'days' => $this->daysInCalendarMonth(),
            'offset' => ($this->tehranDate($this->calendarDate(1))->dayOfWeek + 1) % 7,
            'today' => $this->today(),
            'selected' => $this->calendarFor === 'start' ? $this->draftStartDate : $this->draftEndDate,
        ];
    }

    /**
     * @return array{
     *     count: int, income: int, expense: int, untagged: int,
     *     tags: list<array{id: int, name: string, color: string, amount: int, share: float}>,
     *     contacts: list<array{id: int, name: string, color: null, amount: int, share: float}>
     * }
     */
    #[Computed]
    public function report(): array
    {
        $transactions = $this->periodTransactions();
        $totals = (clone $transactions)->toBase()->select('is_income')
            ->selectRaw('COUNT(*) as entry_count, SUM(amount) as total_amount')->groupBy('is_income')->get()->keyBy('is_income');
        $income = (int) ($totals->get(1)->total_amount ?? 0);
        $expense = (int) ($totals->get(0)->total_amount ?? 0);

        $tags = (clone $transactions)->toBase()
            ->join('tag_transaction', 'tag_transaction.transaction_id', '=', 'transactions.id')
            ->join('tags', 'tags.id', '=', 'tag_transaction.tag_id')
            ->where('transactions.is_income', false)->where('tags.user_id', $this->currentUser()->id)
            ->select('tags.id', 'tags.name', 'tags.color')->selectRaw('SUM(transactions.amount) as total_amount')
            ->groupBy('tags.id', 'tags.name', 'tags.color')
            ->orderByDesc('total_amount')->orderBy('tags.name')->orderBy('tags.id')->get()
            ->map(fn (object $tag): array => [
                'id' => (int) $tag->id, 'name' => (string) $tag->name, 'color' => (string) $tag->color,
                'amount' => (int) $tag->total_amount, 'share' => $this->share((int) $tag->total_amount, $expense),
            ])->values()->all();

        $contacts = (clone $transactions)->toBase()
            ->join('contacts', 'contacts.id', '=', 'transactions.contact_id')
            ->where('contacts.user_id', $this->currentUser()->id)
            ->select('contacts.id', 'contacts.name')->selectRaw('SUM(transactions.amount) as total_amount')
            ->groupBy('contacts.id', 'contacts.name')
            ->orderByDesc('total_amount')->orderBy('contacts.name')->orderBy('contacts.id')->get()
            ->map(fn (object $contact): array => [
                'id' => (int) $contact->id, 'name' => (string) $contact->name, 'color' => null,
                'amount' => (int) $contact->total_amount, 'share' => $this->share((int) $contact->total_amount, $income + $expense),
            ])->values()->all();

        return [
            'count' => (int) ($totals->get(1)->entry_count ?? 0) + (int) ($totals->get(0)->entry_count ?? 0),
            'income' => $income,
            'expense' => $expense,
            'untagged' => $expense - array_sum(array_column($tags, 'amount')),
            'tags' => $tags,
            'contacts' => $contacts,
        ];
    }

    /** @return Paginator<int, Transaction> */
    #[Computed]
    public function transactions(): Paginator
    {
        $userId = $this->currentUser()->id;

        return $this->periodTransactions()
            ->with([
                'contact' => fn ($query) => $query->where('contacts.user_id', $userId),
                'tags' => fn ($query) => $query->where('tags.user_id', $userId),
            ])
            ->orderByDesc('created_at')->orderByDesc('id')->simplePaginate(20, pageName: 'transactionPage');
    }

    protected function calendarDate(int $day): string
    {
        return sprintf('%04d/%02d/%02d', $this->calendarYear, $this->calendarMonth, $day);
    }

    /** @return Builder<Transaction> */
    private function periodTransactions(): Builder
    {
        return $this->currentUser()->transactions()->getQuery()
            ->where('transactions.created_at', '>=', $this->tehranDate($this->startDate)->utc())
            ->where('transactions.created_at', '<', $this->tehranDate($this->endDate)->addDay()->startOfDay()->utc());
    }

    private function currentUser(): User
    {
        $user = auth()->user();
        abort_unless($user instanceof User, 403);

        return $user;
    }

    private function share(int $amount, int $total): float
    {
        return $total > 0 ? $amount / $total * 100 : 0.0;
    }

    private function today(): string
    {
        $formatter = new IntlDateFormatter(self::PersianLocale, IntlDateFormatter::NONE,
            IntlDateFormatter::NONE, self::Tehran, IntlDateFormatter::TRADITIONAL, 'yyyy/MM/dd');

        return (string) $formatter->format(now());
    }

    private function daysInCalendarMonth(): int
    {
        return (int) $this->persianCalendar($this->calendarDate(1))->getActualMaximum(IntlCalendar::FIELD_DAY_OF_MONTH);
    }

    private function tehranDate(string $date): CarbonImmutable
    {
        $milliseconds = $this->persianCalendar($date)->getTime();

        return CarbonImmutable::createFromTimestampUTC($milliseconds / 1000)->shiftTimezone(self::Tehran)->startOfDay();
    }

    private function persianCalendar(string $date): IntlCalendar
    {
        [$year, $month, $day] = $this->dateParts($date);
        $calendar = IntlCalendar::createInstance('UTC', self::PersianLocale);
        $calendar->clear();
        $calendar->setDate($year, $month - 1, $day);

        return $calendar;
    }

    /** @return array{int, int, int} */
    private function dateParts(string $date): array
    {
        return sscanf($date, '%d/%d/%d');
    }
};
?>

<div class="statistics-report flex min-w-0 flex-col gap-7" x-data="{ calendarTrigger: null }">
    <header class="flex items-center justify-between gap-4">
        <div>
            <h1 class="text-[1.75rem] leading-tight font-semibold tracking-tight">Statistics</h1>
            <p class="mt-1 text-sm text-galaxy-muted">Income and spending by Persian date</p>
        </div>
        <span class="statistics-mark" aria-hidden="true"><i class="bi bi-bar-chart"></i></span>
    </header>

    <form class="flex flex-col gap-2.5" wire:submit="applyDates" aria-label="Filter by Persian date">
        <div class="grid grid-cols-2 gap-3">
            <button type="button" class="statistics-date" aria-haspopup="dialog" aria-controls="statistics-calendar"
                x-on:click="calendarTrigger = $el" wire:click="openCalendar('start')" wire:loading.attr="disabled" wire:target="openCalendar">
                <span class="text-xs text-galaxy-muted">Start date</span>
                <span class="flex items-center justify-between gap-2 text-sm font-semibold tabular-nums">
                    {{ $draftStartDate }} <i class="bi bi-calendar3 text-galaxy-accent" aria-hidden="true"></i>
                </span>
            </button>
            <button type="button" class="statistics-date" aria-haspopup="dialog" aria-controls="statistics-calendar"
                x-on:click="calendarTrigger = $el" wire:click="openCalendar('end')" wire:loading.attr="disabled" wire:target="openCalendar">
                <span class="text-xs text-galaxy-muted">End date</span>
                <span class="flex items-center justify-between gap-2 text-sm font-semibold tabular-nums">
                    {{ $draftEndDate }} <i class="bi bi-calendar3 text-galaxy-accent" aria-hidden="true"></i>
                </span>
            </button>
        </div>
        <div class="flex items-center justify-between gap-3">
            <p class="text-xs leading-5 text-galaxy-muted" aria-live="polite">
                {{ $this->datesChanged ? 'Apply to update the report.' : 'Both dates included · Tehran time' }}
            </p>
            <button type="submit" class="statistics-button statistics-apply shrink-0" wire:loading.attr="disabled" wire:target="applyDates">
                <span wire:loading.remove wire:target="applyDates">Apply dates</span>
                <span wire:loading wire:target="applyDates">Applying…</span>
                <i class="bi bi-arrow-right" aria-hidden="true"></i>
            </button>
        </div>
        @error('dateRange')
            <p role="alert" class="text-sm text-galaxy-error">{{ $message }}</p>
        @enderror
    </form>

    @php($report = $this->report)
    <section class="dashboard-statistics statistics-overview rounded-3xl p-4 min-[360px]:p-5" aria-labelledby="statistics-overall">
        <div class="flex flex-wrap items-baseline justify-between gap-x-2">
            <h2 id="statistics-overall" class="text-lg font-semibold">Overall</h2>
            <p class="text-xs text-galaxy-muted tabular-nums">{{ number_format($report['count']) }} {{ Str::plural('transaction', $report['count']) }}</p>
        </div>
        <p class="text-xs text-galaxy-muted tabular-nums">{{ $startDate }} – {{ $endDate }}</p>

        <div class="statistics-overview-body mt-5 grid items-center gap-4">
            <figure class="flex min-w-0 flex-col items-center gap-2">
                <div class="statistics-chart">
                    <svg viewBox="0 0 120 120" role="img" aria-labelledby="statistics-chart-title" class="block size-full">
                        <title id="statistics-chart-title">{{ $report['expense'] > 0 ? 'Total expenses by tag. See the Tags section for the amounts and shares.' : 'No expenses in this date range.' }}</title>
                        @if ($report['expense'] > 0)
                            <circle cx="60" cy="60" r="59" fill="var(--color-statistics-untagged)" />
                            @php($offset = 0.0)
                            @foreach ($report['tags'] as $tag)
                                <circle cx="60" cy="60" r="29.5" pathLength="100" fill="none" stroke="{{ $tag['color'] }}"
                                    stroke-width="59" stroke-dasharray="{{ $tag['share'] }} 100" stroke-dashoffset="{{ -$offset }}"
                                    transform="rotate(-90 60 60)" wire:key="statistics-slice-{{ $tag['id'] }}" />
                                @php($offset += $tag['share'])
                            @endforeach
                        @else
                            <circle cx="60" cy="60" r="56" fill="none" stroke-width="6" class="stroke-galaxy-muted/25" />
                        @endif
                    </svg>
                </div>
                <figcaption class="text-center text-xs text-galaxy-muted">{{ $report['expense'] > 0 ? 'Expenses by tag' : 'No expenses' }}</figcaption>
            </figure>

            <dl class="grid min-w-0 gap-3 tabular-nums">
                <div class="statistics-total">
                    <dt class="text-xs text-galaxy-muted"><i class="bi bi-arrow-down-left mr-1 text-transaction-income" aria-hidden="true"></i>Total income</dt>
                    <dd class="text-[1.4rem] leading-tight font-semibold text-transaction-income wrap-anywhere">{{ number_format($report['income']) }}</dd>
                </div>
                <div class="statistics-total">
                    <dt class="text-xs text-galaxy-muted"><i class="bi bi-arrow-up-right mr-1 text-transaction-expense" aria-hidden="true"></i>Total expenses</dt>
                    <dd class="text-[1.4rem] leading-tight font-semibold text-transaction-expense wrap-anywhere">{{ number_format($report['expense']) }}</dd>
                </div>
            </dl>
        </div>
    </section>

    @php($tags = $report['tags'])
    @if ($report['untagged'] > 0)
        @php($tags[] = ['id' => 'untagged', 'name' => 'Untagged', 'color' => null, 'amount' => $report['untagged'], 'share' => $report['untagged'] / $report['expense'] * 100])
    @endif
    <x-statistics-breakdown id="statistics-tags" title="Tags" description="Share of total expenses" :rows="$tags" empty="No tagged expenses in this date range." neutral />
    <x-statistics-breakdown id="statistics-contacts" title="Contacts" description="Share of total income and expenses combined" :rows="$report['contacts']" empty="No transactions with contacts in this date range." />

    <section class="grid gap-3" aria-labelledby="statistics-transactions">
        <div class="flex flex-wrap items-center justify-between gap-2">
            <h2 id="statistics-transactions" class="text-lg font-semibold">Transactions</h2>
            <button type="button" class="statistics-button" wire:click="toggleTransactions" wire:loading.attr="disabled" wire:target="toggleTransactions"
                aria-expanded="{{ $transactionsLoaded ? 'true' : 'false' }}" aria-controls="statistics-transaction-list">
                <i class="bi {{ $transactionsLoaded ? 'bi-chevron-up' : 'bi-list-ul' }}" aria-hidden="true"></i>
                <span wire:loading.remove wire:target="toggleTransactions">{{ $transactionsLoaded ? 'Hide list' : 'Load transactions' }}</span>
                <span wire:loading wire:target="toggleTransactions">Loading…</span>
            </button>
        </div>
        <div id="statistics-transaction-list" class="grid gap-3" aria-live="polite">
            @if ($transactionsLoaded)
                @php($transactions = $this->transactions)
                @if ($transactions->isEmpty())
                    <p class="text-sm text-galaxy-muted">No transactions in this date range.</p>
                @else
                    <ol class="statistics-rows divide-y divide-galaxy-muted/12 rounded-2xl px-4">
                        @foreach ($transactions as $transaction)
                            <li class="grid min-w-0 gap-1 py-3" wire:key="statistics-transaction-{{ $transaction->id }}">
                                <div class="flex flex-wrap items-baseline justify-between gap-x-3">
                                    <span class="text-sm font-medium">{{ $transaction->is_income ? 'Income' : 'Expense' }}</span>
                                    <span @class(['ml-auto text-right text-base font-semibold tabular-nums wrap-anywhere', 'text-transaction-income' => $transaction->is_income, 'text-transaction-expense' => ! $transaction->is_income])>
                                        {{ $transaction->is_income ? '+' : '−' }}{{ number_format($transaction->amount) }}
                                    </span>
                                </div>
                                <time datetime="{{ $transaction->created_at?->toIso8601String() }}" class="text-xs text-galaxy-muted tabular-nums">{{ $transaction->persianCreatedAt() }}</time>
                                @if (filled($transaction->description))
                                    <p class="text-sm whitespace-pre-line wrap-anywhere">{{ $transaction->description }}</p>
                                @endif
                                @if ($transaction->contact || (! $transaction->is_income && $transaction->tags->isNotEmpty()))
                                    <p class="text-xs text-galaxy-muted wrap-anywhere">
                                        {{ $transaction->contact?->name }}
                                        @if (! $transaction->is_income && $transaction->tags->isNotEmpty())
                                            {{ $transaction->contact ? ' · ' : '' }}{{ $transaction->tags->pluck('name')->join(' · ') }}
                                        @endif
                                    </p>
                                @endif
                            </li>
                        @endforeach
                    </ol>
                    @if ($transactions->hasPages())
                        <div class="flex flex-wrap items-center justify-between gap-2" aria-label="Transaction pages">
                            <button type="button" class="statistics-button" wire:click="previousPage('transactionPage')" wire:loading.attr="disabled" @disabled($transactions->onFirstPage())>
                                <i class="bi bi-chevron-left" aria-hidden="true"></i> Previous
                            </button>
                            <span class="text-sm text-galaxy-muted tabular-nums">Page {{ $transactions->currentPage() }}</span>
                            <button type="button" class="statistics-button" wire:click="nextPage('transactionPage')" wire:loading.attr="disabled" @disabled(! $transactions->hasMorePages())>
                                Next <i class="bi bi-chevron-right" aria-hidden="true"></i>
                            </button>
                        </div>
                    @endif
                @endif
            @else
                <p class="text-sm text-galaxy-muted">Load the entries behind these totals.</p>
            @endif
        </div>
    </section>

    <dialog id="statistics-calendar" class="transaction-modal" aria-labelledby="statistics-calendar-title" wire:ignore.self
        x-effect="$wire.calendarFor ? (!$el.open && $el.showModal()) : ($el.open && $el.close())"
        x-on:cancel.prevent="$wire.closeCalendar()"
        x-on:close="calendarTrigger?.focus()"
        x-on:click="if ($event.target === $el) $wire.closeCalendar()">
        @if ($calendarFor !== null)
            @php($calendar = $this->calendar)
            <div class="grid gap-4 p-4 min-[360px]:p-5">
                <header class="flex items-center justify-between gap-3">
                    <div>
                        <h2 id="statistics-calendar-title" class="text-xl font-semibold">Choose {{ $calendarFor }} date</h2>
                        <p class="text-sm text-galaxy-muted">Persian calendar</p>
                    </div>
                    <button autofocus type="button" class="modal-close shrink-0" aria-label="Close calendar" wire:click="closeCalendar">
                        <i class="bi bi-x-lg" aria-hidden="true"></i>
                    </button>
                </header>
                <div class="statistics-calendar-controls grid items-center gap-2">
                    <button type="button" class="statistics-button px-0" aria-label="Previous month" wire:click="stepCalendarMonth(-1)" wire:loading.attr="disabled">
                        <i class="bi bi-chevron-left" aria-hidden="true"></i>
                    </button>
                    <select class="statistics-calendar-field" aria-label="Persian month" wire:loading.attr="disabled"
                        x-on:change="$wire.showCalendarMonth({{ $calendarYear }}, Number($event.target.value))">
                        @foreach ($calendar['months'] as $index => $month)
                            <option value="{{ $index + 1 }}" @selected($calendarMonth === $index + 1)>{{ $month }}</option>
                        @endforeach
                    </select>
                    <input type="number" class="statistics-calendar-field text-center tabular-nums" aria-label="Persian year"
                        min="1000" max="2999" value="{{ $calendarYear }}" wire:loading.attr="disabled"
                        x-on:keydown.enter.prevent="$el.blur()"
                        x-on:change="$el.validity.valid && $el.value ? $wire.showCalendarMonth(Number($el.value), {{ $calendarMonth }}) : ($el.value = {{ $calendarYear }})">
                    <button type="button" class="statistics-button px-0" aria-label="Next month" wire:click="stepCalendarMonth(1)" wire:loading.attr="disabled">
                        <i class="bi bi-chevron-right" aria-hidden="true"></i>
                    </button>
                </div>
                <div class="statistics-calendar-grid grid grid-cols-7 gap-1" aria-label="{{ $calendar['months'][$calendarMonth - 1] }} {{ $calendarYear }}">
                    @foreach (['Sat', 'Sun', 'Mon', 'Tue', 'Wed', 'Thu', 'Fri'] as $weekday)
                        <span class="pb-1 text-center text-xs text-galaxy-muted">{{ $weekday }}</span>
                    @endforeach
                    @for ($index = 0; $index < $calendar['offset']; $index++)
                        <span aria-hidden="true" wire:key="calendar-spacer-{{ $index }}"></span>
                    @endfor
                    @for ($day = 1; $day <= $calendar['days']; $day++)
                        @php($date = $this->calendarDate($day))
                        <button type="button" class="statistics-day" wire:key="calendar-day-{{ $day }}"
                            wire:click="selectDay({{ $day }})" wire:loading.attr="disabled"
                            aria-pressed="{{ $date === $calendar['selected'] ? 'true' : 'false' }}"
                            @if ($date === $calendar['today']) aria-current="date" @endif
                            aria-label="{{ $day }} {{ $calendar['months'][$calendarMonth - 1] }} {{ $calendarYear }}">{{ $day }}</button>
                    @endfor
                </div>
            </div>
        @endif
    </dialog>
</div>
