# Zenvory — Functional Specification

**Post-sale operations for Indian marketplace sellers.** Zenvory ingests the CSV/Excel reports that marketplaces like Meesho give sellers (orders, payments, returns), reconciles them into one ledger, and turns the gaps into money: missing returns become claims, unsettled payments become alerts, and every order gets an honest profit number after fees, product cost, and packaging.

Target user: small textile/apparel sellers (1–15 people) in hubs like Surat, Jaipur, and Tiruppur who currently run this on WhatsApp forwards and a paper register.

---

## 1. Architecture

| Layer | Choice | Notes |
|---|---|---|
| API | PHP 8.3+, Laravel 13 | REST under `/api/v1`, JSON everywhere |
| DB | MySQL 8+ via PDO/Eloquent | Schema applied from `database/schema/zenvory.sql`; connection pinned to UTC |
| Auth | JWT (7-day, HS256) + bcrypt | `Authorization: Bearer <token>`; see `app/Support/Jwt.php` |
| Files | Laravel uploads + PhpSpreadsheet | Accepts `.csv`, `.xlsx`, `.xls` up to 15 MB |
| Client | Vue 3 (Composition API) + Vite + Tailwind | Vue Router 4, motion-v, lucide icons |
| Client/API glue | Same origin — Laravel serves the SPA | Client uses relative URLs only |

Both halves ship from one Laravel app: `routes/api.php` carries the API, and
`routes/web.php` hands every other URL to the Vue router.

Multi-tenancy: every row carries `workspace_id`; every query is scoped by the JWT's workspace. There is no cross-workspace read path.

---

## 2. Roles & permissions

Enforced server-side in `config/zenvory.php` (`permissions`), mirrored client-side for UI gating (hidden buttons, disabled forms). The API is the source of truth — a forged client still gets `403`.

| Permission | owner | admin | manager | staff | viewer |
|---|---|---|---|---|---|
| view | ✓ | ✓ | ✓ | ✓ | ✓ |
| import_data | ✓ | ✓ | ✓ | — | — |
| manage_products | ✓ | ✓ | ✓ | — | — |
| adjust_stock | ✓ | ✓ | ✓ | ✓ | — |
| manage_orders | ✓ | ✓ | ✓ | — | — |
| manage_returns | ✓ | ✓ | ✓ | ✓ | — |
| manage_claims | ✓ | ✓ | ✓ | ✓ | — |
| manage_jobworks | ✓ | ✓ | ✓ | — | — |
| export_reports | ✓ | ✓ | ✓ | — | — |
| manage_team | ✓ | ✓ | — | — | — |
| manage_settings | ✓ | ✓ | — | — | — |
| manage_billing | ✓ | — | — | — | — |

Extra rules: only the **owner** can grant `admin`; the owner can't be edited, disabled, or removed.

## 3. Auth & workspace lifecycle

- **Register** creates a workspace (Free plan) + owner account in one step.
- **Login** returns `{ token, user (with permissions[]), workspace }`.
- **Invites**: admins create invited users; the server returns an invite link (`/accept-invite?token=…`). The invitee sets a password and gets a session. (No email sending in this build — the link is surfaced in the UI.)
- **Forgot/reset**: `POST /auth/forgot` always answers 200 (no account enumeration) and, in this demo build, returns the reset link directly; `POST /auth/reset` consumes the one-hour token.
- **Profile**: name/phone edits and password change (requires current password).
- Disabled users fail auth with 403 at middleware level.

## 4. Plans (mock billing)

| Plan | ₹/mo | SKU limit | Seats |
|---|---|---|---|
| Free | 0 | 30 | 2 |
| Growth | 499 | 500 | 5 |
| Scale | 999 | 5,000 | 15 |
| Enterprise | 2,499 | 100,000 | 100 |

Limits are enforced on: product creation, auto-creation of SKUs during import (order still imports, unlinked; an alert is raised), team invites, and downgrades (blocked if current SKU count exceeds the target plan). Switching plans is owner-only and instant — no payment gateway in this build.

## 5. Import Center (the front door)

Three report kinds: **orders**, **payments**, **returns**. The pipeline is *stage → preview → commit*:

