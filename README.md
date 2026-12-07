# Ride Hailing API

A backend slice of a ride-hailing product, built with Laravel 13 and PHP 8.3.

A rider asks for a price, requests a trip, gets matched with a nearby driver, and
the driver is paid into a wallet when the payment provider confirms the charge.
That short sentence hides the four things that actually make this domain hard:
pricing that must be explainable, geographic matching that has to stay fast,
trip state that must never move backwards, and money that must never be paid
twice. This repository is my answer to those four problems, written from
scratch, with the tradeoffs made explicit.

- API-only, versioned at `/api/v1` from the first commit
- 50 feature tests covering auth, matching, pricing, the trip lifecycle, the
  wallet ledger and webhook idempotency
- CI on every push: Pint, PHPStan (level 6, Larastan), Pest
- OpenAPI documentation generated from the code at `/docs/api`
- `docker compose up` and the API is running with seeded data

## Contents

- [The problem](#the-problem)
- [What it does](#what-it-does)
- [Domain model](#domain-model)
- [Endpoints](#endpoints)
- [Design decisions](#design-decisions)
- [Running it](#running-it)
- [A full trip, by hand](#a-full-trip-by-hand)
- [Tests and quality gates](#tests-and-quality-gates)
- [What I would do next](#what-i-would-do-next)

## The problem

Most CRUD-shaped portfolio APIs avoid the parts of backend work that need
judgement. This one is built around them:

1. **Pricing.** A fare must be reproducible from the inputs, explainable to the
   rider line by line, and different per service zone.
2. **Matching.** "Which drivers are near this pickup point?" is a geospatial
   query that has to paginate, order by real distance, and stay index-friendly.
3. **State.** A trip moves requested → accepted → started → completed, or to
   cancelled. Only the assigned driver can start it, only the rider can cancel
   it, and a completed trip is final.
4. **Money.** A payment provider will deliver the same webhook more than once,
   sometimes concurrently, sometimes a day late. The driver must be paid exactly
   once, and the wallet must always reconcile with its ledger.

## What it does

- **Accounts.** Register or log in as a rider or a driver. Sanctum personal
  access tokens; a driver account carries a vehicle profile.
- **Fare quotes.** `GET /api/v1/fare-quotes` prices a trip from the tariff of the
  zone that covers the pickup, with the full breakdown returned.
- **Driver matching.** `GET /api/v1/drivers/nearby` returns available drivers
  within a radius, nearest first, paginated.
- **Trip lifecycle.** Request, accept, start, complete, cancel, with the allowed
  transitions enforced in one place.
- **Driver wallet.** A balance plus an append-only ledger. Every movement names
  what caused it, and a given cause can only ever be recorded once.
- **Payment webhooks.** Signed with HMAC-SHA256 over `timestamp.body`, replay
  protected by a tolerance window, and idempotent at two levels.
- **Queued fan-out.** Requesting a trip dispatches a job that looks up the
  drivers who could take it, so the rider's request does not wait on it.

## Domain model

```
users ──┬── driver_profiles ── driver_locations
        │            │
        │            └── wallets ── wallet_transactions
        │
        └── trips ── zones
                     │
              payment_events
```

`zones` are circular service areas with their own tariff (base fare, per
kilometre, per minute, surge multiplier). `trips` snapshots the quote at request
time, so a later tariff change never rewrites history. `wallet_transactions` is
the source of truth for a balance: `wallets.balance_minor` is a cache of its sum,
updated under a row lock.

## Endpoints

| Method | Path | Who | What |
| --- | --- | --- | --- |
| POST | `/api/v1/auth/register` | public | Create a rider or driver, return a token |
| POST | `/api/v1/auth/login` | public | Exchange credentials for a token |
| GET | `/api/v1/auth/me` | any token | The authenticated user |
| POST | `/api/v1/auth/logout` | any token | Revoke the current token |
| GET | `/api/v1/fare-quotes` | any token | Price a trip without booking it |
| GET | `/api/v1/drivers/nearby` | any token | Available drivers near a point, nearest first |
| GET | `/api/v1/trips` | any token | The caller's trips (as rider or as driver) |
| POST | `/api/v1/trips` | rider | Request a trip at the quoted fare |
| GET | `/api/v1/trips/{trip}` | rider or assigned driver | One trip |
| POST | `/api/v1/trips/{trip}/accept` | driver | Take an open trip |
| POST | `/api/v1/trips/{trip}/start` | assigned driver | Trip under way |
| POST | `/api/v1/trips/{trip}/complete` | assigned driver | Finish, split the fare |
| POST | `/api/v1/trips/{trip}/cancel` | rider or assigned driver | Cancel with an optional reason |
| PUT | `/api/v1/driver/location` | driver | Report a position |
| PUT | `/api/v1/driver/status` | driver | Go available or offline |
| GET | `/api/v1/wallet` | any token | Balance and the latest ledger entries |
| GET | `/api/v1/wallet/transactions` | any token | Paginated ledger |
| POST | `/api/v1/webhooks/payments` | signed | Payment provider callback |

Responses are wrapped in `data`; paginated responses also carry `links` and
`meta`. Errors from the domain are `{"message": ..., "error": "<stable_code>"}`
with a meaningful status, so clients switch on `error` and never parse prose:

| Code | Status |
| --- | --- |
| `zone_not_served` | 422 |
| `insufficient_funds` | 422 |
| `invalid_trip_transition` | 409 |
| `driver_unavailable` | 409 |
| `not_the_rider` / `not_the_assigned_driver` / `not_a_rider` / `not_a_driver` | 403 |
| `invalid_signature` / `stale_webhook` | 401 |
| `trip_not_found` | 404 |

Generated documentation: **`/docs/api`** (UI) and **`/docs/api.json`** (OpenAPI 3.1).

## Design decisions

### Money is integers in minor units, everywhere

No floats touch an amount. `quoted_fare_minor`, `balance_minor`,
`amount_minor`: the unit is in the column name so a reviewer can spot a mistake
in a diff. Commission is expressed in basis points (`2000` = 20%) because
percentages as floats are the same bug in a different costume.

### Controllers translate HTTP; services own the rules

A controller validates (form request), calls one service, and renders a
resource. Nothing else. `TripService`, `WalletService`, `FareQuoteService`,
`DriverMatchingService`, `ZoneResolver`, `PaymentWebhookService` and
`DriverPresenceService` hold every decision, which is why the trip rules are
testable without HTTP and why the same rules cannot drift between endpoints.

**Tradeoff:** more files and one extra hop per request. In exchange, the state
machine, the ledger and the pricing rules each have exactly one home.

### The trip lifecycle is a closed graph, not a pile of if-statements

`TripStatus::allowedTransitions()` declares the edges. `TripService` locks the
trip row, checks `canTransitionTo()`, and writes. An illegal move is a 409 with
`invalid_trip_transition`, not a silently ignored field. Adding a state later
means editing one match expression.

### Pricing is deterministic, and that is deliberate

`fare = max(minimum, (base + per_km × km + per_minute × minutes) × surge)`

Duration comes from distance and a configured average speed instead of a routing
provider. That keeps quoting offline, instant and reproducible in a test, and
lets the fare breakdown be asserted to the cent. **Tradeoff:** a real product
needs a route matrix (traffic, one-ways); the interface (`FareQuoteService::quote`)
is the seam where that lands, and nothing else changes.

Zones are circles resolved by `ZoneResolver`, smallest covering zone wins, so a
downtown tariff can beat the regional one that also contains the point.
**Tradeoff:** polygons are the real shape of a service area. Only `Zone::covers()`
and the resolver change when they arrive.

### Matching filters in the database, in the right order

A bounding box on `latitude`/`longitude` uses indexes to cut the candidate set, a
haversine expression filters to the true radius, and the same expression orders
the survivors by real distance. The query builder is used instead of Eloquent
because the result is a projection of two tables plus a computed column, not a
model: `DriverCandidate` is the only shape the rest of the app sees.

**Tradeoff:** `ORDER BY distance` on a computed column cannot use an index, so
paging deep is linear. At fleet scale this becomes PostGIS (`ST_DWithin`) or
Redis `GEOADD`/`GEOSEARCH`; the service boundary means that swap is invisible to
controllers. Haversine on a sphere is accurate to about 0.5%, which is fine for
"who is within 5 km" and wrong for nothing here.

### Money moves in one place, and every movement is traceable

`WalletService` is the only writer of a balance. Each call takes a lock on the
wallet row, checks for an existing ledger row with the same
`(wallet, type, reference_type, reference_id)`, writes the ledger entry and the
new balance in the same transaction. `wallets.balance_minor` can always be
rebuilt by summing the ledger.

### Webhook idempotency is enforced twice

1. `payment_events` has a unique `(provider, event_id)`. A duplicate delivery
   fails the insert and the service returns the stored event, so the provider
   sees the 202 it expects.
2. The wallet ledger has a unique
   `(wallet_id, type, reference_type, reference_id)`. Even if a *different* event
   carried the same trip, the driver cannot be paid twice.

The two levels cover different mistakes: the first stops the same event being
processed, the second stops two events paying for one trip.

A payment can also arrive **before** the trip is completed. Rather than dropping
it, the webhook records `paid_at` and returns; `TripService::complete()` sees the
trip is already paid and settles the earnings then. Whichever path runs second is
a no-op, because both use the same ledger reference.

**Tradeoff:** an outbox/inbox pattern with a queued consumer would scale further
and make retries explicit. For one provider and one write this is the right
amount of machinery.

### Webhooks are authenticated by signature, not by a token

The provider sends `X-Payment-Timestamp` and `X-Payment-Signature`, where the
signature is `hex(HMAC-SHA256(timestamp + "." + rawBody, secret))`. Hashing the
timestamp with the body stops a captured payload being replayed later, the
tolerance window (300s, configurable) bounds clock drift, and the comparison uses
`hash_equals`. The route sits outside `auth:sanctum` because the caller is a
machine with no user.

### Auth: Sanctum tokens, one per device

Bearer tokens rather than cookie sessions, because the clients are mobile apps.
Logging out revokes only the current token, so a second device stays signed in.

### Errors are a domain concern

`DomainException` carries an HTTP status and a stable `error` code, and renders
itself. Services throw domain exceptions and know nothing about HTTP verbs;
adding an error means adding one small class, and clients never parse messages.

### API resources keep the wire format stable

Every response goes through a resource class. Column names are not the contract;
the resource is. That is what lets `driver_earnings_minor` be renamed later
without breaking an app in the field.

## Running it

### With Docker

```bash
docker compose up --build
```

- API: <http://localhost:8000>
- Docs: <http://localhost:8000/docs/api>
- OpenAPI: <http://localhost:8000/docs/api.json>

The API container migrates and seeds on boot; the `worker` service runs
`queue:work` against the same SQLite volume, so the driver fan-out job is
actually processed. Webhook secret: `whsec_demo_local`.

### Locally

Needs PHP 8.3 with `pdo_sqlite`, `mbstring`, `bcmath`, `intl` and Composer.

```bash
composer install
cp .env.example .env
php artisan key:generate
touch database/database.sqlite
php artisan migrate --seed
php artisan serve            # http://127.0.0.1:8000
php artisan queue:work       # optional: processes the fan-out job
```

Seeded accounts, password `password`:

| Email | Role |
| --- | --- |
| `rider@example.com` | rider |
| `ahmed@example.com` | driver, 600 m from the city centre |
| `mona@example.com` | driver, 1.8 km |
| `youssef@example.com` | driver, 4.2 km |
| `salma@example.com` | driver, offline |

Set `RIDE_PAYMENT_WEBHOOK_SECRET` in `.env` to the value your provider signs
with. Without it, every webhook is rejected: failing closed is the point.

## A full trip, by hand

```bash
BASE=http://localhost:8000/api/v1

# 1. Sign in as the rider and keep the token
TOKEN=$(curl -s -X POST $BASE/auth/login \
  -H 'Content-Type: application/json' -H 'Accept: application/json' \
  -d '{"email":"rider@example.com","password":"password"}' | jq -r '.data.token')

# 2. Price a 1 km trip: 500 base + 250/km + 50/min × 3 min
curl -s "$BASE/fare-quotes?pickup_latitude=30.0444&pickup_longitude=31.2357&dropoff_latitude=30.0533829&dropoff_longitude=31.2357" \
  -H "Authorization: Bearer $TOKEN" -H 'Accept: application/json' | jq '.data'

# 3. Who is nearby?
curl -s "$BASE/drivers/nearby?latitude=30.0444&longitude=31.2357" \
  -H "Authorization: Bearer $TOKEN" -H 'Accept: application/json' | jq '.data[].distance_meters'

# 4. Request the trip
TRIP=$(curl -s -X POST $BASE/trips -H "Authorization: Bearer $TOKEN" \
  -H 'Content-Type: application/json' -H 'Accept: application/json' \
  -d '{"pickup_latitude":30.0444,"pickup_longitude":31.2357,"dropoff_latitude":30.0533829,"dropoff_longitude":31.2357}' \
  | jq -r '.data.id')

# 5. The driver takes it, starts it, finishes it
DRIVER=$(curl -s -X POST $BASE/auth/login -H 'Content-Type: application/json' -H 'Accept: application/json' \
  -d '{"email":"ahmed@example.com","password":"password"}' | jq -r '.data.token')
for step in accept start complete; do
  curl -s -X POST $BASE/trips/$TRIP/$step -H "Authorization: Bearer $DRIVER" -H 'Accept: application/json' | jq -r '.data.status'
done

# 6. The provider confirms the charge, signed
BODY="{\"id\":\"evt_1\",\"type\":\"payment.succeeded\",\"data\":{\"trip_id\":$TRIP,\"status\":\"succeeded\",\"amount_minor\":900,\"currency\":\"USD\"}}"
TS=$(date +%s)
SIG=$(printf '%s.%s' "$TS" "$BODY" | openssl dgst -sha256 -hmac "whsec_demo_local" | awk '{print $2}')
curl -s -X POST $BASE/webhooks/payments -H 'Content-Type: application/json' \
  -H "X-Payment-Timestamp: $TS" -H "X-Payment-Signature: $SIG" -d "$BODY" | jq

# 7. The driver's wallet: 900 fare − 20% commission = 720
curl -s $BASE/wallet -H "Authorization: Bearer $DRIVER" -H 'Accept: application/json' | jq '.data.balance_minor'
```

Send the same webhook body twice and the balance stays 720: that is the
idempotency guarantee, and it is covered by tests.

## Tests and quality gates

```bash
vendor/bin/pest          # 50 tests, 226 assertions
vendor/bin/pint --test   # code style
vendor/bin/phpstan       # static analysis, level 6
```

The suite is written as a behaviour specification, not as coverage theatre. Each
file states the rule it defends:

| File | What it pins down |
| --- | --- |
| `tests/Feature/Auth/AuthenticationTest.php` | registration, roles, tokens, revocation, every endpoint requires auth |
| `tests/Feature/Drivers/DriverMatchingTest.php` | radius filtering, nearest-first ordering, offline and busy drivers excluded, pagination |
| `tests/Feature/Trips/FareQuoteTest.php` | tariff arithmetic, surge, minimum fare, smallest-zone resolution, unserved points |
| `tests/Feature/Trips/TripLifecycleTest.php` | the whole happy path, illegal transitions, wrong-actor rejections, cancellation freeing the driver |
| `tests/Feature/Wallet/WalletTest.php` | ledger entries, idempotent credit by reference, overdraft refusal |
| `tests/Feature/Payments/PaymentWebhookTest.php` | signature verification, replay window, duplicate events, double-payment prevention, payout held until completion |

The pricing tests compute the expected fare by hand in a comment
(`500 + round(250 × 1.0) + 50 × 3 = 900`) rather than calling the code twice,
and the trip fixture is exactly one kilometre long so the arithmetic is
checkable on paper.

CI (`.github/workflows/ci.yml`) runs Pint, PHPStan and Pest on every push and
pull request against PHP 8.3.

## What I would do next

In the order I would actually do them:

1. **Replace the matching query at scale.** PostGIS (`ST_DWithin` with a GiST
   index) or Redis `GEOSEARCH`, plus keyset pagination. The current query is
   honest but its `ORDER BY distance` on a computed column cannot be indexed.
2. **A real routing provider.** Distance and duration from a route matrix,
   behind the existing `FareQuoteService` seam, with the estimate kept as the
   fallback when the provider is down.
3. **Offers instead of an open pool.** Right now any available driver may accept
   a requested trip; the fan-out job only logs. A real system offers the trip to
   one driver at a time with a timeout, cascading to the next, which needs an
   expiring offer table and a scheduled sweeper.
4. **Provider abstraction and an inbox/outbox.** Two providers, one interface,
   webhooks persisted first and processed by a queued consumer with retries and
   dead-lettering.
5. **Money beyond one currency.** Multi-currency wallets, FX, payouts, refunds
   and a reconciliation job against the provider's settlement report.
6. **Observability.** Structured logs with a request id, metrics on quote
   latency and match counts, and an alert on webhook signature failures.
7. **Hardening.** Per-driver rate limits, idempotency keys on `POST /trips`,
   phone OTP verification, and Postgres/MySQL parity tests (the SQL is written
   to be portable, and CI only proves SQLite so far).

Two things I know are missing rather than merely next: there is no admin surface
(zone and tariff changes are seed/migration work today), and drivers cannot see
a trip before accepting it beyond the fare and the pickup distance.
