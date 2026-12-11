# Module 11: Admin insights

Run `php artisan migrate` to create `settings` and `audit_logs` and add `completed_at` to tournament payments. The migration seeds the two club fees from the current payment config and copies existing M10 audit entries into the unified log with stable source keys. Earlier activity with no stored audit row cannot be reconstructed.

Super Admin routes under `/api/v1/admin`:

- `GET /settings` returns the new club registration and annual renewal fees as strings in kobo. `PATCH /settings` accepts `{ "settings": [{ "key": "club_registration_fee", "value": "6000000" }] }`; unknown keys and invalid values reject the whole request. Only changed values create audit entries.
- `GET /reports?months=3|6|12`, `?scope=all`, or `?from=YYYY-MM-DD&to=YYYY-MM-DD` returns eight operational and membership KPIs, club/player/tournament/entry status breakdowns, monthly player registrations, and confirmed gross collections by payment type and month. Date ranges include both selected Lagos calendar dates. Only completed payments with a completion timestamp count. Gross collections include club payments, player dues, and tournament fees before club shares. Current status counts remain all-time regardless of the selected period.
- `GET /reports/exports/{kind}` accepts the same period filters and streams `clubs`, `players`, `payments`, `tournament-entries`, or `summary` as CSV. Record exports use the selected registration period; the payments export uses completion date and completed payments. Names and contact details are included where operationally useful; NIN, private documents, and payment secrets are excluded. Text cells are escaped to avoid spreadsheet formula execution.
- `GET /audit-logs?actor=&action=&from=&to=&page=&per_page=` returns newest-first, paginated, read-only entries. Date filters are inclusive Lagos calendar dates.

Authenticated payers can read `GET /api/v1/payments/fees` to show the current platform fees. New checkouts use these values; pending checkouts retain their original amount on retry. Completed payment amounts never change.

Audit writes happen in backend model observers or the transactional tournament write path. Paystack confirmations use a unique source key so webhook and callback retries cannot produce a second confirmation entry. The old M10 tournament-specific log remains available for its existing admin view, but each row appears once in the unified log.