1. **Stage** (`POST /uploads`): file parsed (CSV or Excel); headers auto-mapped with a fuzzy dictionary of real marketplace column names (e.g. `Sub Order No`, `supplier_price`, `Final Settlement Amount`, `Courier Return AWB`). Missing required columns → 422 with the headers found. Row-level validation collects line-numbered errors (bad dates, missing SKU, non-numeric amounts) without failing the file.
2. **Preview**: the client shows the column mapping, first 8 normalized rows, and skipped-row reasons. Nothing has touched the ledger yet.
3. **Commit** (`POST /uploads/:id/commit`), one transaction:
   - **Orders**: upsert by `sub_order_id`. Ships deduct stock via movements exactly once per order.

     **SKU resolution** (`ImporterService::ensureProduct`) runs in four steps, and the order is load-bearing:

     1. Exact match on `products.sku` — the seller's own SKU is the direct answer.
     2. A correspondence the seller has already **declared**: an accepted row in `sku_mappings` (status `mapped`), else a linked `catalog_variants.sku`. A mapping outranks a variant, because it is a decision made about order lines rather than a fact recorded about a listing. The same SKU linked to two *different* products across two catalogs is ambiguous and resolves to neither.
     3. Auto-create, flagged `auto_created` with zero cost, within the plan cap.
     4. `NULL` at the cap — the order still imports, unlinked, and a plan-limit alert is raised.

     Step 2 is what makes Mapping and Catalogs hold. Without it, accepting a mapping back-filled history but the next import of the same marketplace SKU auto-created a second zero-cost product beside the one it had just been mapped to, and a linked catalog variant did nothing at all.
   - **Payments**: matched by `sub_order_id`; sets settlement amount/date, flips `payment_status` to `settled`. Unmatched rows are counted and flagged (orphan settlements).
   - **Returns**: upsert by `sub_order_id`+AWB; links to the order when found and flips its status to `return`/`rto`.
   - Reconciliation runs automatically after commit; the response includes what it flagged.

Upload history stores mapping + errors per file for audit.

## 6. Orders

List with filters (status, payment, SKU, date range, text search), sortable columns, status counts for the filter pills, CSV export. Detail view stitches the full trail: shipment info, settlement, all linked returns, all linked claims, and the per-order economics block.

**Statuses**: `shipped, delivered, cancelled, return, rto, exchange`. **Payment**: `pending, settled`.

## 7. Profit engine

Per-order economics (`app/Services/PnlService.php`):

- `gross = selling_price × qty`
- **Settled orders**: `fees = gross − settlement_amount` (marketplace fees inferred from the actual payout).
- **Unsettled orders**: profit is **estimated** using the workspace commission rate; flagged `estimated: true` and surfaced with an "est" marker everywhere.
- `cancelled` → all zeroes. `return` → COGS comes back if the return was restocked in good condition, but packaging and fees stay lost. `rto` → COGS back on restock; RTO handling fee applies.
- Paid claims add `recovered` back to the order's profit.
- `profit = settlement (or est.) − cogs − packaging + recovered`

Aggregations: **summary** (period totals + return rate + estimated-order count), **by SKU** (with per-SKU return rate and margin %), **by day** (chart series). All respect `from/to/sku` filters. Two CSV exports: per-order and per-SKU.

## 8. Returns & RTO

Lifecycle: `in_transit → received | missing`, plus `disputed` and `resolved` (set when a linked claim is paid). Fields: type (customer/rto/courier), reason, AWB, initiated/expected/received dates, condition flag, restocked flag.

Actions:
- **Receive**: mark received with two checkboxes — *good condition* and *restock*. Restocking writes a `return_in` stock movement.
- **Dispute**: wrong/damaged item came back.
- **Claim**: one click drafts a claim pre-filled from the order value and the workspace claim window; the return is linked so a paid claim resolves it.

**Patterns** panel: SKUs with the highest return rates over the last 60 days (≥3 orders), with the distinct reasons — the "stop selling the XL in that print" insight.

Overdue detection: an in-transit return past `expected_date + return_window_days` is flipped to `missing` by reconciliation and raises a critical alert.

## 9. Claims (recovery pipeline)

Types: missing return, damaged, wrong item back, lost in transit, payment mismatch, other.
Pipeline enforced server-side: `draft → filed → approved/rejected`, `approved → paid`. Timestamps captured per transition. `paid` records the recovered amount (defaults to claim amount), feeds the profit engine, and resolves the linked return. Drafts are deletable; nothing else is. List shows at-stake vs recovered totals, deadline badges, and CSV export. Claims can be created from a return or manually (optionally linked by sub-order ID).

## 10. Inventory

SKU master: name, category, cost price, packaging cost, GST rate, barcode, batch, image URL, per-SKU reorder point (falls back to the workspace default), status (active/archived). Stock is **never edited directly** — every change is a `stock_movements` row: `opening, adjust, order_out, return_in, jobwork_out, jobwork_in`, each with ref/note/user. Product detail shows the movement ledger.

Extras: low/out-of-stock filters, `sold_30d` velocity column, SKU-cap usage meter, archived toggle, CSV export, and **restock suggestions** (`GET /products/restock-suggestions`): for active SKUs with recent sales, suggests quantities to reach the workspace `cover_days_target` given 30-day velocity.

## 11. Job works (vendor-out work)

