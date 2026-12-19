# Statistics

Implemented from `.prompts/10.Statistics.md`. The report answers “How much came in and went out between these two Persian dates?” It uses Instrument Sans, Bootstrap Icons, and the same centered 440px maximum indigo neumorphic shell as the Dashboard. The signature is the expense pie matched to the amounts, percentages, and colors in the tag list.

The report defaults to the full current Persian month in Asia/Tehran. Start and end buttons open a Saturday-first Persian calendar in a native dialog. Users can step through months, choose a month, or enter a year. ICU provides month lengths and calendar conversion. The picked dates are drafts until Apply dates is pressed; reversed ranges show a validation message while retaining the previous results. The applied dates appear on the Overall card. All queries filter `transactions.created_at` from Tehran midnight at the start through (exclusively) Tehran midnight on the day after the end, converted to UTC.

- Overall shows the amount of income, amount of expenses, count, and expense pie. Owned expense tags use their saved colors and untagged expenses use a gray slice.
- Tags shows each matching tag's expense amount and percentage of all expenses, including a gray Untagged row when applicable. Legacy income tags do not contribute.
- Contacts shows the positive sum of both directions for each matching contact and its percentage of all income plus expenses; entries without a contact still count in the denominator.
- Transactions loads only after pressing Load transactions. The read-only list shows 20 at a time in descending creation time, then ID order, with signed amounts, Persian timestamps, and available descriptions, contacts, and expense tags. Applying a different range closes the list. Transaction save/delete events refresh the report and reset list pagination.

Amounts use the original stored units, with grouped digits. Zero totals and ranges with no matches have explicit empty states. Loan and debt ledger entries participate like other transactions. Queries use the signed-in account, and even stale foreign contacts or tag links cannot disclose foreign records. Dates and list visibility are locked Livewire properties set by server actions. No new storage or dependencies were needed.

## Routes and source

- `GET|HEAD /statistics`, named `statistics`, is the existing auth-protected view route in `routes/web.php`; More in the bottom navigation opens it. Interactive actions use Livewire's managed update endpoint.
- `resources/views/statistics.blade.php` mounts `resources/views/components/⚡statistics-report.blade.php`. The component owns the calendar, scoped aggregation and pagination; `resources/views/components/statistics-breakdown.blade.php` renders the tag and contact rows. Presentation uses `resources/css/app.css` and the shared layout.
- Existing `User`, `Transaction`, `Tag`, and `Contact` models supply ownership and relationships. No controllers, services, or migrations were added.

## Verification

`tests/Feature/StatisticsTest.php` covers calendar year rollover and leap days, Tehran timestamp boundaries, invalid ranges, aggregate percentages, private record exclusion, safe rendering, on-demand loading, and pagination. `tests/Feature/NavigationMenuTest.php` verifies the existing route and navigation.

- Statistics, navigation, and Dashboard tests passed: 39 tests and 258 assertions. Pint, PHPStan, and the Windows production asset build passed.
- The frontend direction was True-black flat (seed 1495357993), adapted to the required indigo palette, neumorphic elevation, and mobile width. The design inspector passed at 390, 768, and 1440px with no failures; the remaining warning describes the required desktop margins. The chart and row colors match, columns align, and the report's lower sections remain visible on scroll above the fixed navigation. Percentages are rounded individually for display.
- Chrome confirmed the calendar's initial focus, month navigation, and Escape focus restoration at 320px. The isolated preview timed out before the complete interaction walkthrough; the feature tests cover filtering and loading. Preview fixtures were isolated from the application database.
