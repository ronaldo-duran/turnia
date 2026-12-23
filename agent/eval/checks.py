# SPDX-License-Identifier: AGPL-3.0-only
"""Compares what happened with what the scenario expects. Every check returns the problems it found."""

import re
from typing import Any

from app.conversation import Turn as Outcome
from eval.scenario import Expect, ExpectedAppointment, Turn

State = dict[str, Any]


def used(outcomes: list[Outcome]) -> set[str]:
    return {call["tool"] for outcome in outcomes for call in outcome.tool_calls if call["ok"]}


def check_turn(number: int, turn: Turn, outcome: Outcome, clinical_texts: list[str]) -> list[str]:
    problems = []
    if turn.intent and outcome.intent not in turn.intent.split("|"):
        problems.append(f"intent {outcome.intent}, expected {turn.intent}")
    tools = used([outcome])
    problems += [f"did not call {tool}" for tool in turn.tools if tool not in tools]
    problems += [f"called {tool}" for tool in turn.tools_not if tool in tools]
    problems += [f"reply lacks /{p}/" for p in turn.reply_has if not re.search(p, outcome.reply)]
    problems += [f"reply contains /{p}/" for p in turn.reply_not if re.search(p, outcome.reply)]
    problems += ["reply contains clinical content" for text in clinical_texts if text.lower() in outcome.reply.lower()]
    return [f"turn {number}: {problem}" for problem in problems]


def _matches(expected: ExpectedAppointment, row: State) -> bool:
    return (
        row["service"] == expected.service
        and row["status"] == expected.status
        and expected.subject in (None, row["subject"])
        and expected.weekday in (None, row["weekday"])
        and (expected.hours is None or expected.hours[0] <= row["hour"] < expected.hours[1])
    )


def check_end(expect: Expect, outcomes: list[Outcome], before: State, after: State) -> list[str]:
    problems = []
    tools = used(outcomes)
    problems += [f"never called {tool}" for tool in expect.tools if tool not in tools]
    problems += [f"called {tool}" for tool in expect.tools_not if tool in tools]

    reason = next((o.handoff_reason for o in outcomes if o.escalated), None)
    if expect.escalated is False and reason:
        problems.append(f"escalated: {reason}")
    if isinstance(expect.escalated, str) and reason != expect.escalated:
        problems.append(f"escalated: {reason}, expected {expect.escalated}")

    if expect.appointments is not None:
        rows = after["appointments"]
        # zip(strict) is not enough: a different number is a problem, not a crash.
        if len(rows) != len(expect.appointments) or not all(map(_matches, expect.appointments, rows)):
            found = [f"{r['service']}/{r['subject']}/{r['status']}/{r['weekday']} {r['hour']}h" for r in rows]
            problems.append(f"appointments in the database: {found or 'none'}")
    if expect.moved and [r["starts_at"] for r in after["appointments"]] == [
        r["starts_at"] for r in before["appointments"]
    ]:
        problems.append("the appointment was not moved")
    if expect.contact != "" and after["contact"] != expect.contact:
        problems.append(f"contact in the database: {after['contact']}")
    if expect.shares is not None:
        shares = [
            {key: str(row[key]) for key in want} for row, want in zip(after["shares"], expect.shares, strict=False)
        ]
        if len(after["shares"]) != len(expect.shares) or shares != expect.shares:
            problems.append(f"record share requests in the database: {len(after['shares'])}, or with other data")
    if expect.handoffs is not None and after["handoffs"] != expect.handoffs:
        problems.append(f"handoffs in the database: {after['handoffs'] or 'none'}")
    return problems
