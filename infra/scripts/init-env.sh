#!/bin/bash
# SPDX-License-Identifier: AGPL-3.0-only
# Creates .env from .env.example, replacing every "change-me-*" placeholder with a random value.
set -euo pipefail
cd "$(dirname "$0")/../.."

[ -f .env ] && { echo ".env already exists, nothing to do"; exit 0; }

random_hex() { od -An -N24 -tx1 /dev/urandom | tr -d ' \n'; }

umask 077
while IFS= read -r line; do
  case "$line" in
    *=change-me-app-key) echo "${line%%=*}=base64:$(head -c 32 /dev/urandom | base64 | tr -d '\n')" ;;
    # Chatwoot asks for upper and lower case, a number and a symbol.
    *=change-me-chatwoot-admin) echo "${line%%=*}=Aa1-$(random_hex)" ;;
    [!#]*=change-me-*) echo "${line%%=*}=$(random_hex)" ;;
    *) echo "$line" ;;
  esac
done < .env.example > .env
echo "Created .env with random local secrets"
