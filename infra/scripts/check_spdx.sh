#!/bin/bash
# SPDX-License-Identifier: AGPL-3.0-only
# Every source file must say its license.
set -euo pipefail
cd "$(dirname "$0")/../.."
# backend/config, backend/public and bootstrap come from the Laravel skeleton, which is MIT.
missing=$(git ls-files '*.php' '*.py' '*.js' '*.css' '*.sh' '*.rb' '*.yml' '*.yaml' '*.html' '*Dockerfile' Makefile |
  grep -vE '^(backend/(config|public|bootstrap)/|\.github/ISSUE_TEMPLATE/)' |
  xargs -d '\n' grep -L 'SPDX-License-Identifier: AGPL-3.0-only' || true)
[ -z "$missing" ] && exit 0
echo "Without SPDX header:"
echo "$missing"
exit 1
