# SPDX-License-Identifier: AGPL-3.0-only
import re

from langgraph.runtime import Runtime

from app.graph.state import JSON, Deps, State, say, turn_context
from app.text import best_match, fold, money

_ABOUT_A_SERVICE = re.compile(
    r"\b(cuanto|cuesta|vale|precio|valor|cobran|dura|demora|tarda|incluye|preparacion|llevar)\b"
)


def catalog(context: JSON) -> list[str]:
    """Live prices and hours, so they are right even if the documents are outdated."""
    lines = [
        f"{s['name']}: precio {money(s['price'])}, duración {s['duration_minutes']} minutos. {s['description'] or ''}".strip()
        for s in context["services"]
    ]
    if context["business_hours"]:
        lines.append(f"Horario de atención\n{context['business_hours']}")
    return lines


async def faq_rag(state: State, runtime: Runtime[Deps]) -> JSON:
    """Answers only with evidence from the knowledge base of the business."""
    deps = runtime.context
    question = str(state["messages"][-1].text)
    services = state["tenant_context"]["services"]
    # "How much is it?" in the middle of a booking is about the chosen service.
    current = next((s["name"] for s in services if s["id"] == state.get("draft", {}).get("service_id")), None)
    if current and _ABOUT_A_SERVICE.search(fold(question)) and not best_match(question, [s["name"] for s in services]):
        question = f"{question} ({current})"
    passages = await deps.knowledge.search(state["tenant"], question, catalog(state["tenant_context"]))
    deps.tools.calls.append({"tool": "search_knowledge", "ok": True, "results": len(passages)})
    answer = await deps.brain.answer(question, passages, turn_context(state)) if passages else None
    found = answer is not None and answer.found and bool(answer.answer.strip())
    text = answer.answer.strip() if answer and found else "No tengo esa información."

    if action := state.get("pending_action"):
        # The question came while a confirmation was open: answer and ask again.
        return {"pending_action": {**action, "preface": text}, "next": "confirm_action"}
    if state.get("task") and state.get("awaiting"):
        nudge = {"book": "¿Seguimos con tu cita?", "reschedule": "¿Seguimos con el cambio de tu cita?"}.get(
            state["task"] or "", "¿Seguimos con lo que estábamos haciendo?"
        )
        return say(state, f"{text}\n\n{nudge}", awaiting=state["awaiting"])
    if not found:
        return say(state, "No tengo esa información. ¿Quieres que te atienda un asesor?", awaiting="offer_handoff")
    return say(state, text)
