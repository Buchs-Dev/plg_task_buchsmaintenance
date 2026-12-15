CREATE TABLE IF NOT EXISTS "#__buchsmaintenance_observations" (
  "id" serial NOT NULL,
  "identity" varchar(191) NOT NULL,
  "target_version" varchar(64) NOT NULL,
  "name" varchar(255) DEFAULT '' NOT NULL,
  "installed_version" varchar(64) DEFAULT '' NOT NULL,
  "extension_id" integer DEFAULT 0 NOT NULL,
  "is_core" smallint DEFAULT 0 NOT NULL,
  "severity" smallint DEFAULT 0 NOT NULL,
  "info_url" varchar(1024) DEFAULT NULL,
  "first_seen" timestamp without time zone NOT NULL,
  "last_seen" timestamp without time zone NOT NULL,
  "notified_severity" smallint DEFAULT NULL,
  "security_notified_at" timestamp without time zone DEFAULT NULL,
  "unknown_notified_at" timestamp without time zone DEFAULT NULL,
  "notify_attempts" integer DEFAULT 0 NOT NULL,
  "last_attempt_at" timestamp without time zone DEFAULT NULL,
  "last_error" varchar(255) DEFAULT NULL,
  "resolved_at" timestamp without time zone DEFAULT NULL,
  PRIMARY KEY ("id"),
  CONSTRAINT "#__buchsmaintenance_observations_idx_identity_target" UNIQUE ("identity", "target_version")
);

CREATE INDEX IF NOT EXISTS "#__buchsmaintenance_observations_idx_resolved" ON "#__buchsmaintenance_observations" ("resolved_at");

CREATE TABLE IF NOT EXISTS "#__buchsmaintenance_state" (
  "name" varchar(100) NOT NULL,
  "value" text DEFAULT '' NOT NULL,
  "expires" bigint DEFAULT 0 NOT NULL,
  PRIMARY KEY ("name")
);

INSERT INTO "#__buchsmaintenance_state" ("name", "value", "expires") VALUES ('lock', '', 0) ON CONFLICT DO NOTHING;
