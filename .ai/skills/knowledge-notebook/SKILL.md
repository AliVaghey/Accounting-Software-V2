---
name: knowledge-notebook
description: Consult and maintain Accounting Software's project knowledge before working on the application and after each task, including implemented behavior, routes, and related source files.
---

# Knowledge Notebook

This notebook describes the application as implemented. Read it before taking action, then read the feature notes relevant to the task. Confirm details against source code when they may have changed.

## Project Context

Accounting Software is a minimal personal transaction tracking application. Project requirements live in [project-information.md](../../guidelines/project-information.md): English, Asia/Tehran timezone, neumorphism, dark galaxy indigo colors, Bootstrap Icons, and a mobile size layout centered on desktop. Authentication, navigation, tags, contacts, transactions, debts and loans, the Dashboard, and Statistics are implemented.

## Feature Index

- [Project foundation](features/project-foundation.md): Installed stack, framework health endpoint (`GET /up`), infrastructure, and configuration differences. The starter welcome page has been removed.
- [Authentication](features/authentication.md): Session login, registration, remember me, logout, validation, throttling, guest redirects, and the protected Dashboard (`GET /home`, named `home`). Authentication forms use a centered mobile layout in dark indigo neumorphism.
- [Navigation menu](features/navigation-menu.md): Fixed bottom navigation on authenticated pages, active links with hover prefetching, a More drop-up linking to Statistics and Contacts, and the shared transaction editor.
- [Tags](features/tags.md): Account-owned tags at `GET /tags` (named `tags`), an unpaginated alphabetical list of color cards, Livewire create/edit dialogs, and expense attachments limited to one tag per transaction.
- [Contacts](features/contacts.md): Account-owned contacts at `GET /contacts` (named `contacts`), a two-column infinite-scroll grid, optional private profile photos, create/edit dialogs, hidden icon actions, confirmed deletion, and protected profiles with loan/debt balances at `GET /contacts/{contact}`.
- [Debts and loans](features/debts-and-loans.md): Contact profiles show green loan and red debt totals, linking to independently scoped, infinitely scrolling histories at `GET /contacts/{contact}/loans` and `/contacts/{contact}/debts`. Dedicated editor instances fix the contact and classification. Loan = expenses minus income; debt = income minus expenses. Ordinary transactions never affect these balances.
- [Transactions](features/transactions.md): Account-owned income/expense CRUD at `GET /transactions`, with a tag filter, Latest and amount sorts, infinite scrolling, and signed colored cards with Persian dates. The shared add/edit modal supports live amount formatting, one optional expense tag, optional paginated contacts, and fixed save buttons. Income saves without tags; a migration normalizes legacy attachments and enforces the single-tag limit.
- [Dashboard](features/dashboard.md): `GET /home` shows today's Persian date, current Persian-month income (green) and expense (red) totals, an expense-amount pie with matching tag percentages and a gray untagged remainder, and the latest 30 owned transactions in a deferred Livewire component. Percentages use tag expense amount / total expense amount × 100; income never contributes to the pie.
- [Statistics](features/statistics.md): `GET /statistics` reports income, expenses, tag and contact shares, and on-demand transactions for an inclusive range selected with Persian calendars.

## Maintaining the Notebook

After each task, update this index and the affected feature notes to reflect the verified result. For a new feature, create `features/{feature_name}.md` and add a brief description and relative link here. Keep one maintained explanation per feature rather than a chronological task log.

Each feature note must explain:

- Purpose, implementation status, and observable behavior.
- Related routes: HTTP methods, paths, route names, and access restrictions when applicable.
- Related controllers or Livewire components, views, models, and services using repository relative paths. Explicitly mark layers that do not apply.
- Relevant persistence, validation, authorization, integrations, and configuration when implemented.
- Existing verification coverage and known limitations relevant to later work. Distinguish checks actually run from tests merely present.

Record implemented facts separately from requirements or planned behavior. Update renamed or removed routes and source references. Do not store secrets, personal transaction data, or environment credentials.
