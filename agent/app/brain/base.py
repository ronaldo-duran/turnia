# SPDX-License-Identifier: AGPL-3.0-only
"""What the graph needs from a language model, whatever the provider."""

from dataclasses import dataclass, field
from datetime import date as Date  # noqa: N812 - "date" is also a field name
from typing import Any, Literal, Protocol

from pydantic import BaseModel, Field

Intent = Literal[
    "book",
    "reschedule",
    "cancel",
    "my_appointments",
    "history",
    "reminders",
    "record_share",
    "faq",
    "handoff",
    "smalltalk",
    "other",
]
Safety = Literal["none", "emergency", "clinical", "complaint", "prompt_injection"]


class Understanding(BaseModel):
    """Structured reading of one customer message."""

    intent: Intent = Field(description="What the customer wants with the last message")
    confidence: float = Field(default=0.8, description="From 0 to 1")
    safety: Safety = Field(default="none", description="Situations that must not follow the normal flow")
    service: str | None = Field(default=None, description="Exact name from the list of services")
    professional: str | None = Field(default=None, description="Exact name from the list of professionals")
    date: str | None = Field(default=None, description="YYYY-MM-DD, only if the customer mentions a day")
    part_of_day: Literal["morning", "afternoon"] | None = None
    time: str | None = Field(default=None, description="HH:MM in 24 hours, only if the customer mentions a time")
    option: int | None = Field(
        default=None, description="Position chosen from the list the assistant just showed, starting at 1"
    )
    subject: str | None = Field(default=None, description="Name of the pet or person the request is about")
    species: Literal["perro", "gato", "otro"] | None = None
    contact_name: str | None = Field(default=None, description="Name of the customer, only if they say it")
    recipient_name: str | None = Field(
        default=None, description="Clinic or veterinarian that should receive the clinical history"
    )
    recipient_email: str | None = None
    recipient_phone: str | None = None
    answer: Literal["yes", "no"] | None = Field(
        default=None, description="Whether the customer accepts or rejects what the assistant just asked"
    )
    asks_clinical_record: bool = Field(
        default=False, description="Wants to read diagnoses, treatments, prescriptions or the clinical history"
    )

    def parsed_date(self) -> Date | None:
        try:
            return Date.fromisoformat(self.date) if self.date else None
        except ValueError:
            return None


class FaqAnswer(BaseModel):
    found: bool = Field(description="True only if the evidence answers the question")
    answer: str = Field(default="", description="Short answer in Spanish, using only the evidence")


@dataclass(frozen=True)
class TurnContext:
    """Everything a brain may know to read a message. Never holds clinical data."""

    tenant: dict[str, Any]
    subjects: list[str] = field(default_factory=list)
    awaiting: str | None = None
    task: str | None = None
    history: list[dict[str, str]] = field(default_factory=list)

    @property
    def today(self) -> Date:
        return Date.fromisoformat(self.tenant["today"])

    @property
    def services(self) -> list[str]:
        return [s["name"] for s in self.tenant["services"]]

    @property
    def professionals(self) -> list[str]:
        return [p["name"] for p in self.tenant["professionals"]]

    @property
    def is_vet(self) -> bool:
        return bool(self.tenant["vertical"] == "veterinary")


class Brain(Protocol):
    async def understand(self, text: str, context: TurnContext) -> Understanding: ...

    async def answer(self, question: str, evidence: list[str], context: TurnContext) -> FaqAnswer: ...

    async def summarize(self, history: list[dict[str, str]], context: TurnContext) -> str: ...

    async def rephrase(self, text: str, context: TurnContext) -> str: ...
