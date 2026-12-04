<x-layouts.app :title="$ledgerType === 'loan' ? 'Loan history' : 'Debt history'">
    <livewire:contact-ledger :contact-id="$contact->id" :ledger-type="$ledgerType" />
</x-layouts.app>
