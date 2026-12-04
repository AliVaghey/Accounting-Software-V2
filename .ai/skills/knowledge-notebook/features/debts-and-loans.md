# Debts and Loans

## Purpose and Behavior

Implemented from `.prompts/09.Debts-and-loans.md`. A contact profile displays the contact's name and private photo or initial, a green total loan, and a red total debt. Each balance card links to its history. Loan balance is the sum of loan expenses minus loan income; debt balance is debt income minus debt expenses. Totals include the entire matching history, independent of the visible batch. Zero is displayed as 0, and overpayments retain their negative balance. No currency or fractional amount convention is introduced.

Loan and debt histories each show a total card, a contextual Add button, and the existing signed, color-coded transaction cards with Persian dates. Histories initially show 12 entries, newest creation time first with descending ID as a tie breaker. The intersection sentinel loads another 12, with a manual Load more fallback, stopping after the last batch. Entries are filtered by current account, selected contact, and ledger type. An ordinary transaction associated with the contact does not appear in either history or contribute to either balance.

Each history mounts a dedicated instance of the existing transaction editor with its own native dialog ID, event names, form IDs, and fixed contact. The contact name is shown without a contact picker, and saving always uses the server-held contact even if client form state is tampered with. Loan expense means lending money, loan income means receiving a repayment; debt income means borrowing money, debt expense means repaying it. Both editors retain live thousands separators, optional descriptions, one optional expense tag, tag-free income, pinned save buttons, validation, focus containment, and Escape/backdrop cancellation. The global navigation Add button remains the ordinary transaction editor.

History cards support contextual editing and confirmed deletion. Saves and deletions recalculate totals and refresh the current loaded range. Editing a classified entry from the general Transactions or Dashboard editor also fixes its original contact and preserves its classification. Contact deletion preserves transactions and their classification while nulling the contact association; orphaned entries remain in the general ledger and can be edited there without reassignment. Classified entries are also ordinary money movements in the global transaction list and Dashboard totals; those screens do not exclude them.

## Routes

All routes use web and auth middleware in `routes/web.php`; guests redirect to login and missing or foreign contacts return 404.

| Method | Path | Name | Behavior |
| --- | --- | --- | --- |
| GET/HEAD | `/contacts/{contact}` | `contacts.show` | Contact identity, loan/debt balances, and history links |
| GET/HEAD | `/contacts/{contact}/loans` | `contacts.loans` | Loan history and fixed-contact loan editor |
| GET/HEAD | `/contacts/{contact}/debts` | `contacts.debts` | Debt history and fixed-contact debt editor |

Mutations use Livewire's managed update endpoint. No custom mutation routes are added. Contextual editor events are `open-loan-transaction-modal`, `edit-loan-transaction`, `open-debt-transaction-modal`, and `edit-debt-transaction`. Global events remain `open-transaction-modal` and `edit-transaction`; every successful save dispatches `transaction-saved`.

## Related Source

- Controller: `app/Http/Controllers/ContactController.php` checks contact ownership in `show`, `loans`, and `debts`. Profile balances are prepared here before rendering.
- Views: `resources/views/contacts/show.blade.php` renders the profile; `resources/views/contacts/history.blade.php` mounts the ledger with its contact and type.
- Ledger SFC: `resources/views/components/⚡contact-ledger.blade.php` owns authorized contact resolution, scoped eager-loaded pagination, totals, refresh events, and deletion.
- Editor SFC: `resources/views/components/⚡add-transaction-modal.blade.php` accepts optional `fixedContactId` and `ledgerType` mount parameters. `editorPrefix` isolates dialog/event/form identities. Context, edited identity, and original classification/contact are locked. Ordinary and contextual editors share validation and atomic persistence.
- Shared card: `resources/views/components/transaction-card.blade.php` accepts optional `editEvent` and `modalId` props; defaults preserve global list behavior.
- Models: `Contact::ledgerBalance()` in `app/Models/Contact.php` runs owner/contact/type-scoped integer aggregate queries. `app/Models/Transaction.php` documents nullable `ledger_type`, which is assigned explicitly by the editor and is not mass assignable.
- Migration: `database/migrations/2026_12_04_145042_add_ledger_type_to_transactions_table.php` adds nullable `ledger_type` and a composite owner/contact/type/created_at/ID index. Existing records remain unclassified and unchanged. Rollback removes the index and classification column, losing classification but retaining transactions.
- Factory: `database/factories/TransactionFactory.php` provides `loan()` and `debt()` states; use `for($user)->for($contact)` to make ownership explicit.
- Styles: `resources/css/app.css` adds `contact-balance` using existing galaxy tokens and neumorphic shadows. The 440px centered mobile shell, Bootstrap Icons, and Instrument Sans remain in use.
- Services: none; this follows the existing controller/model and Livewire SFC architecture.

## Authorization and Validation

Ledger and editor components refuse guest initial renders and updates in `boot()`. Contact reads are resolved through the current user's contacts; history reads, deletes, and edits additionally constrain transaction owner, contact, and classification. Saving rechecks contact existence/ownership and transaction ownership. Stale classifications or reassigned classified transactions are rejected. Locked context and pagination properties prevent client-side modification. Fixed contact values are restored before validation and persistence. Ordinary creations always have null classification. All free text is Blade-escaped. Tag ownership and one-expense-tag rules remain enforced by the shared editor and database constraint.

## Verification

- `php artisan test --compact tests/Feature/DebtsAndLoansTest.php tests/Feature/ContactsTest.php tests/Feature/TransactionsTest.php tests/Feature/NavigationMenuTest.php tests/Feature/DashboardTest.php`: passed, 155 cases and 798 assertions. The new suite was subsequently strengthened to cover preserving a loaded range, orphaned classified entries, and stale contact/classification changes; all 43 cases passed with 202 assertions. It also covers both formulas/directions, large totals, negative balances, scope separation, routes, infinite batches, fixed-contact creation, editing, cancellation, refresh/deletion, ownership changes, locked context, invalid types, escaping, and guests.
- PHPStan passed with zero errors; Pint passed. Windows `cmd.exe /c npm run build` passed with the existing optional fontaine fallback warning.
- Headless Chrome passed 27 checks against isolated temporary database fixtures: profile balances and layout at 320/390/768/1440px; automatic 12 → 24 → 26 history scrolling and termination; dedicated modal isolation; initial amount focus; fixed contact; live amount formatting; visible save buttons at 320px; expense/income creation; edit prefill and direction conversion; recalculated balances; profile refresh through Livewire navigation; Escape/reset; and independent global editor reuse. No JavaScript exceptions occurred. Preview fixtures were not inserted into the application database.
- Contact profile, loan history, and debt history design inspectors passed with zero failures at 390/768/1440px. Allowances preserve required neumorphic buttons/shadows and ordinary content passing behind the fixed navigation. Their desktop whitespace warnings follow the required centered mobile layout. Screenshots of all three screens at all three widths and the 320px loan modal were visually reviewed. CSS source lint passed with warnings for the required neumorphic shadows; the source checker does not support Blade filenames, so rendered output was checked in Chrome.
- `php artisan migrate --no-interaction` applied the classification migration to the local application database. Existing transactions are preserved and remain unclassified. No sample records were inserted there.
- Design reference: True-black flat, seed 1134404285, adapted to the required indigo/neumorphism and mobile shell; no redraws. The profile answers “What do we owe each other?” and each history answers “What remains on this loan/debt?” Its face is the signed balance and Persian-dated money movements, with account data computed from actual rows.
