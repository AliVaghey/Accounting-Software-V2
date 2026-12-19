@props(['id', 'title', 'description', 'rows', 'empty', 'neutral' => false])

<section class="grid min-w-0 gap-3" aria-labelledby="{{ $id }}">
    <header>
        <h2 id="{{ $id }}" class="text-lg font-semibold">{{ $title }}</h2>
        <p class="text-sm text-galaxy-muted">{{ $description }}</p>
    </header>
    @if ($rows !== [])
        <dl class="statistics-rows divide-y divide-galaxy-muted/12 rounded-2xl px-4">
            @foreach ($rows as $row)
                <div class="grid min-w-0 gap-2 py-3" wire:key="{{ $id }}-{{ $row['id'] }}"
                    style="--share: {{ $row['share'] }}%; --share-color: {{ $row['color'] ?? ($neutral ? 'var(--color-statistics-untagged)' : 'var(--color-galaxy-accent)') }}">
                    <div class="grid grid-cols-[minmax(0,1fr)_minmax(0,1fr)] items-baseline gap-x-3">
                        <dt class="flex min-w-0 items-baseline gap-2 text-sm font-medium wrap-anywhere">
                            @if ($neutral)
                                <span class="statistics-swatch" aria-hidden="true"></span>
                            @endif
                            <span class="min-w-0">{{ $row['name'] }}</span>
                        </dt>
                        <dd class="flex min-w-0 flex-wrap items-baseline justify-end gap-x-2 text-right tabular-nums">
                            <span class="min-w-0 text-sm font-semibold wrap-anywhere">{{ number_format($row['amount']) }}</span>
                            <span class="min-w-11 text-xs text-galaxy-muted">{{ number_format($row['share'], 1) }}%</span>
                        </dd>
                    </div>
                    <div class="statistics-share" aria-hidden="true"></div>
                </div>
            @endforeach
        </dl>
    @else
        <p class="statistics-rows rounded-2xl px-4 py-3 text-sm text-galaxy-muted">{{ $empty }}</p>
    @endif
</section>
