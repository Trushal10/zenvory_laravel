-- Zenvory schema (MySQL 8+/9.x, InnoDB)
--
-- Converted from the original SQLite schema. Notes for the next reader:
--   * Ids are application-generated strings (utils uid()), never AUTO_INCREMENT.
--     TEXT PRIMARY KEY -> VARCHAR(64).
--   * Any column that is indexed, unique, or a foreign key must be VARCHAR(n):
--     MySQL cannot index unbounded TEXT without a prefix length. Genuinely free
--     prose (address, notes, alert body, staged JSON) stays TEXT.
--   * TEXT NOT NULL DEFAULT (datetime('now')) -> DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP.
--     updated_at columns deliberately have NO "ON UPDATE CURRENT_TIMESTAMP":
--     the application writes them explicitly with helpers.now() everywhere
--     (claims.js, returns.js, jobworks.js, importer.js), so letting MySQL
--     stamp them too would overwrite values the app just set.
--   * Connections run with time_zone = '+00:00' (see connection.js), so
--     CURRENT_TIMESTAMP is UTC and matches helpers.now(), exactly as
--     SQLite's datetime('now') did.
--   * Money -> DECIMAL(12,2), ratios/percentages -> DOUBLE, 0/1 flags -> TINYINT(1).
--   * Indexes are declared INSIDE each CREATE TABLE: MySQL has no
--     "CREATE INDEX IF NOT EXISTS", so inline keys keep the whole file
--     re-runnable under CREATE TABLE IF NOT EXISTS.
--   * Child tables are declared after their parents (MySQL errno 150).

