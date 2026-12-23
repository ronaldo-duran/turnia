#!/bin/bash
# SPDX-License-Identifier: AGPL-3.0-only
# Runs once, on an empty data volume. Creates one role and database per service,
# so the agent has no database-level access to clinical data.
set -euo pipefail

create_db() {
  local name="$1" user="$2" password="$3"
  psql -v ON_ERROR_STOP=1 --username "$POSTGRES_USER" --dbname postgres \
    -v name="$name" -v user="$user" -v password="$password" <<-'SQL'
	SELECT format('CREATE ROLE %I LOGIN PASSWORD %L', :'user', :'password')
	WHERE NOT EXISTS (SELECT 1 FROM pg_roles WHERE rolname = :'user') \gexec
	CREATE DATABASE :"name" OWNER :"user";
	REVOKE CONNECT ON DATABASE :"name" FROM PUBLIC;
SQL
}

create_db "$BACKEND_DB_NAME" "$BACKEND_DB_USER" "$BACKEND_DB_PASSWORD"
create_db "${BACKEND_DB_NAME}_test" "$BACKEND_DB_USER" "$BACKEND_DB_PASSWORD"
create_db "${BACKEND_DB_NAME}_eval" "$BACKEND_DB_USER" "$BACKEND_DB_PASSWORD"
for db in "$BACKEND_DB_NAME" "${BACKEND_DB_NAME}_test" "${BACKEND_DB_NAME}_eval"; do
  psql -v ON_ERROR_STOP=1 --username "$POSTGRES_USER" --dbname "$db" -c 'CREATE EXTENSION IF NOT EXISTS btree_gist'
done

create_db "$AGENT_DB_NAME" "$AGENT_DB_USER" "$AGENT_DB_PASSWORD"
psql -v ON_ERROR_STOP=1 --username "$POSTGRES_USER" --dbname "$AGENT_DB_NAME" -c 'CREATE EXTENSION IF NOT EXISTS vector'
