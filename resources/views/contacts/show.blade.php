<x-layouts.app title="Contact profile">
    <div class="flex flex-col gap-8">
        <header class="flex flex-col gap-5">
            <p class="text-sm text-galaxy-muted">Accounting Software</p>
            <a href="{{ route('contacts') }}" wire:navigate class="auth-link inline-flex min-h-11 items-center gap-2 self-start text-sm">
                <i class="bi bi-arrow-left" aria-hidden="true"></i> Contacts
            </a>
            <div class="flex min-w-0 items-center gap-4">
                @if ($contact->profile_photo)
                    <img src="{{ route('contacts.photo', $contact) }}" alt="" class="contact-avatar">
                @else
                    <span class="contact-avatar" aria-hidden="true">{{ Str::upper(Str::substr($contact->name, 0, 1)) }}</span>
                @endif
                <h1 class="min-w-0 text-2xl font-semibold tracking-tight wrap-anywhere">{{ $contact->name }}</h1>
            </div>
        </header>

        <section aria-label="Contact balances" class="flex flex-col gap-4">
            <a href="{{ route('contacts.loans', $contact) }}" wire:navigate class="contact-balance flex min-w-0 flex-col gap-3 rounded-3xl p-5">
                <span class="text-sm text-galaxy-muted">Total loan</span>
                <span class="text-right text-3xl font-semibold text-transaction-income tabular-nums wrap-anywhere">{{ number_format($loanBalance) }}</span>
                <span class="flex items-center justify-between gap-3 text-sm">Loan history <i class="bi bi-arrow-right" aria-hidden="true"></i></span>
            </a>
            <a href="{{ route('contacts.debts', $contact) }}" wire:navigate class="contact-balance flex min-w-0 flex-col gap-3 rounded-3xl p-5">
                <span class="text-sm text-galaxy-muted">Total debt</span>
                <span class="text-right text-3xl font-semibold text-transaction-expense tabular-nums wrap-anywhere">{{ number_format($debtBalance) }}</span>
                <span class="flex items-center justify-between gap-3 text-sm">Debt history <i class="bi bi-arrow-right" aria-hidden="true"></i></span>
            </a>
        </section>
    </div>
</x-layouts.app>
