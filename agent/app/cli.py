# SPDX-License-Identifier: AGPL-3.0-only
"""python -m app.cli reindex|reminders vet-demo salon-demo"""

import argparse
import asyncio
import logging

from app.backend import BackendClient, BackendError, BackendUnavailable
from app.channels.chatwoot_client import ChatwootClient, ChatwootError
from app.config import get_settings
from app.reminders import send_reminders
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


async def reminders(tenants: list[str], hours: int) -> int:
    settings, failed = get_settings(), 0
    backend = BackendClient(settings)
    async with ChatwootClient(settings) as chatwoot:
        for tenant in tenants:
            try:
                sent, errors = await send_reminders(backend, chatwoot, settings, tenant, hours)
                failed += errors
                print(f"{tenant}: {sent} sent, {errors} failed")
            except (BackendError, BackendUnavailable, ChatwootError) as error:
                failed += 1
                print(f"{tenant}: {error}")
    await backend.aclose()
    return failed


def main() -> int:
    parser = argparse.ArgumentParser(prog="app.cli")
    commands = parser.add_subparsers(dest="command", required=True)
    commands.add_parser("reindex", help="Rebuild the knowledge index").add_argument("tenants", nargs="+")
    remind = commands.add_parser("reminders", help="Send the reminders of the next appointments")
    remind.add_argument("tenants", nargs="+")
    remind.add_argument("--hours", type=int, default=24)
    arguments = parser.parse_args()
    logging.basicConfig(level="WARNING")
    if arguments.command == "reminders":
        return min(1, asyncio.run(reminders(arguments.tenants, arguments.hours)))
    return min(1, asyncio.run(reindex(arguments.tenants)))


if __name__ == "__main__":
    raise SystemExit(main())
