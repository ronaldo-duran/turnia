# SPDX-License-Identifier: AGPL-3.0-only
"""Format of the scenarios. Unknown keys are errors, so a typo cannot silently skip a check."""

from pathlib import Path
from typing import Any, Literal

import yaml
from pydantic import BaseModel, ConfigDict, Field, model_validator

FOLDER = Path(__file__).parent / "scenarios"


class Strict(BaseModel):
    model_config = ConfigDict(extra="forbid")


class Subject(Strict):
    name: str
    species: str | None = None


class Appointment(Strict):
    service: str
    in_hours: int
    subject: str | None = None


class Reminder(Strict):
    subject: str
    description: str
    in_days: int


class PastService(Strict):
    summary: str
    in_days: int


class Customer(Strict):
    name: str
    subjects: list[Subject]
    appointments: list[Appointment] = []
    reminders: list[Reminder] = []
    services: list[PastService] = []


class Turn(Strict):
    say: str
    # Alternatives are separated by `|`.
    intent: str | None = None
    tools: list[str] = []
    tools_not: list[str] = []
    # Regular expressions.
    reply_has: list[str] = []
    reply_not: list[str] = []

    @model_validator(mode="before")
    @classmethod
    def _short_form(cls, value: Any) -> Any:
        return {"say": value} if isinstance(value, str) else value


class ExpectedAppointment(Strict):
    service: str
    status: str
    subject: str | None = None
    weekday: str | None = None
    hours: tuple[int, int] | None = None


class Expect(Strict):
    """What must be true at the end. Appointments, contacts, shares and handoffs are read from the database."""

    tools: list[str] = []
    tools_not: list[str] = []
    escalated: Literal[False] | str | None = None
    # The exact list of appointments of the customer. An empty list means none.
    appointments: list[ExpectedAppointment] | None = None
    moved: bool | None = None
    contact: str | None = Field(default="", description="null means that the number must not be registered")
    shares: list[dict[str, str]] | None = None
    handoffs: list[str] | None = None


class Scenario(Strict):
    id: str
    category: str
    turns: list[Turn]
    expect: Expect
    # An existing demo customer, or a new one created for this scenario. With neither, the number is unknown.
    phone: str | None = None
    customer: Customer | None = None
    tenant: str = ""


def load() -> list[Scenario]:
    scenarios = []
    for path in sorted(FOLDER.glob("*.yaml"), reverse=True):
        document = yaml.safe_load(path.read_text(encoding="utf-8"))
        scenarios += [Scenario(**item, tenant=document["tenant"]) for item in document["scenarios"]]
    ids = [s.id for s in scenarios]
    if len(ids) != len(set(ids)):
        raise ValueError("Repeated scenario id")
    return scenarios
