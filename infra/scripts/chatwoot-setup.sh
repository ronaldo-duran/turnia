#!/bin/bash
# SPDX-License-Identifier: AGPL-3.0-only
# Configures Chatwoot and tells the backend which tenant owns each inbox.
set -euo pipefail
cd "$(dirname "$0")/../.."
compose() { docker compose --env-file .env -f infra/docker-compose.yml "$@"; }

output=$(compose exec -T chatwoot bundle exec rails runner - < infra/chatwoot/setup.rb)
links=$(grep '^LINK ' <<< "$output") || { echo "$output"; echo "Chatwoot returned no inboxes" >&2; exit 1; }
while read -r _ slug inbox options; do
  # shellcheck disable=SC2086
  compose exec -T backend php artisan channel:link "$slug" "$inbox" $options < /dev/null
done <<< "$links"
