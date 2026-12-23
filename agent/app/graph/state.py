# SPDX-License-Identifier: AGPL-3.0-only
from dataclasses import dataclass, field
from typing import Annotated, Any, TypedDict

from langchain_core.messages import AIMessage, AnyMessage, HumanMessage
from langgraph.graph.message import add_messages

from app.brain.base import Brain, TurnContext, Understanding
from app.config import Settings
from app.rag.knowledge import KnowledgeBase
from app.tools.base import Tools

JSON = dict[str, Any]
_KEEP = 24


def add_recent(current: list[AnyMessage], new: list[AnyMessage] | AnyMessage) -> list[AnyMessage]:
    merged = add_messages(current, new)  # type: ignore[arg-type]
    assert isinstance(merged, list)
    return merged[-_KEEP:]  # type: ignore[return-value]


class State(TypedDict, total=False):
    tenant: str
    phone: str
    external_conversation_id: str | None
    last_seen: float
    messages: Annotated[list[AnyMessage], add_recent]

    tenant_context: JSON
    contact: JSON | None
    subjects: list[JSON]

    # The last message, as data
    intent: str
    understanding: JSON
    # The request in progress. It survives an FAQ in the middle.
    task: str | None
    awaiting: str | None
    draft: JSON
    proposed_slots: list[JSON]
    pending_action: JSON | None

    failed_attempts: int
    escalate: bool
    handoff_reason: str | None
    summary: str | None

    next: str
    node: str
    notice: str
    reply: str
    literal: bool


@dataclass
class Deps:
    """Runtime dependencies. They are not part of the state, so they are never persisted."""

    brain: Brain
    tools: Tools
    knowledge: KnowledgeBase
    settings: Settings
    trace: list[str] = field(default_factory=list)


CLEAN: JSON = {"task": None, "awaiting": None, "draft": {}, "proposed_slots": [], "pending_action": None}


def turn_context(state: State) -> TurnContext:
    history = [
        {"role": "user" if isinstance(m, HumanMessage) else "assistant", "content": m.text}
        for m in state.get("messages", [])
        if isinstance(m, (HumanMessage, AIMessage))
    ]
    return TurnContext(
        tenant=state["tenant_context"],
        subjects=[s["name"] for s in state.get("subjects", [])],
        awaiting=state.get("awaiting"),
        task=state.get("task"),
        history=history,
    )


def understanding(state: State) -> Understanding:
    return Understanding.model_validate(state.get("understanding") or {"intent": "other"})


def say(state: State, text: str, *, awaiting: str | None = None, literal: bool = True, **updates: Any) -> JSON:
    """Ends the turn with a reply. A pending notice, such as a lost slot, goes first."""
    notice = state.get("notice") or ""
    return {
        "reply": f"{notice}\n\n{text}" if notice else text,
        "notice": "",
        "awaiting": awaiting,
        "literal": literal,
        "next": "respond",
        **updates,
    }
