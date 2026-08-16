-- ---------------------------------------------------------------------------
-- Zenvory module tables
-- ---------------------------------------------------------------------------
--
-- The six modules added after the initial port: tasks, bank payouts, catalogs
-- (+ variants), SKU mapping and the AI manager's threads. Seller insights adds
-- no tables of its own — it reads orders, returns and products.
--
-- Written as a second schema file rather than folded into zenvory.sql so the
-- original stays a byte-for-byte record of what the Express build shipped.
-- Every statement is CREATE TABLE IF NOT EXISTS, so applying this to a database
-- that already has the tables is a no-op and the seeded workspace survives.
--
-- The conventions here are the ones zenvory.sql established and the application
-- depends on:
--
--   * VARCHAR(64) application-generated ids from Helpers::uid(), never
--     AUTO_INCREMENT.
--   * COLLATE utf8mb4_bin on identity columns (every `sku` column below). The
--     table default utf8mb4_unicode_ci is case- AND accent-insensitive, under
--     which two case-variant SKUs collide on a unique key and a mapping
--     resolves to the wrong product.
--   * created_by / assignee_id hold users.id but are deliberately NOT foreign
--     keys, exactly as claims.created_by and jobworks.created_by are not. The
--     rows outlive the member who created them; the read queries LEFT JOIN
--     users and tolerate a NULL name.
--   * DECIMAL(12,2) for money, DATETIME defaulting to CURRENT_TIMESTAMP, and an
--     explicit updated_at the services write with Helpers::now().
-- ---------------------------------------------------------------------------