Model for stitching/dyeing/embroidery sent outside: vendor, work type, optional linked SKU, qty sent, rate/piece, due date. Sending can deduct stock (`jobwork_out`); receiving logs partial quantities, adds stock back (`jobwork_in`), and auto-moves status `open → partial → completed`. Jobs can be cancelled. Job cost = rate × received. CSV export.

## 12. Reconciliation & alerts

`app/Services/ReconcileService.php` runs after every commit and on demand (`POST /alerts/scan`). Checks, each with dedupe keys so alerts don't repeat:

1. **Missing returns** — expected but not received within the window → flips status, critical alert.
2. **Settlement pending** — delivered `settle_wait_days` ago, still unpaid → warn.
3. **Loss-making SKUs** — negative profit over the last 30 days with ≥3 orders → warn.
4. **Low stock** — at/below reorder point → info; also powers restock suggestions ("buffer").
5. **Claim windows closing** — missing returns without a claim as the deadline nears → warn.

Plus event alerts: import completed, orphan settlements, SKU cap hit. The bell in the top bar polls the unread count; the Alerts page filters by severity/unread, marks read (one or all), and deep-links each alert type to the right filtered screen.

## 13. Reports

`GET /reports` returns a catalog of the 7 CSV exports (orders, P&L per order, P&L per SKU, returns, claims, inventory, job works) with their filter params; the Reports page renders parameter inputs per export and downloads with auth. All exports are also reachable from their home pages.

## 14. Settings

- **Profile**: name, phone, password change.
- **Business**: workspace name, legal name, GSTIN, address.
- **Thresholds**: low-stock default, return window, claim window, settlement wait, cover-days target — the dials behind reconciliation.
- **Plan**: current usage + plan cards (mock switch, owner-only).

## 15. API summary

All under `/api/v1`, JWT required except auth.

```
POST   /auth/register | /auth/login | /auth/accept-invite | /auth/forgot | /auth/reset
GET    /auth/me            PATCH /auth/me

POST   /uploads            POST /uploads/:id/commit
GET    /uploads            GET  /uploads/:id

GET    /dashboard

GET    /orders             GET /orders/:id           GET /orders/export

GET    /returns            GET /returns/patterns     GET /returns/export
POST   /returns/:id/receive | /returns/:id/dispute | /returns/:id/claim

GET    /claims             POST /claims              GET /claims/export
PATCH  /claims/:id         DELETE /claims/:id

GET    /products           POST /products            GET /products/export
GET    /products/restock-suggestions
GET    /products/:id       PATCH /products/:id       DELETE /products/:id (archive)
POST   /products/:id/adjust

GET    /jobworks           POST /jobworks            GET /jobworks/export
POST   /jobworks/:id/receive                         PATCH /jobworks/:id

GET    /pnl/summary | /pnl/by-sku | /pnl/by-day
GET    /pnl/export | /pnl/by-sku/export

GET    /alerts             POST /alerts/read         POST /alerts/scan

GET    /reports

GET    /workspace          PATCH /workspace          POST /workspace/plan
GET    /workspace/team     POST /workspace/team/invite
PATCH  /workspace/team/:id DELETE /workspace/team/:id
```

List endpoints share conventions: `page, limit, sort, dir, q` + module filters; responses are `{ items, total, page, limit, ... }` with `statusCounts` where pills need them. Errors are `{ error, details? }` with proper status codes (401/403/404/409/422).

## 16. Error handling & validation

- Central `ApiError` + async wrapper; unknown errors → 500 without leaking internals.
- State machines enforced with 409s (claim flow, return receive, jobwork receive caps, stock floor at zero).
- Imports never partially fail silently: bad rows are itemized by line number; commits are transactional.
- Client: every mutation is awaited with busy states; failures surface as toasts with the server's message; 401 anywhere clears the session.

## 17. Seed data & demo accounts

`php artisan db:seed` builds **Meera Textiles** (Surat): 24 SKUs across sarees/kurtis/nightwear/kids, ~900 orders over 90 days with realistic status mix, partial settlements (recent orders left pending), returns in every lifecycle state incl. overdue ones, claims across the whole pipeline, job works (open/partial/completed), stock movements, and pre-raised alerts.

Logins (password `demo1234` for all): `demo@zenvory.app` (owner), `asha@` (admin), `ravi@` (manager), `kiran@` (staff), `audit@` (viewer) — all `@zenvory.app`.

Sample importable files in `/samples`: `orders_sample.csv`, `payments_sample.csv`, `returns_sample.csv` (Meesho-style headers) — upload them in the Import Center to watch the pipeline, reconciliation, and alerts fire live.

## 18. Known scope cuts (deliberate)

Email delivery (invite/reset links surfaced in-UI instead), real payment gateway (plan switch is instant), marketplace API pulls (file-first is the honest workflow for these sellers today), multi-warehouse, and GST filing outputs. The data model leaves room for all of these.
