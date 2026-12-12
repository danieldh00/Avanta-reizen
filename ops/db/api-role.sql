-- Role and database of the Laravel API (phase 0.5). The API owns its own database "avanta_api", next to the
-- database of the existing app, so the two stacks never share tables (docs/adr/0010).
-- Run as the cluster administrator by ops/db/init-roles.sh, connected to "postgres". Idempotent: what exists stays,
-- only attributes, ownership and the password are brought in line. The password arrives beforehand via
--   SELECT set_config('avanta.api_password', '<hex>', false);

DO $role$
DECLARE
  api_password text := current_setting('avanta.api_password', true);
BEGIN
  IF api_password IS NULL OR api_password !~ '^[0-9a-f]{32,}$' THEN
    RAISE EXCEPTION 'avanta.api_password is missing or not a hex string of at least 32 characters';
  END IF;
  IF NOT EXISTS (SELECT 1 FROM pg_roles WHERE rolname = 'avanta_api') THEN
    CREATE ROLE avanta_api LOGIN;
  END IF;
  EXECUTE format('ALTER ROLE avanta_api LOGIN NOSUPERUSER NOCREATEDB NOCREATEROLE NOREPLICATION NOBYPASSRLS '
    'NOINHERIT CONNECTION LIMIT 50 PASSWORD %L', api_password);
END
$role$;

SELECT 'CREATE DATABASE avanta_api OWNER avanta_api ENCODING ''UTF8'' TEMPLATE template0'
WHERE NOT EXISTS (SELECT 1 FROM pg_database WHERE datname = 'avanta_api')
\gexec

ALTER DATABASE avanta_api OWNER TO avanta_api;
-- Only the owner (and the administrator) may connect; the existing app's role has no access.
REVOKE ALL ON DATABASE avanta_api FROM PUBLIC;

-- Scratch database for the weekly restore test of the back-up service (ops/backup/backup.sh, restore-test): the newest
-- back-up goes in there, never into avanta_api, and the test empties it again afterwards. Same owner, same lock-down.
SELECT 'CREATE DATABASE avanta_api_restoretest OWNER avanta_api ENCODING ''UTF8'' TEMPLATE template0'
WHERE NOT EXISTS (SELECT 1 FROM pg_database WHERE datname = 'avanta_api_restoretest')
\gexec

ALTER DATABASE avanta_api_restoretest OWNER TO avanta_api;
REVOKE ALL ON DATABASE avanta_api_restoretest FROM PUBLIC;
