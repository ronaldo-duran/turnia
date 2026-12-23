# SPDX-License-Identifier: AGPL-3.0-only
"""The only path to a write: confirm_action asks, execute_action does it."""

from langchain_core.messages import AIMessage, AnyMessage, HumanMessage
from langgraph.runtime import Runtime
from langgraph.types import interrupt

from app.backend import BackendError
from app.graph.nodes.appointments import describe
from app.graph.nodes.understand import interpret, route
from app.graph.state import CLEAN, JSON, Deps, State, say

_TASK_OF = {
    "register": "book",
    "book": "book",
    "reschedule": "reschedule",
    "cancel": "cancel",
    "record_share": "record_share",
}


async def confirm_action(state: State, runtime: Runtime[Deps]) -> JSON:
    """Pauses the graph until the customer answers. Nothing before interrupt() may have side effects: the node runs again on resume."""
    action = state["pending_action"]
    assert action is not None
    preface = action.get("preface")
    prompt = f"{preface}\n\n{action['prompt']}" if preface else action["prompt"]
    if notice := state.get("notice"):
        prompt = f"{notice}\n\n{prompt}"
    text = str(interrupt({"text": prompt, "action": action["type"]}))

    deps = runtime.context
    messages: list[AnyMessage] = [AIMessage(prompt), HumanMessage(text)]
    waiting: State = {
        **state,
        "awaiting": "confirmation",
        "messages": [*state["messages"], *messages],
        "task": None,
        "notice": "",
    }
    u, forced = await interpret(waiting, deps, text)
    base: JSON = {"messages": messages, "notice": ""}
    if u is None:
        if forced["next"] == "handoff":
            return {**base, **forced, "pending_action": None}
        # An attempt to change the rules is answered, and the question stays open.
        return {**base, "pending_action": {**action, "preface": forced["reply"]}, "next": "confirm_action"}
    task = _TASK_OF[action["type"]]
    base |= {
        "intent": task if u.intent in ("other", "smalltalk") else u.intent,
        "understanding": u.model_dump(exclude_none=True),
    }

    # A model often repeats the service being booked. Only a different one is a change.
    chosen = next((v["name"] for v in state["tenant_context"]["services"] if v["id"] == action.get("service_id")), None)
    other_service = action["type"] == "book" and u.service not in (None, chosen)
    wants_other_time = bool(u.date or u.time or u.part_of_day or u.professional or other_service) and action[
        "type"
    ] in ("book", "reschedule")
    if u.answer == "yes" and not (wants_other_time and u.intent == "reschedule"):
        return {**base, "pending_action": {**action, "evidence": text}, "failed_attempts": 0, "next": "execute_action"}
    if wants_other_time and u.intent != "faq":
        return {
            **base,
            "pending_action": None,
            "awaiting": None,
            "proposed_slots": [],
            "failed_attempts": 0,
            "next": task,
        }
    if (
        action["type"] in ("register", "record_share")
        and u.answer != "no"
        and (u.contact_name or u.subject or u.species or u.recipient_name or u.recipient_email or u.recipient_phone)
    ):
        return {**base, "pending_action": None, "awaiting": None, "failed_attempts": 0, "next": task}
    if u.answer == "no" or (u.intent == "cancel" and action["type"] != "cancel"):
        return {**base, **say(state, _declined(action["type"]), failed_attempts=0, **CLEAN), "notice": ""}
    if u.intent == "faq":
        return {**base, "next": "faq_rag"}
    if u.intent not in ("other", "smalltalk", task):
        # The customer moved on to another request.
        return {
            **base,
            "pending_action": None,
            **route({**state, "task": None, "awaiting": None}, u, deps.settings.max_failed_attempts),
        }
    failed = state.get("failed_attempts", 0) + 1
    if failed >= deps.settings.max_failed_attempts:
        return {
            **base,
            "pending_action": None,
            "failed_attempts": failed,
            "handoff_reason": "failed_attempts",
            "next": "handoff",
        }
    return {
        **base,
        "failed_attempts": failed,
        "pending_action": {**action, "preface": "Necesito un sí o un no para continuar."},
        "next": "confirm_action",
    }