-- ---------------------------------------------------------------------------
-- tasks — the follow-ups a workspace runs on
-- ---------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS tasks (
  id              VARCHAR(64) PRIMARY KEY,
  workspace_id    VARCHAR(64) NOT NULL,
  -- 512 to match products.name: a task title is free text a seller pastes into,
  -- and STRICT_TRANS_TABLES turns an overlong one into ER_DATA_TOO_LONG (1406).
  title           VARCHAR(512) NOT NULL,
  notes           TEXT,
  assignee_id     VARCHAR(64),                             -- users.id, intentionally not an FK
  created_by      VARCHAR(64),                             -- users.id, intentionally not an FK
  priority        VARCHAR(16) NOT NULL DEFAULT 'normal',   -- low | normal | high
  status          VARCHAR(16) NOT NULL DEFAULT 'todo',     -- todo | doing | done | cancelled
  due_date        DATE,
  -- Set when the task was raised from an alert, so the same alert cannot spawn
  -- a second task; the converting endpoint looks this up before inserting.
  source_alert_id VARCHAR(64),
  completed_at    DATETIME,
  created_at      DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at      DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY idx_tasks_ws (workspace_id, status),
  KEY idx_tasks_assignee (workspace_id, assignee_id),
  KEY idx_tasks_alert (source_alert_id),
  CONSTRAINT fk_tasks_ws FOREIGN KEY (workspace_id) REFERENCES workspaces(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------------
-- bank_payouts — what actually hit the bank, matched against settlements
-- ---------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS bank_payouts (
  id             VARCHAR(64) PRIMARY KEY,
  workspace_id   VARCHAR(64) NOT NULL,
  marketplace    VARCHAR(32) NOT NULL DEFAULT 'meesho',
  amount         DECIMAL(12,2) NOT NULL DEFAULT 0,         -- the bank credit
  credited_on    DATE NOT NULL,
  -- utf8mb4_bin: a UTR is an identity the seller reconciles against, and two
  -- references differing only in case are two different credits.
  reference      VARCHAR(128) COLLATE utf8mb4_bin,
  -- unreconciled until the seller runs the match; then matched | short | over.
  -- "short" is the one that matters: the marketplace paid less than the
  -- settlements dated around this credit say it owed.
  status         VARCHAR(32) NOT NULL DEFAULT 'unreconciled',
  matched_amount DECIMAL(12,2),                            -- sum of settlements in the window
  variance       DECIMAL(12,2),                            -- amount - matched_amount
  matched_count  INT NOT NULL DEFAULT 0,
  reconciled_at  DATETIME,
  notes          TEXT,
  created_by     VARCHAR(64),                              -- users.id, intentionally not an FK
  created_at     DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at     DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY idx_payouts_ws (workspace_id, credited_on),
  KEY idx_payouts_status (workspace_id, status),
  CONSTRAINT fk_payouts_ws FOREIGN KEY (workspace_id) REFERENCES workspaces(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------------
-- catalogs — the marketplace listing, and its variants
-- ---------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS catalogs (
  id           VARCHAR(64) PRIMARY KEY,
  workspace_id VARCHAR(64) NOT NULL,
  name         VARCHAR(512) NOT NULL,
  -- The marketplace's own catalog number. utf8mb4_bin for the same reason as
  -- products.sku, and unique per workspace so one import cannot duplicate it.
  catalog_ref  VARCHAR(128) COLLATE utf8mb4_bin,
  channel_code VARCHAR(32) NOT NULL DEFAULT 'meesho',
  status       VARCHAR(32) NOT NULL DEFAULT 'active',      -- active | draft | archived
  description  TEXT,
  image_count  INT NOT NULL DEFAULT 0,
  price        DECIMAL(12,2),
  created_by   VARCHAR(64),                                -- users.id, intentionally not an FK
  created_at   DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at   DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uq_catalogs_ws_ref (workspace_id, catalog_ref),
  KEY idx_catalogs_ws (workspace_id, status),
  CONSTRAINT fk_catalogs_ws FOREIGN KEY (workspace_id) REFERENCES workspaces(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS catalog_variants (
  id           VARCHAR(64) PRIMARY KEY,
  workspace_id VARCHAR(64) NOT NULL,
  catalog_id   VARCHAR(64) NOT NULL,
  -- The SKU as the marketplace lists it. utf8mb4_bin: identity, not prose.
  sku          VARCHAR(128) COLLATE utf8mb4_bin NOT NULL,
  product_id   VARCHAR(64),                                -- linked internal SKU, null until mapped
  size         VARCHAR(64),
  colour       VARCHAR(64),
  price        DECIMAL(12,2),
  created_at   DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at   DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uq_variants_catalog_sku (catalog_id, sku),
  KEY idx_variants_ws (workspace_id),
  KEY idx_variants_product (product_id),                   -- FK column needs an index
  CONSTRAINT fk_variants_ws FOREIGN KEY (workspace_id) REFERENCES workspaces(id) ON DELETE CASCADE,
  CONSTRAINT fk_variants_catalog FOREIGN KEY (catalog_id) REFERENCES catalogs(id) ON DELETE CASCADE,
  CONSTRAINT fk_variants_product FOREIGN KEY (product_id) REFERENCES products(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------------
-- sku_mappings — marketplace SKU -> internal product, with the back-fill trail
-- ---------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS sku_mappings (
  id              VARCHAR(64) PRIMARY KEY,
  workspace_id    VARCHAR(64) NOT NULL,
  -- The mangled SKU as it arrived on an order line ('SAR_RED_M', 'kurti-yellow-l').
  -- utf8mb4_bin, and unique per workspace: the scan upserts on this pair, and
  -- under _ci two case-variant SKUs would fold into one mapping row and
  -- back-fill orders that belong to a different product.
  marketplace_sku VARCHAR(128) COLLATE utf8mb4_bin NOT NULL,
  product_id      VARCHAR(64),                             -- null until accepted
  status          VARCHAR(32) NOT NULL DEFAULT 'needs_mapping', -- needs_mapping | mapped | ignored
  seen_count      INT NOT NULL DEFAULT 0,                  -- order lines carrying this SKU
  orders_filled   INT NOT NULL DEFAULT 0,                  -- rows the accept back-filled
  last_seen       DATETIME,
  mapped_at       DATETIME,
  mapped_by       VARCHAR(64),                             -- users.id, intentionally not an FK
  created_at      DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at      DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uq_mappings_ws_sku (workspace_id, marketplace_sku),
  KEY idx_mappings_ws (workspace_id, status),
  KEY idx_mappings_product (product_id),                   -- FK column needs an index
  CONSTRAINT fk_mappings_ws FOREIGN KEY (workspace_id) REFERENCES workspaces(id) ON DELETE CASCADE,
  CONSTRAINT fk_mappings_product FOREIGN KEY (product_id) REFERENCES products(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------------
-- ai_threads / ai_messages — the AI manager's conversations
-- ---------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS ai_threads (
  id           VARCHAR(64) PRIMARY KEY,
  workspace_id VARCHAR(64) NOT NULL,
  title        VARCHAR(512) NOT NULL,
  created_by   VARCHAR(64),                                -- users.id, intentionally not an FK
  created_at   DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at   DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY idx_threads_ws (workspace_id, updated_at),
  CONSTRAINT fk_threads_ws FOREIGN KEY (workspace_id) REFERENCES workspaces(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS ai_messages (
  id           VARCHAR(64) PRIMARY KEY,
  workspace_id VARCHAR(64) NOT NULL,
  thread_id    VARCHAR(64) NOT NULL,
  role         VARCHAR(16) NOT NULL,                       -- user | assistant
  content      MEDIUMTEXT NOT NULL,
  -- The exact data snapshot the answer was grounded in, as JSON. "What it sees"
  -- renders this verbatim, so an answer can always be audited against the
  -- numbers that produced it.
  snapshot     MEDIUMTEXT,
  created_at   DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY idx_messages_thread (thread_id, created_at),
  KEY idx_messages_ws (workspace_id),
  CONSTRAINT fk_messages_ws FOREIGN KEY (workspace_id) REFERENCES workspaces(id) ON DELETE CASCADE,
  CONSTRAINT fk_messages_thread FOREIGN KEY (thread_id) REFERENCES ai_threads(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
