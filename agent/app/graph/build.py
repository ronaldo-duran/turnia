# SPDX-License-Identifier: AGPL-3.0-only
from collections.abc import Awaitable, Callable
from typing import Any

from langgraph.checkpoint.base import BaseCheckpointSaver
from langgraph.graph import END, START, StateGraph
from langgraph.graph.state import CompiledStateGraph
from langgraph.runtime import Runtime

from app.graph.nodes import actions, appointments, closing, faq, records, understand
from app.graph.state import JSON, Deps, State

Node = Callable[[State, Runtime[Deps]], Awaitable[JSON]]

_TASKS: dict[str, Node] = {
    "book": appointments.book,
    "reschedule": appointments.reschedule,
    "cancel": appointments.cancel,
    "my_appointments": appointments.my_appointments,
    "history": records.history,
    "reminders": records.reminders,
    "record_share": records.record_share,
}

# Every allowed transition. The graph rejects anything else.
EDGES: dict[str, list[str]] = {
    "classify_intent": [*_TASKS, "faq_rag", "smalltalk", "handoff", "respond"],
    "book": ["confirm_action", "respond"],
    "reschedule": ["confirm_action", "handoff", "respond"],
    "cancel": ["confirm_action", "handoff", "respond"],
    "my_appointments": ["respond"],
    "history": ["respond"],
    "reminders": ["respond"],
    "record_share": ["confirm_action", "respond"],
    "smalltalk": ["respond"],
    "faq_rag": ["confirm_action", "respond"],
    "confirm_action": ["execute_action", "confirm_action", *_TASKS, "faq_rag", "handoff", "respond"],
    "execute_action": ["book", "reschedule", "handoff", "respond"],
}


def _traced(name: str, node: Node) -> Node:
    async def run(state: State, runtime: Runtime[Deps]) -> JSON:
        runtime.context.trace.append(name)
        return {**await node(state, runtime), "node": name}

    return run


def build_graph(checkpointer: BaseCheckpointSaver[Any] | None = None) -> CompiledStateGraph[State, Deps, State, State]:
    graph = StateGraph(State, context_schema=Deps)
    nodes: dict[str, Node] = {
        "load_context": understand.load_context,
        "classify_intent": understand.classify_intent,
        **_TASKS,
        "faq_rag": faq.faq_rag,
        "smalltalk": understand.smalltalk,
        "confirm_action": actions.confirm_action,
        "execute_action": actions.execute_action,
        "handoff": closing.handoff,
        "respond": closing.respond,
    }
    for name, node in nodes.items():
        graph.add_node(name, _traced(name, node))  # type: ignore[call-overload]
    graph.add_edge(START, "load_context")
    graph.add_edge("load_context", "classify_intent")
    for origin, targets in EDGES.items():
        graph.add_conditional_edges(origin, lambda state: state["next"], targets)
    graph.add_edge("handoff", "respond")
    graph.add_edge("respond", END)
    return graph.compile(checkpointer=checkpointer)