CREATE TABLE IF NOT EXISTS workspaces (
  id            VARCHAR(64) PRIMARY KEY,
  name          VARCHAR(191) NOT NULL,
  legal_name    VARCHAR(191),
  gstin         VARCHAR(32),
  address       TEXT,
  city          VARCHAR(96),
  state         VARCHAR(96),
  plan          VARCHAR(32) NOT NULL DEFAULT 'free',       -- free | growth | scale | enterprise
  sku_limit     INT NOT NULL DEFAULT 30,
  currency      VARCHAR(8) NOT NULL DEFAULT 'INR',
  -- business setup wizard (mandatory after registration, enforced server-side)
  setup_completed TINYINT(1) NOT NULL DEFAULT 0,           -- 0 => every module route answers 403 SETUP_REQUIRED
  setup_step      INT NOT NULL DEFAULT 0,                  -- furthest wizard step reached, so a refresh resumes
  completed_at    DATETIME,                                -- when setup was finished
  marketplaces    VARCHAR(255),                            -- comma-separated slugs: "meesho,flipkart,amazon"
  -- operational thresholds (settings)
  est_fee_rate        DOUBLE NOT NULL DEFAULT 0.22,        -- fee estimate used until the payment report lands
  low_stock_default   INT NOT NULL DEFAULT 10,
  return_window_days  INT NOT NULL DEFAULT 14,             -- days until an in-transit return is overdue
  claim_window_days   INT NOT NULL DEFAULT 7,              -- days to file a claim after issue detected
  settle_wait_days    INT NOT NULL DEFAULT 15,             -- delivered w/o settlement => alert
  cover_days_target   INT NOT NULL DEFAULT 14,             -- restock suggestions aim for this cover
  created_at    DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS users (
  id            VARCHAR(64) PRIMARY KEY,
  workspace_id  VARCHAR(64) NOT NULL,
  name          VARCHAR(191) NOT NULL,
  email         VARCHAR(191) NOT NULL,
  phone         VARCHAR(32),
  password_hash VARCHAR(255),                              -- bcrypt hash (60 chars)
  role          VARCHAR(32) NOT NULL DEFAULT 'owner',      -- owner | admin | manager | staff | viewer
  status        VARCHAR(32) NOT NULL DEFAULT 'active',     -- active | invited | disabled
  -- utf8mb4_bin: secrets must compare exactly. Under the table's _unicode_ci
  -- default `WHERE invite_token = ?` was case-insensitive, which turns a
  -- 12-char base64url token from ~72 bits into ~63 and lets a case-mutated
  -- copy authenticate. SQLite compared TEXT with BINARY, so this restores the
  -- original semantics rather than inventing new ones.
  invite_token  VARCHAR(64) COLLATE utf8mb4_bin,
  reset_token   VARCHAR(64) COLLATE utf8mb4_bin,
  reset_expires DATE,
  last_login    DATETIME,
  created_at    DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uq_users_email (email),
  KEY idx_users_ws (workspace_id),
  CONSTRAINT fk_users_ws FOREIGN KEY (workspace_id) REFERENCES workspaces(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS products (
  id             VARCHAR(64) PRIMARY KEY,
  workspace_id   VARCHAR(64) NOT NULL,
  -- utf8mb4_bin on sku: a SKU is an identity, not prose. The table default
  -- utf8mb4_unicode_ci is case- AND accent-insensitive, so 'CaseTest-1' and
  -- 'casetest-1' — two distinct products under SQLite's BINARY comparison —
  -- collided on uq_products_ws_sku, made POST /products answer a spurious 409,
  -- and made importer.js ensureProduct() resolve an order line to the wrong
  -- product (wrong cost_price/packaging_cost => wrong COGS and profit).
  -- The `q` search filters ask for _unicode_ci explicitly where they need it.
  sku            VARCHAR(128) COLLATE utf8mb4_bin NOT NULL,
  -- 512, not 255: marketplace product titles routinely run past 255 chars and
  -- STRICT_TRANS_TABLES turns that into ER_DATA_TOO_LONG (1406) mid-import.
  -- Not indexed, so the extra width costs nothing. importer.js clamps to this.
  name           VARCHAR(512) NOT NULL,
  category       VARCHAR(191),
  cost_price     DECIMAL(12,2) NOT NULL DEFAULT 0,         -- per unit COGS
  packaging_cost DECIMAL(12,2) NOT NULL DEFAULT 0,         -- per unit
  gst_rate       DOUBLE NOT NULL DEFAULT 5,                -- percentage, not money
  barcode        VARCHAR(64),
  batch_no       VARCHAR(64),
  image_url      VARCHAR(1024),
  stock_qty      INT NOT NULL DEFAULT 0,
  reorder_point  INT,                                      -- null => workspace default
  status         VARCHAR(32) NOT NULL DEFAULT 'active',    -- active | archived
  auto_created   TINYINT(1) NOT NULL DEFAULT 0,            -- created during import
  created_at     DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uq_products_ws_sku (workspace_id, sku),
  KEY idx_products_ws (workspace_id),
  CONSTRAINT fk_products_ws FOREIGN KEY (workspace_id) REFERENCES workspaces(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS stock_movements (
  id           VARCHAR(64) PRIMARY KEY,
  -- seq replaces SQLite's implicit rowid. created_at is only second-resolution,
  -- and the ledger regularly writes several movements inside one second (a
  -- return restock and a manual adjustment, say). SQLite resolved those ties by
  -- rowid, so "ORDER BY created_at DESC" always returned the newest write
  -- first; InnoDB would otherwise resolve them by the PRIMARY KEY, which is a
  -- random uid() string, making the movement history order arbitrary between
  -- runs. Ordering by (created_at, seq) restores the old, stable behaviour.
  -- It is deliberately NOT selected by the API: the movements payload keeps
  -- exactly the columns it had (see routes/products.js).
  seq          BIGINT NOT NULL AUTO_INCREMENT,
  workspace_id VARCHAR(64) NOT NULL,
  product_id   VARCHAR(64) NOT NULL,
  type         VARCHAR(32) NOT NULL,  -- opening | sale | sale_reversal | return_in | adjust | jobwork_out | jobwork_in
  qty          INT NOT NULL,                               -- signed
  ref          VARCHAR(128),                               -- sub_order_id / jobwork id / note ref
  note         TEXT,
  created_by   VARCHAR(64),                                -- users.id, joined but intentionally not an FK
  created_at   DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uq_moves_seq (seq),                           -- AUTO_INCREMENT must lead some key
  KEY idx_moves_product (product_id, created_at),
  KEY idx_moves_ws (workspace_id),                         -- added: MySQL wants an index on every FK column
  CONSTRAINT fk_moves_ws FOREIGN KEY (workspace_id) REFERENCES workspaces(id) ON DELETE CASCADE,
  CONSTRAINT fk_moves_product FOREIGN KEY (product_id) REFERENCES products(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS uploads (
  id            VARCHAR(64) PRIMARY KEY,
  workspace_id  VARCHAR(64) NOT NULL,
  kind          VARCHAR(32) NOT NULL,                      -- orders | payments | returns
  filename      VARCHAR(255) NOT NULL,
  status        VARCHAR(32) NOT NULL DEFAULT 'parsed',     -- parsed | committed | failed
  mapping_json  TEXT,
  staged_json   LONGTEXT,                                  -- normalized rows awaiting commit; a 15 MB
                                                           -- upload blows past TEXT's 64 KB ceiling
  rows_total    INT NOT NULL DEFAULT 0,
  rows_imported INT NOT NULL DEFAULT 0,
  rows_updated  INT NOT NULL DEFAULT 0,
  rows_failed   INT NOT NULL DEFAULT 0,
  errors_json   MEDIUMTEXT,                                -- one entry per bad row; can also exceed 64 KB
  uploaded_by   VARCHAR(64),                               -- users.id, joined but intentionally not an FK
  created_at    DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  committed_at  DATETIME,
  KEY idx_uploads_ws (workspace_id, created_at),
  CONSTRAINT fk_uploads_ws FOREIGN KEY (workspace_id) REFERENCES workspaces(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS orders (
  id             VARCHAR(64) PRIMARY KEY,
  workspace_id   VARCHAR(64) NOT NULL,
  marketplace    VARCHAR(32) NOT NULL DEFAULT 'meesho',
  -- utf8mb4_bin on the two identity columns, as on products.sku: they key
  -- uq_orders_ws_sub_sku and every settlement/return match, and SQLite compared
  -- them case-sensitively.
  sub_order_id   VARCHAR(128) COLLATE utf8mb4_bin NOT NULL,
  order_date     DATE,
  sku            VARCHAR(128) COLLATE utf8mb4_bin NOT NULL,
  product_id     VARCHAR(64),
  -- TEXT, not VARCHAR(255): free CSV text with no index on it. Bounding it made
  -- one overlong Meesho-style title abort the whole import transaction.
  product_name   TEXT,
  qty            INT NOT NULL DEFAULT 1,
  size           VARCHAR(64),
  state          VARCHAR(64),
  status         VARCHAR(32) NOT NULL DEFAULT 'shipped',   -- shipped | delivered | cancelled | return | rto | exchange
  selling_price  DECIMAL(12,2),                            -- listed price per line (gross)
  -- settlement (merged from payment reports)
  payment_status     VARCHAR(32) NOT NULL DEFAULT 'pending', -- pending | settled
  settlement_amount  DECIMAL(12,2),                        -- may be negative on returns/RTO
  settlement_date    DATE,
  fees_total         DECIMAL(12,2),
  stock_applied  TINYINT(1) NOT NULL DEFAULT 0,
  upload_id      VARCHAR(64),
  created_at     DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at     DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uq_orders_ws_sub_sku (workspace_id, sub_order_id, sku),
  KEY idx_orders_ws_date (workspace_id, order_date),
  KEY idx_orders_sub (workspace_id, sub_order_id),
  KEY idx_orders_sku (workspace_id, sku),
  KEY idx_orders_product (product_id),                     -- added: FK column needs an index
  CONSTRAINT fk_orders_ws FOREIGN KEY (workspace_id) REFERENCES workspaces(id) ON DELETE CASCADE,
  CONSTRAINT fk_orders_product FOREIGN KEY (product_id) REFERENCES products(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS returns (
  id             VARCHAR(64) PRIMARY KEY,
  workspace_id   VARCHAR(64) NOT NULL,
  order_id       VARCHAR(64),
  sub_order_id   VARCHAR(128) COLLATE utf8mb4_bin NOT NULL,   -- identity: binary, as in orders
  sku            VARCHAR(128) COLLATE utf8mb4_bin,
  qty            INT NOT NULL DEFAULT 1,
  return_type    VARCHAR(32) NOT NULL DEFAULT 'customer',  -- customer | rto | courier
  -- TEXT, not VARCHAR(255): the returns dictionary maps free-text
  -- 'detailedreason'/'subreason' cells here; not indexed, so width is free.
  reason         TEXT,
  awb            VARCHAR(64),
  initiated_date DATE,
  expected_date  DATE,
  received_date  DATE,
  condition_ok   TINYINT(1),                               -- 1 good | 0 damaged/wrong
  restocked      TINYINT(1) NOT NULL DEFAULT 0,
  status         VARCHAR(32) NOT NULL DEFAULT 'in_transit',-- in_transit | received | missing | disputed | resolved
  matched        TINYINT(1) NOT NULL DEFAULT 0,            -- matched to an order line
  claim_id       VARCHAR(64),                              -- claims.id; no FK (claims is declared later
                                                           -- and the link is cleared by hand on delete)
  upload_id      VARCHAR(64),
  created_at     DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at     DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uq_returns_ws_sub_type (workspace_id, sub_order_id, return_type),
  KEY idx_returns_ws (workspace_id, status),
  KEY idx_returns_order (order_id),                        -- added: FK column needs an index
  CONSTRAINT fk_returns_ws FOREIGN KEY (workspace_id) REFERENCES workspaces(id) ON DELETE CASCADE,
  CONSTRAINT fk_returns_order FOREIGN KEY (order_id) REFERENCES orders(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS claims (
  id             VARCHAR(64) PRIMARY KEY,
  workspace_id   VARCHAR(64) NOT NULL,
  order_id       VARCHAR(64),
  return_id      VARCHAR(64),
  sub_order_id   VARCHAR(128),
  type           VARCHAR(32) NOT NULL,                     -- missing_return | damaged | wrong_item | lost_in_transit | payment_mismatch | other
  amount         DECIMAL(12,2) NOT NULL DEFAULT 0,
  recovered      DECIMAL(12,2),
  status         VARCHAR(32) NOT NULL DEFAULT 'draft',     -- draft | filed | approved | rejected | paid
  deadline       DATE,
  filed_at       DATETIME,
  resolved_at    DATETIME,
  ticket_ref     VARCHAR(64),
  notes          TEXT,
  created_by     VARCHAR(64),                              -- users.id, intentionally not an FK
  created_at     DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at     DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY idx_claims_ws (workspace_id, status),
  KEY idx_claims_order (order_id),                         -- added: FK column needs an index
  KEY idx_claims_return (return_id),                       -- added: FK column needs an index
  CONSTRAINT fk_claims_ws FOREIGN KEY (workspace_id) REFERENCES workspaces(id) ON DELETE CASCADE,
  CONSTRAINT fk_claims_order FOREIGN KEY (order_id) REFERENCES orders(id) ON DELETE SET NULL,
  CONSTRAINT fk_claims_return FOREIGN KEY (return_id) REFERENCES returns(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS jobworks (
  id            VARCHAR(64) PRIMARY KEY,
  workspace_id  VARCHAR(64) NOT NULL,
  vendor        VARCHAR(191) NOT NULL,
  work_type     VARCHAR(128),                              -- stitching | printing | packing | other (free text)
  product_id    VARCHAR(64),
  qty_sent      INT NOT NULL DEFAULT 0,
  qty_received  INT NOT NULL DEFAULT 0,
  rate          DECIMAL(12,2) NOT NULL DEFAULT 0,          -- per unit job cost
  due_date      DATE,
  status        VARCHAR(32) NOT NULL DEFAULT 'open',       -- open | partial | completed | cancelled
  notes         TEXT,
  created_by    VARCHAR(64),                               -- users.id, intentionally not an FK
  created_at    DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at    DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY idx_jobworks_ws (workspace_id, status),
  KEY idx_jobworks_product (product_id),                   -- added: FK column needs an index
  CONSTRAINT fk_jobworks_ws FOREIGN KEY (workspace_id) REFERENCES workspaces(id) ON DELETE CASCADE,
  CONSTRAINT fk_jobworks_product FOREIGN KEY (product_id) REFERENCES products(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- NOTE: `read` is a RESERVED WORD in MySQL. The column keeps its name so the
-- JSON responses are unchanged, but every reference to it - here and in
-- services/alerts.js, routes/alerts.js and routes/dashboard.js - must be
-- backticked or the query is a syntax error.
CREATE TABLE IF NOT EXISTS alerts (
  id            VARCHAR(64) PRIMARY KEY,
  workspace_id  VARCHAR(64) NOT NULL,
  type          VARCHAR(32) NOT NULL,   -- low_stock | loss_sku | missing_return | settlement_pending | claim_window | orphan_settlement | import_done | plan_limit
  severity      VARCHAR(32) NOT NULL DEFAULT 'info',       -- info | warn | critical
  title         VARCHAR(255) NOT NULL,
  body          TEXT,
  entity_kind   VARCHAR(32),                               -- product | order | return | claim | upload
  entity_id     VARCHAR(128),                              -- usually an id, but loss_sku alerts store a SKU
  -- utf8mb4_bin: dedupe keys embed ids and SKUs, which are case-significant.
  -- Under _unicode_ci two case-variant SKUs share one key and the second,
  -- genuinely distinct alert is silently swallowed as a dedupe hit.
  dedupe_key    VARCHAR(191) COLLATE utf8mb4_bin,
  `read`        TINYINT(1) NOT NULL DEFAULT 0,
  created_at    DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uq_alerts_ws_dedupe (workspace_id, dedupe_key),
  KEY idx_alerts_ws (workspace_id, `read`, created_at),
  CONSTRAINT fk_alerts_ws FOREIGN KEY (workspace_id) REFERENCES workspaces(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
