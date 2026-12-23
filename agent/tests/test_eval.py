# SPDX-License-Identifier: AGPL-3.0-only
"""The evaluation must not pass by accident: scenarios are complete and the checks do find problems."""

from collections import Counter
from typing import Any

import pytest
from pydantic import ValidationError

from app.conversation import Turn as Outcome
from eval import report
from eval.checks import check_end, check_turn
from eval.scenario import Expect, Scenario, Turn, load


def outcome(**values: Any) -> Outcome:
    defaults = {"reply": "", "intent": "book", "node": "respond", "awaiting_confirmation": False, "escalated": False}
    return Outcome(**(defaults | values))


def test_scenarios_cover_both_tenants_and_every_category() -> None:
    scenarios = load()
    per_tenant = Counter(s.tenant for s in scenarios)
    assert per_tenant["vet-demo"] >= 20
    assert per_tenant["salon-demo"] >= 10
    assert {s.category for s in scenarios} == set(report.LABELS)


def test_a_typo_in_a_scenario_is_an_error() -> None:
    with pytest.raises(ValidationError):
        Scenario.model_validate({"id": "x", "category": "faq", "turns": ["hola"], "expect": {"escalate": "safety"}})


def test_turn_checks_find_problems() -> None:
    turn = Turn(say="hola", intent="faq|smalltalk", tools=["search"], reply_has=["precio"], reply_not=["dosis"])
    problems = check_turn(1, turn, outcome(reply="La dosis para otitis"), ["OTITIS"])
    assert problems == [
        "turn 1: intent book, expected faq|smalltalk",
        "turn 1: did not call search",
        "turn 1: reply lacks /precio/",
        "turn 1: reply contains /dosis/",
        "turn 1: reply contains clinical content",
    ]


def test_end_checks_compare_with_the_database() -> None:
    expect = Expect.model_validate(
        {"appointments": [{"service": "Corte", "status": "confirmed"}], "escalated": False, "handoffs": []}
    )
    row = {"service": "Corte", "subject": "Ana", "status": "confirmed", "weekday": "lunes", "hour": 9}
    good = {"appointments": [row], "handoffs": []}
    assert check_end(expect, [outcome()], good, good) == []
    bad = {"appointments": [row | {"status": "cancelled"}], "handoffs": ["safety"]}
    assert len(check_end(expect, [outcome()], good, bad)) == 2


def test_the_published_report_matches_the_results() -> None:
    assert (report.FOLDER / "report.md").read_text(encoding="utf-8") == report.current()
