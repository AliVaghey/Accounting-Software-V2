<?php

use App\Models\Tag;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Livewire\Attributes\Computed;
use Livewire\Attributes\On;
use Livewire\Component;

new class extends Component
{
    public function boot(): void
    {
        abort_unless(auth()->check(), 403);
    }

    /** @return array{today: string, date: string, month: string, start: Carbon, end: Carbon} */
    #[Computed]
    public function period(): array
    {
        $today = now('Asia/Tehran');
        $calendar = IntlCalendar::createInstance('Asia/Tehran', 'en_US@calendar=persian');
        $calendar->setTime($today->getTimestamp() * 1000);
        $start = $today->copy()->subDays($calendar->get(IntlCalendar::FIELD_DAY_OF_MONTH) - 1)->startOfDay();
        $end = $start->copy()->addDays($calendar->getActualMaximum(IntlCalendar::FIELD_DAY_OF_MONTH));
        $formatter = new IntlDateFormatter('en_US@calendar=persian', IntlDateFormatter::NONE,
            IntlDateFormatter::NONE, 'Asia/Tehran', IntlDateFormatter::TRADITIONAL, 'EEEE, d MMMM yyyy');
        $date = $formatter->format($today);
        $formatter->setPattern('MMMM yyyy');

        return [
            'today' => $today->toDateString(),
            'date' => $date,
            'month' => $formatter->format($today),
            'start' => $start->utc(),
            'end' => $end->utc(),
        ];
    }

    /** @return array{count: int, income: int, expense: int, untagged: int, tags: list<array{id: int, name: string, color: string, amount: int, percentage: float, offset: float}>} */
    #[Computed]
    public function statistics(): array
    {
        $user = $this->currentUser();
        $start = $this->period['start'];
        $end = $this->period['end'];
        $inMonth = fn (Builder $query): Builder => $query->where('transactions.user_id', $user->id)
            ->where('transactions.created_at', '>=', $start)->where('transactions.created_at', '<', $end)
            ->where('transactions.is_income', false);
        $monthly = $user->transactions()->where('created_at', '>=', $start)->where('created_at', '<', $end);
        $count = (clone $monthly)->count();
        $income = (int) (clone $monthly)->where('is_income', true)->sum('amount');
        $expense = (int) (clone $monthly)->where('is_income', false)->sum('amount');
        $tags = $user->tags()->whereHas('transactions', $inMonth)
            ->withSum(['transactions' => $inMonth], 'amount')
            ->orderByDesc('transactions_sum_amount')->orderBy('name')->orderBy('id')->get();
        $untagged = $expense - (int) $tags->sum('transactions_sum_amount');
        $offset = 0.0;
        $breakdown = $tags->map(function (Tag $tag) use ($expense, &$offset): array {
            $amount = (int) $tag->getAttribute('transactions_sum_amount');
            $percentage = $expense > 0 ? $amount / $expense * 100 : 0.0;
            $entry = [
                'id' => $tag->id,
                'name' => $tag->name,
                'color' => $tag->color,
                'amount' => $amount,
                'percentage' => $percentage,
                'offset' => -$offset,
            ];
            $offset += $percentage;

            return $entry;
        })->all();

        return ['count' => $count, 'income' => $income, 'expense' => $expense, 'untagged' => $untagged, 'tags' => $breakdown];
    }

    #[On('transaction-saved')]
    #[On('transaction-deleted')]
    public function refreshStatistics(): void
    {
        unset($this->period, $this->statistics);
    }

    protected function currentUser(): User
    {
        $user = auth()->user();

        abort_unless($user instanceof User, 403);

        return $user;
    }
};
?>

