-- ---------------------------------------------------------------------------
-- Zenvory marketing tables
-- ---------------------------------------------------------------------------
--
-- The two things the public site collects: an enquiry from /contact and an
-- email address from the guides list on /guides. Both are written by
-- LeadController through unauthenticated, rate-limited endpoints, so this file
-- is deliberately the only place in the schema a row can arrive without a
-- workspace_id.
--
-- Held apart from zenvory.sql and zenvory_modules.sql for the same reason those
-- two are held apart from each other: this is site data, not seller ledger data,
-- and a marketing table has no business living inside the record of what the
-- product shipped.
--
-- The conventions are the ones zenvory.sql established:
--
--   * VARCHAR(64) application-generated ids from Helpers::uid(), never
--     AUTO_INCREMENT.
--   * COLLATE utf8mb4_bin on the subscriber email, because that column carries
--     a UNIQUE key. The table default utf8mb4_unicode_ci is case- AND
--     accent-insensitive, under which "Ravi@shop.in" and "ravi@shop.in" collide
--     — here they should, so the address is lowercased in PHP before it is
--     written and the bin collation makes that normalisation the only one in
--     play rather than letting the collation apply a second, different one.
--   * DATETIME defaulting to CURRENT_TIMESTAMP, on a connection pinned to
--     '+00:00' (config/database.php), so these timestamps sit on the same clock
--     as every Helpers::now() elsewhere.
--
-- Every statement is CREATE TABLE IF NOT EXISTS, so this is safe to re-run.
-- ---------------------------------------------------------------------------

-- ---------------------------------------------------------------------------
-- leads — enquiries from the /contact form
-- ---------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS leads (
  id              VARCHAR(64) PRIMARY KEY,
  name            VARCHAR(255) NOT NULL,
  business        VARCHAR(255) NOT NULL,
  city            VARCHAR(255) NOT NULL,
  -- 10 digits after normalisation, but stored wide: sellers paste "+91 98XXX
  -- XXXXX" and the raw form is worth keeping next to the normalised one.
  whatsapp        VARCHAR(32)  NOT NULL,
  email           VARCHAR(255) NOT NULL,
  -- Comma-separated, the same shape workspaces.marketplaces uses, read back
  -- through Helpers::splitCsvList().
  marketplaces    VARCHAR(512),
  volume          VARCHAR(64),
  -- Free text a seller pastes a whole month's complaint into. TEXT, like
  -- tasks.notes, because VARCHAR would truncate under STRICT_TRANS_TABLES.
  message         TEXT NOT NULL,
  -- Where the enquiry came from, so the reply can open on the right screen:
  -- 'contact' today, 'pricing' and 'tools' as those pages grow their own forms.
  source          VARCHAR(32)  NOT NULL DEFAULT 'contact',
  -- Operational state. Never a boolean: an enquiry that was answered and one
  -- that was closed without a reply are different outcomes.
  status          VARCHAR(32)  NOT NULL DEFAULT 'new',
  -- Kept for abuse triage only, and only ever the address the request arrived
  -- from. 45 chars is the IPv6 maximum including an IPv4-mapped tail.
  ip              VARCHAR(45),
  user_agent      VARCHAR(512),
  created_at      DATETIME DEFAULT CURRENT_TIMESTAMP,
  updated_at      DATETIME DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_leads_status  (status, created_at),
  INDEX idx_leads_created (created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------------
-- guide_subscribers — the guides list on /guides
-- ---------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS guide_subscribers (
  id              VARCHAR(64) PRIMARY KEY,
  email           VARCHAR(255) COLLATE utf8mb4_bin NOT NULL,
  source          VARCHAR(32)  NOT NULL DEFAULT 'guides',
  -- Set when the address is removed, rather than deleting the row: a
  -- re-subscribe has to be able to tell "never seen" from "left once", and an
  -- unsubscribe that loses the record would happily re-add the address on the
  -- next form post.
  unsubscribed_at DATETIME NULL,
  ip              VARCHAR(45),
  created_at      DATETIME DEFAULT CURRENT_TIMESTAMP,
  updated_at      DATETIME DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uniq_guide_subscribers_email (email)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
