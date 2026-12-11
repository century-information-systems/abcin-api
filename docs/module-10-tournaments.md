# Module 10: tournaments

All routes below are under `/api/v1`. Responses use the standard `{success, message, data}` envelope. Authenticated management routes require the `super_admin` role; entry routes require a linked player account. The `TournamentPolicy` has separate abilities for creation, publishing, entry review, draw generation and results so module based RBAC can be added later.

## Tournament lifecycle

1. `GET /tournament-events/catalog` returns the 16 supported event definitions.
2. `POST /admin/tournaments` creates a draft. `PATCH /admin/tournaments/{id}` updates it. Supply name, venue, `start_date`, `end_date`, `registration_opens_at`, `registration_closes_at`, `fee_model` (`free`, `per_tournament`, `per_event`), `tournament_fee_kobo`, optional `max_events_per_player`, and an `events` array. Each event has a catalogue `code`, `format`, optional `capacity` and `fee_kobo`. Amounts are integer kobo; dates are ISO values with an explicit offset.
3. `POST /admin/tournaments/{id}/assets` accepts optional multipart `banner` (image, 4 MB maximum) and `rules` (PDF, 10 MB maximum). `POST /admin/tournaments/{id}/publish` makes the tournament visible to `GET /tournaments` and `GET /tournaments/{slug}`.
4. `POST /admin/tournaments/{id}/close-registration` stops new entries. Registration also closes at its configured deadline. `POST /admin/tournaments/{id}/complete` requires every event draw to be published and finished.

## Player entries and payment

- `GET /tournament-players?search=` finds a registered doubles partner. `POST /tournament-events/{id}/enter` takes optional `partner_id`; singles omit it. The logged-in player is always the entrant. Age is measured at tournament start, and the server checks gender, active verification, duplicate entries and the tournament-wide event limit.
- A doubles partner uses `POST /event-entries/{id}/accept`. `GET /my-tournament-entries` shows the logged-in player's own entries and invitations. `POST /event-entries/{id}/withdraw` releases an unapproved place.
- Capacity counts pairs as one entry. Full events place new entries on a waitlist. Rejection or withdrawal offers the oldest waitlisted entry a place; waitlisted players are not charged.
- Free accepted entries become `pending_review`. For paid entries, each player uses `POST /event-entries/{id}/pay` with `callback_url`, then `POST /tournament-payments/{id}/verify` after Paystack redirects. The signed Paystack webhook also verifies server-side. A per-tournament payment is reused across that player's eligible events; a per-event doubles entry requires both partners to pay.
- `GET /admin/tournaments/{id}/entries` and `PATCH /admin/event-entries/{id}/review` (`decision: approve|reject`, reason required for rejection) form the review queue. A rejected paid entry is flagged for manual refund review when its payment no longer covers another active entry.

## Draws and results

- After registration closes, `POST /admin/tournament-events/{id}/bracket` with `seeding: manual|random` creates a draft from approved entries. `manual` uses entry order. `GET /admin/tournament-events/{id}/bracket` shows the draft; `POST /admin/brackets/{id}/publish` makes it available at `GET /tournament-events/{id}/bracket`. An unplayed draft may be reshuffled with `POST /admin/brackets/{id}/reseed`.
- Single elimination pads to the next power of two and advances byes. Double elimination has winners, losers and grand final paths. Round robin creates all pairwise group matches and computed standings; after every group match finishes, `POST /admin/brackets/{id}/seed-knockout` creates a knockout stage.
- `PATCH /admin/bracket-matches/{id}/result` takes `winner_entry_id`, `score` and `outcome` (`played`, `walkover`, `retirement`). It saves the official `game_results` row and advances the draw in one transaction. `GET /admin/bracket-matches/{id}/correction-impact` previews dependent matches; `PATCH /admin/bracket-matches/{id}/correction` requires a reason, clears affected results and rebuilds unaffected progression.
- `GET /admin/game-results` lists bracket and standalone results. `POST /admin/game-results` records a standalone result with category, side names, winner, score and played date. Tournament results do not update M9 ranking points.
- The Content Manager can enter ranking-point results manually through the existing authenticated `match-results` API and the `/content-manager/rankings` screen. Tournament game results are never copied into that table automatically.
