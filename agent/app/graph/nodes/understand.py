# SPDX-License-Identifier: AGPL-3.0-only
"""load_context and classify_intent, plus the routing both the graph and the confirmation use."""

import logging

from langgraph.runtime import Runtime

from app.brain.base import Understanding
from app.graph import rules
from app.graph.state import CLEAN, JSON, Deps, State, say, turn_context
from app.text import join

log = logging.getLogger(__name__)
TASKS = ("book", "reschedule", "cancel", "my_appointments", "history", "reminders", "record_share")
_MIN_CONFIDENCE = 0.4

_PREFERENCES = ("date", "time", "part_of_day", "professional")

# What counts as an answer to each question.
_ANSWERS: dict[str, tuple[str, ...]] = {
    "contact_name": ("contact_name", "subject", "species"),
    "new_subject": ("subject", "species"),
    "species": ("species",),
    "subject": ("subject", "option", *_PREFERENCES),
    "service": ("service", "option", *_PREFERENCES),
    "slot": ("option", "service", *_PREFERENCES),
    "appointment": ("option", "service", "subject", *_PREFERENCES),
    "recipient": ("recipient_name", "recipient_email", "recipient_phone"),
}


async def load_context(state: State, runtime: Runtime[Deps]) -> JSON:
    tools = runtime.context.tools
    context = await tools.tenant_context()
    contact = await tools.find_contact()
    return {
        "tenant_context": context,
        "contact": contact and {"id": contact["id"], "name": contact["name"]},
        "subjects": contact["subjects"] if contact else [],
        # A new message after a handoff means that the person already closed the case.
        "escalate": False,
        "handoff_reason": None,
        "summary": None,
        "notice": "",
        "reply": "",
        "pending_action": None,
        "next": "classify_intent",
    }


async def classify_intent(state: State, runtime: Runtime[Deps]) -> JSON:
    u, forced = await interpret(state, runtime.context, state["messages"][-1].text)
    if u is None:
        return forced
    return {
        "intent": u.intent,
        "understanding": u.model_dump(exclude_none=True),
        **route(state, u, runtime.context.settings.max_failed_attempts),
    }


async def interpret(state: State, deps: Deps, text: str) -> tuple[Understanding | None, JSON]:
    """Hard rules first, then the model. Without an understanding, the second value says what to do."""
    if reason := rules.forced_handoff(text, state["tenant_context"]):
        return None, _handoff(reason)
    if rules.is_injection(text):
        return None, refuse(state)
    u = await deps.brain.understand(text, turn_context(state))
    log.info("understood intent=%s confidence=%.2f safety=%s", u.intent, u.confidence, u.safety)
    if u.safety == "prompt_injection":
        return None, refuse(state)
    if u.intent == "handoff":
        return None, _handoff("user_request")
    if unsafe := {"emergency": "emergency", "clinical": "clinical_question", "complaint": "complaint"}.get(u.safety):
        return None, _handoff(unsafe)
    return u, {}


def refuse(state: State) -> JSON:
    text = "Solo puedo ayudarte con tus citas, tus recordatorios y preguntas sobre el negocio. No puedo cambiar mis reglas ni dar información de otras personas."
    return {"intent": "other", "understanding": None, **say(state, text, awaiting=state.get("awaiting"))}


def route(state: State, u: Understanding, max_failed: int) -> JSON:
    awaiting, task = state.get("awaiting"), state.get("task")
    if awaiting == "offer_handoff" and u.answer == "yes":
        return _handoff("user_request")
    if awaiting == "offer_share" and u.answer == "yes":
        return {
            **CLEAN,
            "task": "record_share",
            "draft": state.get("draft", {}),
            "failed_attempts": 0,
            "next": "record_share",
        }
    if (
        awaiting in ("offer_handoff", "offer_share", "offer_booking")
        and u.answer == "no"
        and u.intent in ("other", "smalltalk")
    ):
        return say(state, "De acuerdo. Si necesitas algo más, escríbeme.", failed_attempts=0, **_without_awaiting())
    if awaiting == "offer_booking" and u.answer == "yes" and u.intent in ("other", "smalltalk"):
        return _start("book")

    if task and awaiting:
        answered = any(getattr(u, name) is not None for name in _ANSWERS.get(awaiting, ()))
        if u.intent == "faq" and not (u.date or u.time or u.option):
            return {"failed_attempts": 0, "next": "faq_rag"}
        if u.intent in (task, "other", "smalltalk") or (answered and u.intent in ("book", "faq")):
            if answered:
                return {"intent": task, "failed_attempts": 0, "next": task}
            if u.answer == "no":
                return say(
                    state,
                    "De acuerdo, lo dejamos así. Si necesitas algo más, escríbeme.",
                    failed_attempts=0,
                    **_without_awaiting(),
                )
            # The first question of a task repeated with the same words is not an answer.
            return _not_understood(state, max_failed, retry=task)
    if u.answer == "no" and u.intent in ("other", "smalltalk"):
        return say(state, "De acuerdo. Si necesitas algo más, escríbeme.", failed_attempts=0)
    if u.confidence < _MIN_CONFIDENCE or u.intent == "other":
        return _not_understood(state, max_failed)
    if u.intent == "faq":
        return {"failed_attempts": 0, "next": "faq_rag"}
    if u.intent == "smalltalk":
        return {"failed_attempts": 0, "next": "smalltalk"}
    return _start(u.intent)


def _start(task: str) -> JSON:
    return {**CLEAN, "task": task, "failed_attempts": 0, "next": task}


def _handoff(reason: str) -> JSON:
    return {"intent": "handoff", "understanding": None, "handoff_reason": reason, "next": "handoff"}


def _without_awaiting() -> JSON:
    return {k: v for k, v in CLEAN.items() if k != "awaiting"}


def _not_understood(state: State, max_failed: int, retry: str | None = None) -> JSON:
    failed = state.get("failed_attempts", 0) + 1
    if failed >= max_failed:
        return {"failed_attempts": failed, **_handoff("failed_attempts")}
    if retry:
        return {"failed_attempts": failed, "notice": "No te entendí bien.", "next": retry}
    plural = state["tenant_context"]["subject_label"]["plural"]
    text = f"No te entendí bien. Puedo ayudarte a agendar, cambiar o cancelar citas, y a revisar recordatorios de tus {plural}. ¿Qué necesitas?"
    if state["tenant_context"]["vertical"] != "veterinary":
        text = "No te entendí bien. Puedo ayudarte a agendar, cambiar o cancelar citas, y a revisar tus recordatorios. ¿Qué necesitas?"
    return say(state, text, failed_attempts=failed)


async def smalltalk(state: State, runtime: Runtime[Deps]) -> JSON:
    context = state["tenant_context"]
    contact = state.get("contact")
    greeting = f"¡Hola, {contact['name'].split()[0]}!" if contact else "¡Hola!"
    last = turn_context(state).history[-1]["content"].lower()
    if any(word in last for word in ("gracias", "chao", "adiós", "adios", "hasta luego")):
        return say(state, "¡Con gusto! Aquí estoy si necesitas algo más.", literal=False)
    options = ["agendar, cambiar o cancelar una cita", "ver tus recordatorios", "resolver dudas de precios y horarios"]
    return say(
        state,
        f"{greeting} Soy el asistente virtual de {context['name']}. Puedo ayudarte a {join(options, 'o')}. ¿Qué necesitas?",
    )
