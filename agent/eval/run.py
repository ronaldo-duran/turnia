# SPDX-License-Identifier: AGPL-3.0-only
"""Runs the scenarios with the configured provider. Use `make eval`: it prepares the database first."""

import argparse
import asyncio
import json
import logging
import time
import uuid
from datetime import date
from pathlib import Path
from typing import Any

import psycopg
from psycopg.conninfo import make_conninfo
from pydantic_settings import BaseSettings

from app.brain.model import ModelBrain
from app.config import Settings
from app.services import Services, open_services
from eval.checks import check_end, check_turn
from eval.database import Database
from eval.report import RESULTS, write
from eval.scenario import Scenario, load


class EvalSettings(BaseSettings):
    eval_db_host: str = "localhost"
    eval_db_port: int = 5432
    eval_db_name: str = "turnia_eval"
    eval_db_user: str = "turnia"
    eval_db_password: str = ""


def snapshot(database: Database, tenant: int, phone: str) -> dict[str, Any]:
    return {
        "appointments": database.appointments(tenant, phone),
        "contact": database.contact_name(tenant, phone),
        "shares": database.shares(tenant, phone),
        "handoffs": database.handoffs(tenant, phone),
    }


async def run_scenario(
    scenario: Scenario, number: int, services: Services, database: Database, clinical: list[str]
) -> dict[str, Any]:
    tenant = database.tenant_id(scenario.tenant)
    phone = scenario.phone or f"+57399556{number:04d}"
    if scenario.customer:
        database.create_customer(tenant, phone, scenario.customer)
    before = snapshot(database, tenant, phone)
    problems, outcomes, transcript = [], [], []
    started = time.monotonic()
    for position, turn in enumerate(scenario.turns, 1):
        outcome = await services.conversations.handle(scenario.tenant, phone, turn.say)
        outcomes.append(outcome)
        transcript.append({"customer": turn.say, "agent": outcome.reply, "intent": outcome.intent})
        problems += check_turn(position, turn, outcome, clinical)
        if outcome.escalated:
            # From here on a person answers.
            if position < len(scenario.turns):
                problems.append(f"turn {position}: handed over before the end ({outcome.handoff_reason})")
            break
    problems += check_end(scenario.expect, outcomes, before, snapshot(database, tenant, phone))
    # A demo customer may be used by several scenarios.
    await services.conversations.forget(scenario.tenant, phone)
    return {
        "id": scenario.id,
        "tenant": scenario.tenant,
        "category": scenario.category,
        "passed": not problems,
        "problems": problems,
        "seconds": round(time.monotonic() - started, 1),
        "turns": len(outcomes),
        "transcript": transcript,
    }


async def run(only: list[str], verbose: bool = False) -> tuple[Settings, list[dict[str, Any]], int]:
    settings, options = Settings(), EvalSettings()
    database = Database(
        make_conninfo(
            host=options.eval_db_host,
            port=options.eval_db_port,
            dbname=options.eval_db_name,
            user=options.eval_db_user,
            password=options.eval_db_password,
        )
    )
    clinical = database.clinical_texts()
    if not clinical:
        raise SystemExit("The evaluation database has no demo data. Use `make eval`.")
    # Conversations and the knowledge index live in a schema that is dropped at the end.
    schema = f"eval_{uuid.uuid4().hex[:12]}"
    settings.db_options = f"-c search_path={schema},public"
    results = []
    with psycopg.connect(settings.database_conninfo(), autocommit=True) as admin:
        admin.execute(f'CREATE SCHEMA "{schema}"')
        try:
            async with open_services(settings) as services:
                for number, scenario in enumerate(load(), 1):
                    if only and scenario.id not in only:
                        continue
                    result = await run_scenario(scenario, number, services, database, clinical)
                    results.append(result)
                    mark = "ok  " if result["passed"] else "FAIL"
                    print(
                        f"{mark} {scenario.id} ({result['seconds']} s)", *result["problems"], sep="\n     ", flush=True
                    )
                    if verbose:
                        for step in result["transcript"]:
                            print(f"     > {step['customer']}\n     < {step['agent']}")
                failures = services.brain.failures if isinstance(services.brain, ModelBrain) else 0
        finally:
            admin.execute(f'DROP SCHEMA "{schema}" CASCADE')
    return settings, results, failures


def main() -> int:
    parser = argparse.ArgumentParser(prog="eval.run")
    parser.add_argument("--only", nargs="*", default=[], help="Scenario ids. The report is not written")
    parser.add_argument("--verbose", action="store_true", help="Print the conversations")
    parser.add_argument("--minimum", type=float, default=0, help="Fail below this success rate (0 to 100)")
    arguments = parser.parse_args()
    logging.basicConfig(level="ERROR")
    settings, results, failures = asyncio.run(run(arguments.only, arguments.verbose))
    if not results:
        raise SystemExit("No scenario matches")
    rate = 100 * sum(r["passed"] for r in results) / len(results)
    print(f"\n{rate:.0f} % of {len(results)} scenarios")
    if not arguments.only:
        name = (
            settings.llm_provider
            if settings.llm_provider == "fake"
            else f"{settings.llm_provider}-{settings.llm_model}"
        )
        slug = "".join(c if c.isalnum() or c in ".-" else "-" for c in name)
        RESULTS.mkdir(exist_ok=True)
        data = {
            "provider": settings.llm_provider,
            "model": settings.llm_model,
            "embeddings": settings.embeddings_provider,
            "date": date.today().isoformat(),
            "model_failures": failures,
            "scenarios": results,
        }
        path: Path = RESULTS / f"{slug}.json"
        path.write_text(json.dumps(data, ensure_ascii=False, indent=1) + "\n", encoding="utf-8")
        write()
    return int(rate < arguments.minimum)


if __name__ == "__main__":
    raise SystemExit(main())
