# SPDX-License-Identifier: AGPL-3.0-only
"""python -m app.cli reindex vet-demo salon-demo"""

import argparse
import asyncio
import logging

from app.backend import BackendError
from app.config import get_settings
from app.services import open_services


async def reindex(tenants: list[str]) -> int:
    failed = 0
    async with open_services(get_settings()) as services:
        for tenant in tenants:
            try:
                print(f"{tenant}: {await services.knowledge.sync(tenant, force=True)} chunks")
            except BackendError as error:
                failed += 1
                print(f"{tenant}: {error}")
    return failed


def main() -> int:
    parser = argparse.ArgumentParser(prog="app.cli")
    commands = parser.add_subparsers(dest="command", required=True)
    commands.add_parser("reindex", help="Rebuild the knowledge index").add_argument("tenants", nargs="+")
    arguments = parser.parse_args()
    logging.basicConfig(level="WARNING")
    return asyncio.run(reindex(arguments.tenants))


if __name__ == "__main__":
    raise SystemExit(main())