def _declined(type_: str) -> str:
    return {
        "register": "De acuerdo, no guardo tus datos. Sin ellos no puedo agendar. Si prefieres, puedes pedir un asesor.",
        "book": "De acuerdo, no la agendo. Si quieres otro horario, dime qué día te sirve.",
        "reschedule": "De acuerdo, tu cita queda como estaba.",
        "cancel": "De acuerdo, tu cita sigue en pie.",
        "record_share": "De acuerdo, no registro la solicitud. No se enviará nada.",
    }[type_]


async def execute_action(state: State, runtime: Runtime[Deps]) -> JSON:
    action, tools = state["pending_action"], runtime.context.tools
    assert action is not None
    done: JSON = {"pending_action": None}
    try:
        if action["type"] == "register":
            contact = state.get("contact") or await tools.create_contact(action["contact_name"])
            new = action["subject"]
            subject = await tools.create_subject(contact["id"], new["type"], new["name"], new.get("species"))
            draft = {k: v for k, v in state.get("draft", {}).items() if k not in ("contact_name", "new_subject")} | {
                "subject_id": subject["id"]
            }
            return {
                **done,
                "contact": {"id": contact["id"], "name": contact["name"]},
                "subjects": [*state["subjects"], subject],
                "draft": draft,
                "understanding": None,
                "notice": "Listo, ya quedaste en el sistema.",
                "next": "book",
            }

        owner = state["contact"]
        assert owner is not None
        if action["type"] == "book":
            created = await tools.create_appointment(
                owner["id"], action["subject_id"], action["service_id"], action["professional_id"], action["starts_at"]
            )
            # The customer has just said yes, so the clinic does not have to ask again.
            booked = await tools.confirm_appointment(owner["id"], created["id"])
            hours = state["tenant_context"]["policies"]["cancellation_policy_hours"]
            return {
                **done,
                **say(
                    state,
                    f"Tu cita quedó agendada:\n{describe(booked)}\nPuedes cambiarla o cancelarla hasta {hours} horas antes.",
                    **CLEAN,
                ),
            }
        if action["type"] == "reschedule":
            moved = await tools.reschedule_appointment(
                owner["id"], action["appointment_id"], action["starts_at"], action["professional_id"]
            )
            return {**done, **say(state, f"Tu cita quedó cambiada:\n{describe(moved)}", **CLEAN)}
        if action["type"] == "cancel":
            cancelled = await tools.cancel_appointment(owner["id"], action["appointment_id"])
            return {**done, **say(state, f"Tu cita quedó cancelada:\n{describe(cancelled)}", **CLEAN)}

        evidence = f"Pregunta: {action['prompt']}\nRespuesta: {action['evidence']}"
        await tools.request_record_share(owner["id"], action["subject_id"], action["recipient"], evidence)
        text = (
            f"Registré tu autorización. El equipo de {state['tenant_context']['name']} va a revisar la solicitud y se encarga del envío a {action['recipient']['name']}. "
            "Si es urgente, escribe «asesor» y te atiende una persona."
        )
        return {**done, **say(state, text, **CLEAN)}
    except BackendError as error:
        return {**done, **_failed(state, action, error)}


def _failed(state: State, action: JSON, error: BackendError) -> JSON:
    if error.code == "slot_unavailable":
        draft = {k: v for k, v in state.get("draft", {}).items() if k != "time"}
        return {
            "draft": draft,
            "proposed_slots": [],
            "awaiting": None,
            "understanding": None,
            "notice": "Ese horario se acaba de ocupar.",
            "next": _TASK_OF[action["type"]],
        }
    if error.code == "cancellation_policy":
        return {"handoff_reason": "policy_exception", "next": "handoff"}
    if error.code in ("not_found", "appointment_not_active"):
        return say(state, "Esa cita ya no está activa. ¿Te ayudo con algo más?", **CLEAN)
    return {"handoff_reason": "technical_error", "next": "handoff"}
