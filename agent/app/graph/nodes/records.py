# SPDX-License-Identifier: AGPL-3.0-only
"""What the customer may know about their own profiles, and the request to share a clinical history."""

from datetime import date

from langgraph.runtime import Runtime

from app.graph.nodes.profile import ask_subject, is_vet, no_records, pick_subject
from app.graph.state import CLEAN, JSON, Deps, State, say, understanding
from app.text import MONTHS, join


def day(iso: str) -> str:
    d = date.fromisoformat(iso)
    return f"{d.day} de {MONTHS[d.month - 1]} de {d.year}"


async def history(state: State, runtime: Runtime[Deps]) -> JSON:
    contact = state.get("contact")
    if contact is None:
        return no_records(state)
    u, draft = understanding(state), dict(state.get("draft", {}))
    subject = pick_subject(state, u, draft)
    if u.asks_clinical_record and state["tenant_context"]["clinical_records_enabled"]:
        text = (
            "La historia clínica es reservada y no la puedo mostrar por chat. "
            "Si otra clínica la necesita, puedo registrar tu autorización para que el equipo la envíe. ¿Quieres hacerlo?"
        )
        return say(state, text, **{**CLEAN, "awaiting": "offer_share", "draft": draft})
    if subject is None:
        return ask_subject(state, u, draft, "¿De cuál necesitas información?")
    summary = await runtime.context.tools.subject_summary(contact["id"], subject["id"])
    return say(state, _vet_summary(summary) if is_vet(state) else _service_summary(summary), literal=False, **CLEAN)


def _vet_summary(summary: JSON) -> str:
    lines = [f"Esto es lo que tengo de {summary['name']}:"]
    for v in summary["vaccinations"]:
        due = f", próxima dosis el {day(v['next_due_at'])}" if v["next_due_at"] else ""
        lines.append(f"- {v['vaccine']}: aplicada el {day(v['applied_at'])}{due}")
    if len(lines) == 1:
        lines.append("- Sin vacunas registradas")
    lines.append(
        f"- Última visita: {day(summary['last_visit_date'])}"
        if summary["last_visit_date"]
        else "- Sin visitas registradas"
    )
    return "\n".join(lines)


def _service_summary(summary: JSON) -> str:
    if not summary["services"]:
        return "Todavía no tengo servicios registrados a tu nombre."
    return "Estos son tus últimos servicios:\n" + "\n".join(
        f"- {s['summary']}, {day(s['date'])}, con {s['professional']}" for s in summary["services"]
    )


async def reminders(state: State, runtime: Runtime[Deps]) -> JSON:
    contact = state.get("contact")
    if contact is None:
        return no_records(state)
    u, draft = understanding(state), dict(state.get("draft", {}))
    subjects = state["subjects"]
    if u.subject:
        subject = pick_subject(state, u, draft)
        if subject is None:
            return ask_subject(state, u, draft, "¿De cuál quieres los recordatorios?")
        subjects = [subject]
    lines = []
    for subject in subjects:
        for item in await runtime.context.tools.reminders(contact["id"], subject["id"]):
            who = "" if subject["type"] == "self" else f"{subject['name']}: "
            lines.append(f"- {who}{item['description']}, {day(item['due_date'])}")
    if not lines:
        return say(state, "No tienes recordatorios pendientes.", **CLEAN)
    return say(
        state,
        "Tienes esto pendiente:\n" + "\n".join(lines) + "\n¿Quieres agendar una cita?",
        **{**CLEAN, "awaiting": "offer_booking"},
    )


async def record_share(state: State, runtime: Runtime[Deps]) -> JSON:
    """Collects who authorizes, what and to whom. The clinic reviews the request and sends the file."""
    if not state["tenant_context"]["clinical_records_enabled"]:
        return say(
            state,
            "Aquí no manejamos historia clínica. ¿Te ayudo con una cita?",
            **{**CLEAN, "awaiting": "offer_booking"},
        )
    if state.get("contact") is None:
        text = "Solo el responsable registrado puede autorizar ese envío, y este número no está registrado. ¿Quieres que te atienda un asesor?"
        return say(state, text, **{**CLEAN, "awaiting": "offer_handoff"})
    u, draft = understanding(state), dict(state.get("draft", {}))
    subject = pick_subject(state, u, draft)
    recipient = dict(draft.get("recipient", {}))
    for key, value in (("name", u.recipient_name), ("email", u.recipient_email), ("phone", u.recipient_phone)):
        if value:
            recipient[key] = value
    draft["recipient"] = recipient
    if subject is None:
        return ask_subject(state, u, draft, "¿De cuál es la historia clínica?")
    if "name" not in recipient:
        return say(
            state,
            "¿A qué clínica o veterinario hay que enviarla? Dime el nombre y su correo o teléfono.",
            awaiting="recipient",
            draft=draft,
        )
    if not recipient.get("email") and not recipient.get("phone"):
        return say(
            state, f"¿Cuál es el correo o el teléfono de {recipient['name']}?", awaiting="recipient", draft=draft
        )
    where = join([recipient[k] for k in ("email", "phone") if recipient.get(k)])
    prompt = (
        f"¿Autorizas a {state['tenant_context']['name']} a enviar la historia clínica completa de {subject['name']} a {recipient['name']} ({where})? "
        "Responde «sí, autorizo» para registrar la solicitud."
    )
    action = {
        "type": "record_share",
        "prompt": prompt,
        "subject_id": subject["id"],
        "subject_name": subject["name"],
        "recipient": recipient,
    }
    return {"draft": draft, "awaiting": None, "pending_action": action, "next": "confirm_action"}