<div class="flex flex-col gap-6">
    <header class="flex flex-col gap-3">
        <p class="text-sm text-galaxy-muted">Accounting Software</p>
        <h1 class="text-2xl font-semibold tracking-tight">Dashboard</h1>
        <time datetime="{{ $this->period['today'] }}" class="text-sm text-galaxy-muted tabular-nums">{{ $this->period['date'] }}</time>
    </header>

    <section class="dashboard-statistics flex min-w-0 flex-col gap-4 rounded-3xl p-5" aria-labelledby="monthly-statistics-heading">
        <header class="flex flex-col gap-1">
            <h2 id="monthly-statistics-heading" class="text-lg font-semibold">This month by tag</h2>
            <p class="text-sm text-galaxy-muted">{{ $this->period['month'] }} · {{ number_format($this->statistics['count']) }} {{ Str::plural('transaction', $this->statistics['count']) }}</p>
        </header>

        <dl class="grid grid-cols-2 gap-4" aria-label="Monthly totals">
            <div class="flex min-w-0 flex-col gap-1">
                <dt class="text-sm text-galaxy-muted">Total income</dt>
                <dd class="text-xl font-semibold text-transaction-income tabular-nums wrap-anywhere">{{ number_format($this->statistics['income']) }}</dd>
            </div>
            <div class="flex min-w-0 flex-col gap-1 text-right">
                <dt class="text-sm text-galaxy-muted">Total expenses</dt>
                <dd class="text-xl font-semibold text-transaction-expense tabular-nums wrap-anywhere">{{ number_format($this->statistics['expense']) }}</dd>
            </div>
        </dl>

        <figure class="flex flex-col items-center gap-3">
            <svg viewBox="0 0 200 200" class="size-32 max-w-full" role="img" aria-labelledby="monthly-chart-title" aria-describedby="monthly-chart-description">
                <title id="monthly-chart-title">{{ $this->statistics['expense'] > 0 ? 'Share of total expenses by tag this Persian month' : 'No expenses this Persian month' }}</title>
                <circle cx="100" cy="100" r="96" fill="var(--color-galaxy-muted)" />
                @foreach ($this->statistics['tags'] as $tag)
                    <circle wire:key="monthly-slice-{{ $tag['id'] }}" cx="100" cy="100" r="48" fill="none" stroke="{{ $tag['color'] }}" stroke-width="96"
                        pathLength="100" stroke-dasharray="{{ $tag['percentage'] }} 100" stroke-dashoffset="{{ $tag['offset'] }}" transform="rotate(-90 100 100)" />
                @endforeach
            </svg>
            <figcaption id="monthly-chart-description" class="text-center text-xs leading-5 text-galaxy-muted">Each slice shows a tag’s share of total expenses.</figcaption>
        </figure>

        @if ($this->statistics['tags'] !== [])
            <dl class="flex flex-col gap-4" aria-label="Monthly tag breakdown">
                @foreach ($this->statistics['tags'] as $tag)
                    <div wire:key="monthly-tag-{{ $tag['id'] }}" class="grid min-w-0 grid-cols-[minmax(0,1fr)_minmax(0,1fr)] items-start gap-3">
                        <dt class="flex min-w-0 items-start gap-2 text-sm">
                            <span class="mt-1 size-3 shrink-0 rounded-full border border-white/30" style="background-color: {{ $tag['color'] }}" aria-hidden="true"></span>
                            <span class="wrap-anywhere">{{ $tag['name'] }}</span>
                        </dt>
                        <dd class="flex min-w-0 flex-col gap-1 text-right tabular-nums">
                            <span class="text-sm font-semibold wrap-anywhere">{{ number_format($tag['amount']) }}</span>
                            <span class="text-xs text-galaxy-muted">{{ number_format($tag['percentage'], 1) }}% of expenses</span>
                        </dd>
                    </div>
                @endforeach
                @if ($this->statistics['untagged'] > 0)
                    <div class="grid min-w-0 grid-cols-[minmax(0,1fr)_minmax(0,1fr)] items-start gap-3">
                        <dt class="flex min-w-0 items-start gap-2 text-sm">
                            <span class="mt-1 size-3 shrink-0 rounded-full bg-galaxy-muted" aria-hidden="true"></span>
                            <span>Untagged</span>
                        </dt>
                        <dd class="flex min-w-0 flex-col gap-1 text-right tabular-nums">
                            <span class="text-sm font-semibold wrap-anywhere">{{ number_format($this->statistics['untagged']) }}</span>
                            <span class="text-xs text-galaxy-muted">{{ number_format($this->statistics['untagged'] / $this->statistics['expense'] * 100, 1) }}% of expenses</span>
                        </dd>
                    </div>
                @endif
            </dl>
            <details class="text-xs leading-5 text-galaxy-muted">
                <summary class="min-h-11 cursor-pointer py-3">How these totals are counted</summary>
                <p>Each tag’s percentage is its expense amount divided by total expenses this Persian month. Income is excluded. Expenses can have one tag; untagged expenses are shown in gray.</p>
            </details>
        @else
            <p class="text-sm leading-6 text-galaxy-muted">{{ $this->statistics['expense'] === 0 ? 'No expenses this Persian month. Add one to start your expense breakdown.' : 'No tagged expenses this Persian month. Untagged expenses are shown in gray. Add a tag to an expense to see its breakdown.' }}</p>
            <button type="button" class="auth-link self-start" x-data x-on:click="$dispatch('open-transaction-modal')" aria-haspopup="dialog" aria-controls="add-transaction-modal">Add transaction</button>
        @endif
    </section>
</div>
