# SPDX-License-Identifier: AGPL-3.0-only
import logging

from langchain_core.messages import AIMessage
from langgraph.runtime import Runtime

from app.backend import BackendError, BackendUnavailable
from app.graph.state import CLEAN, JSON, Deps, State, turn_context

log = logging.getLogger(__name__)

REASONS = {
    "user_request": "pidió hablar con una persona",
    "keyword": "usó una palabra que el negocio marcó para atención humana",
    "emergency": "posible urgencia de salud",
    "clinical_question": "pregunta clínica que el agente no responde",
    "complaint": "queja, cobro o pago",
    "policy_exception": "pide un cambio fuera de la política de cancelación",
    "failed_attempts": "el agente no logró entender la solicitud",
    "no_availability": "no hay horarios disponibles",
    "technical_error": "falla técnica",
}


def customer_message(reason: str, context: JSON) -> str:
    vet = context["vertical"] == "veterinary"
    if reason == "emergency" and vet:
        return (
            "Siento mucho lo que está pasando. Puede ser una urgencia: lleva a tu mascota ya mismo al servicio de urgencias veterinarias más cercano, sin esperar respuesta por aquí. "
            "Le estoy avisando a una persona del equipo."
        )
    if reason == "emergency":
        return (
            "Siento mucho lo que está pasando. Si hay riesgo para la salud, llama ya a la línea de emergencias de tu ciudad o ve al centro médico más cercano. "
            "Le estoy avisando a una persona del equipo."
        )
    if reason == "clinical_question" and vet:
        return (
            "Eso lo debe responder un veterinario, así que le paso tu mensaje a una persona del equipo. "
            "Si ves que empeora o te preocupa, no esperes: acude a urgencias veterinarias."
        )
    if reason == "clinical_question":
        return "Eso lo debe responder un profesional de la salud. Le paso tu mensaje a una persona del equipo."
    if reason == "policy_exception":
        hours = context["policies"]["cancellation_policy_hours"]
        return f"Los cambios y cancelaciones se hacen hasta {hours} horas antes de la cita. Le paso tu caso a una persona del equipo para que lo revise."
    if reason == "complaint":
        return "Lamento lo que pasó. Le paso tu caso a una persona del equipo para que lo revise contigo."
    if reason == "failed_attempts":
        return "Creo que no te estoy entendiendo bien. Te paso con una persona del equipo para que te ayude."
    if reason == "technical_error":
        return "Tengo un problema para consultar el sistema. Te paso con una persona del equipo para que te ayude."
    return "Claro. Te paso con una persona del equipo, que te responde por este mismo chat."


def handoff_header(state: State, reason: str) -> str:
    contact = state.get("contact")
    subjects = ", ".join(s["name"] for s in state.get("subjects", []))
    lines = [f"Motivo: {REASONS[reason]}.", f"Cliente: {contact['name'] if contact else 'sin registrar'}."]
    if subjects and state["tenant_context"]["vertical"] == "veterinary":
        lines.append(f"Mascotas: {subjects}.")
    if state.get("task"):
        lines.append(f"Estaba en: {state['task']}.")
    return "\n".join(lines)


async def handoff(state: State, runtime: Runtime[Deps]) -> JSON:
    """Tells the customer, writes the summary and registers the case. The channel does the reassignment."""
    deps = runtime.context
    reason = state.get("handoff_reason") or "user_request"
    context = turn_context(state)
    summary = f"{handoff_header(state, reason)}\n{await deps.brain.summarize(context.history, context)}"
    try:
        await deps.tools.register_handoff(reason, summary, state.get("external_conversation_id"))
    except (BackendError, BackendUnavailable):
        # The person must still get the conversation, even if the panel does not list it.
        log.error("handoff not registered in the backend")
    return {
        **CLEAN,
        "intent": "handoff",
        "escalate": True,
        "handoff_reason": reason,
        "summary": summary,
        "failed_attempts": 0,
        "notice": "",
        "literal": True,
        "reply": customer_message(reason, state["tenant_context"]),
        "next": "respond",
    }


async def respond(state: State, runtime: Runtime[Deps]) -> JSON:
    text = state["reply"]
    if not state.get("literal", True):
        text = await runtime.context.brain.rephrase(text, turn_context(state))
    return {"reply": text, "messages": [AIMessage(text)]}
