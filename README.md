# Zenvory

**Post-sale operations for Indian marketplace sellers.** Import the reports your marketplace already gives you (orders, payments, returns), and Zenvory reconciles them into one ledger: real per-order profit after fees and product cost, returns tracked to your doorstep, missing ones turned into claims, stock that stays true, and alerts when money is leaking.

**Laravel 13 + Vue 3** (Composition API), MySQL, JWT auth with five roles, and a seeded workspace so it's alive the moment it boots.

> This is the Laravel + Vue build of Zenvory, ported from an Express + React one. Only the stack changed: the design, the screens, the API, the database and every workflow are the same. See [Porting notes](#porting-notes) for where the seams are.

---

## Quickstart

Requires PHP 8.3+, Composer, MySQL 8+, Node 20.19+/22.12+.

```bash
composer install
npm install

cp .env.example .env          # then set DB_* and JWT_SECRET
php artisan key:generate

php artisan migrate           # creates the schema (safe on an existing database)
php artisan db:seed           # builds the demo workspace with 90 days of data

npm run build                 # or: npm run dev
php artisan serve             # http://127.0.0.1:8000
```

Under Laragon the project is served at `http://zenvory.test` with no extra steps.

Sign in at `/login`:

| Account | Role | What it demonstrates |
|---|---|---|
| `demo@zenvory.app` | Owner | Everything, incl. plan switching |
| `asha@zenvory.app` | Admin | Everything but billing |
| `ravi@zenvory.app` | Manager | Ops: imports, catalogue, exports |
| `kiran@zenvory.app` | Staff | Receive returns, adjust stock, work claims |
| `audit@zenvory.app` | Viewer | Read-only everywhere |

Password for all: `demo1234`

## A five-minute tour

1. **Dashboard** — the Leak Meter shows where the last 30 days' gross went (fees, product cost, packaging) and what claims pulled back. Action queue links straight to the work.
2. **Import Center** — upload `samples/orders_sample.csv` (then payments, then returns). Watch the column auto-mapping, the staged preview with per-line errors, then commit. Reconciliation runs and the alert bell lights up.
3. **Orders** — click any row: the drawer stitches shipment, settlement, returns, claims, and the profit math for that one order. "est" marks orders whose payout hasn't landed yet.
4. **Returns** — the `missing` tab is money on the table. Hit **Claim** on one: a draft claim appears pre-filled with the order value and your claim-window deadline.
5. **Claims** — move it `draft → filed → approved → paid`, log the recovered amount, and the linked return resolves while the order's profit updates.
6. **P&L** — by day, by SKU, honest margins. Sort by return % to find the SKU that's quietly bleeding.
7. **Inventory** — stock is a ledger, not a number: open a product to see every movement with who and why.
8. **Settings → Plan** (as owner) — drop to Free and try adding a 31st SKU to feel the guardrails.

There is also a public marketing site at `/`, and a browser-only shipping label cropper at `/tools/shipping-label-cropper` that never uploads a file.

## Project structure

```
zenvory/
├── app/
│   ├── Exceptions/ApiError.php        # { error, details?, code?, errors? } — the client branches on `code`
│   ├── Http/
│   │   ├── Controllers/Api/           # auth, workspace, products, uploads, orders, returns,
│   │   │                              # claims, pnl, jobworks, alerts, reports, dashboard
│   │   ├── Middleware/                # AuthRequired (JWT), RequirePerm, RequireSetup
│   │   └── Requests/                  # form requests that answer in the API's own error shape
│   ├── Models/                        # Eloquent: string keys, no timestamps — see ZenvoryModel
│   ├── Services/                      # Importer, Pnl, Stock, Alert, Reconcile, SetupValidator
│   └── Support/                       # Helpers (uid/now/CSV), Jwt (HS256), Num (decimal casting)
├── config/zenvory.php                 # plans, marketplaces, role → permission matrix
├── database/
│   ├── schema/zenvory.sql             # the schema, applied verbatim
│   ├── migrations/                    # applies the schema + the additive column passes
│   └── seeders/ZenvorySeeder.php      # Meera Textiles: 24 SKUs, ~900 orders, returns, claims
├── resources/
│   ├── css/styles.css                 # design tokens + component layer (unchanged from the original)
│   └── js/
│       ├── components/                # Layout, DataTable, LeakMeter, ui kit, charts
│       ├── composables/ · stores/     # useTheme, useEsc · auth, toasts
│       ├── lib/                       # api client, formatters, status metadata, chart maths
│       ├── pages/                     # the 13 product screens
│       ├── marketing/                 # the public site + the label cropper tool
│       └── router/                    # every URL the React Router owned
├── routes/api.php · routes/web.php    # /api/v1/* · the SPA catch-all
├── samples/                           # Meesho-style CSVs to import
└── tests/smoke.php                    # 46 end-to-end API tests
```

## Verification

```bash
php tests/smoke.php     # 46 passed, 0 failed
npm run build           # production build
```

The smoke suite drops and rebuilds its own `zenvory_test` database, seeds it, boots the app and walks the whole product: register → import all three report kinds → per-order economics (settled, estimated, RTO, restocked-return cases asserted to the rupee) → return receive/claim → claim pipeline incl. illegal-transition 409s → stock floor rules → jobwork over-receive rejection → plan caps → role gating (staff blocked from imports, viewer read-only) → invite acceptance → thresholds.

## Configuration

`.env`:

```
DB_HOST=127.0.0.1
DB_PORT=3306
DB_DATABASE=zenvory
DB_USERNAME=root
DB_PASSWORD=

JWT_SECRET=change-me-in-production
JWT_EXPIRY=7d
```

Sessions, cache and the queue are deliberately file/sync: the `zenvory` database holds the seller's ledger, and Laravel's own sessions/cache/jobs tables were never part of that schema.

## Porting notes

The API is unchanged — same paths, same verbs, same status codes, same JSON — so the two builds are interchangeable against one database.

Things worth knowing if you go looking:

- **Auth is a JWT, not a session.** `Support\Jwt` mints the same HS256 token the Express build did (`{sub, ws, role, iat, exp}`, 7 days), and `AuthRequired` resolves it. Passwords stay in `users.password_hash` as bcrypt; PHP and bcryptjs read each other's hashes, so a token or a password from before the cutover still works.
- **The schema is applied verbatim** from `database/schema/zenvory.sql` rather than rebuilt with the fluent builder, because it encodes per-column `utf8mb4_bin` collations, a non-primary `AUTO_INCREMENT` column and a `read` column name that the builder cannot express. The migration is one-way by design — see the note in it.
- **The database connection carries four load-bearing options** (UTC, `ATTR_EMULATE_PREPARES => false`, `MYSQL_ATTR_FOUND_ROWS`, strict mode). They reproduce the mysql2 settings the ledger's arithmetic depended on; `config/database.php` explains each.
- **`Support\Num` casts DECIMAL columns to numbers**, because mysqlnd hands them back as strings and the client does arithmetic on them.
- **Recharts had no Vue port.** The two charts are redrawn in `components/charts/`, with `lib/chart.js` carrying ports of the two algorithms that decide what they look like: `recharts-scale`'s nice-tick generator and d3-shape's `curveMonotoneX`. Axis label placement follows Recharts down to how it measures its labels — the comments say why that differs from the size they are drawn at.
- **Vue keeps whitespace where JSX dropped it.** Where a figure sits flush against a badge or a separator, the markup is written flush too; those spots carry a comment so nobody "tidies" a space back in.
- The public marketing pages and the label cropper's engine (`marketing/lib/labels/*`) were framework-agnostic already and moved across unchanged.

## Deliberate scope cuts

No email sending (invite/reset links are shown in the UI), mock billing (plan switches are instant), no marketplace API pulls (file import is the real workflow for these sellers today). The schema leaves room for all three.
