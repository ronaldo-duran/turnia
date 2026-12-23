# SPDX-License-Identifier: AGPL-3.0-only
"""Booking, rescheduling and cancelling. These nodes only prepare the change: confirm_action asks and execute_action writes."""

from datetime import datetime, timedelta

from langgraph.runtime import Runtime

from app.brain.base import Understanding
from app.graph.nodes.profile import ensure_profile, no_records, pick_subject
from app.graph.state import CLEAN, JSON, Deps, State, say, understanding
from app.text import join, money
from app.tools.base import Tools

_OFFER = 5


def _service(state: State, service_id: int) -> JSON:
    service: JSON = next(s for s in state["tenant_context"]["services"] if s["id"] == service_id)
    return service


def _numbered(lines: list[str]) -> str:
    return "\n".join(f"{i}. {line}" for i, line in enumerate(lines, 1))


def _slot_line(slot: JSON) -> str:
    return f"{slot['label']}, con {slot['professional']['name']}"


def _spread(slots: list[JSON]) -> list[JSON]:
    """A useful choice: one professional per time and at most three times per day."""
    chosen: list[JSON] = []
    for slot in slots:
        same_day = [s for s in chosen if s["starts_at"][:10] == slot["starts_at"][:10]]
        if len(same_day) < 3 and all(s["starts_at"] != slot["starts_at"] for s in same_day):
            chosen.append(slot)
    chosen = chosen if len(chosen) >= 3 else slots
    return chosen[:_OFFER]


def _hhmm(starts_at: str) -> str:
    return starts_at[11:16]


def _minutes(hhmm: str) -> int:
    return int(hhmm[:2]) * 60 + int(hhmm[3:])


async def book(state: State, runtime: Runtime[Deps]) -> JSON:
    context = state["tenant_context"]
    u, draft = understanding(state), dict(state.get("draft", {}))

    # Everything said so far is kept, also while the profile is being registered.
    services = context["services"]
    if u.service:
        chosen = next(s["id"] for s in services if s["name"] == u.service)
        if chosen != draft.get("service_id"):
            draft["service_id"] = chosen
            state = {**state, "proposed_slots": []}
    elif state.get("awaiting") == "service" and u.option and u.option <= len(services):
        draft["service_id"] = services[u.option - 1]["id"]
    _remember_time(context, u, draft)

    if step := ensure_profile(state, u, draft):
        return step
    subject = pick_subject(state, u, draft)
    assert subject is not None
    if "service_id" not in draft:
        names = [s["name"] for s in services]
        return say(state, f"¿Qué servicio necesitas?\n{_numbered(names)}", awaiting="service", draft=draft)

    service = _service(state, draft["service_id"])
    who = "" if subject["type"] == "self" else f" para {subject['name']}"
    slot, step = await _choose_slot(state, runtime.context.tools, u, draft, f"{service['name']}{who}")
    if slot is None:
        return step
    prompt = f"Te confirmo los datos:\n{service['name']}{who}\n{_slot_line(slot)}\nValor: {money(service['price'])}\n¿La agendo?"
    return _confirm(
        draft,
        slot,
        {"type": "book", "prompt": prompt, "subject_id": subject["id"], "service_id": service["id"], **_target(slot)},
    )


async def reschedule(state: State, runtime: Runtime[Deps]) -> JSON:
    u, draft = understanding(state), dict(state.get("draft", {}))
    appointment, step = await _choose_appointment(state, runtime.context.tools, u, draft, "cambiar")
    if appointment is None:
        return step
    if _too_late(state, appointment):
        return {"handoff_reason": "policy_exception", "next": "handoff"}
    draft |= {"appointment_id": appointment["id"], "service_id": appointment["service"]["id"]}
    if state.get("awaiting") != "appointment":
        _remember_time(state["tenant_context"], u, draft)
    # Without a preference, the customer keeps the same professional.
    draft.setdefault("professional_id", appointment["professional"]["id"])

    current = f"{appointment['service']['name']} de {appointment['subject']['name']}"
    slot, step = await _choose_slot(
        state, runtime.context.tools, u, draft, f"cambiar {current} ({appointment['label']})", ignore=appointment["id"]
    )
    if slot is None:
        return step
    prompt = (
        f"Te confirmo el cambio:\n{current}\nAntes: {appointment['label']}\nAhora: {_slot_line(slot)}\n¿Hago el cambio?"
    )
    return _confirm(
        draft, slot, {"type": "reschedule", "prompt": prompt, "appointment_id": appointment["id"], **_target(slot)}
    )


async def cancel(state: State, runtime: Runtime[Deps]) -> JSON:
    u, draft = understanding(state), dict(state.get("draft", {}))
    appointment, step = await _choose_appointment(state, runtime.context.tools, u, draft, "cancelar")
    if appointment is None:
        return step
    if _too_late(state, appointment):
        return {"handoff_reason": "policy_exception", "next": "handoff"}
    prompt = f"¿Confirmas que cancele esta cita?\n{describe(appointment)}"
    return {
        "draft": draft,
        "awaiting": None,
        "pending_action": {"type": "cancel", "prompt": prompt, "appointment_id": appointment["id"]},
        "next": "confirm_action",
    }


async def my_appointments(state: State, runtime: Runtime[Deps]) -> JSON:
    contact = state.get("contact")
    if contact is None:
        return no_records(state)
    appointments = await runtime.context.tools.upcoming_appointments(contact["id"])
    if not appointments:
        return say(state, "No tienes citas próximas. ¿Quieres agendar una?", **{**CLEAN, "awaiting": "offer_booking"})
    if len(appointments) == 1:
        return say(state, f"Tienes esta cita:\n{describe(appointments[0])}", **CLEAN)
    return say(state, f"Tienes estas citas:\n{_numbered([describe(a) for a in appointments])}", **CLEAN)


def describe(appointment: JSON) -> str:
    return f"{appointment['service']['name']} de {appointment['subject']['name']}, {appointment['label']}, con {appointment['professional']['name']}"


def _confirm(draft: JSON, slot: JSON, action: JSON) -> JSON:
    # "Better at four" after choosing a slot means the same day.
    draft["date"] = slot["starts_at"][:10]
    return {"draft": draft, "awaiting": None, "pending_action": action, "next": "confirm_action"}


def _target(slot: JSON) -> JSON:
    return {"starts_at": slot["starts_at"], "professional_id": slot["professional"]["id"]}


def _too_late(state: State, appointment: JSON) -> bool:
    limit = timedelta(hours=state["tenant_context"]["policies"]["cancellation_policy_hours"])
    starts_at = datetime.fromisoformat(appointment["starts_at"])
    return starts_at - datetime.now(starts_at.tzinfo) < limit


def _remember_time(context: JSON, u: Understanding, draft: JSON) -> None:
    if u.date and u.date >= context["today"]:
        draft["date"] = u.date
        draft.pop("time", None)
        draft.pop("part_of_day", None)
    if u.part_of_day:
        draft["part_of_day"] = u.part_of_day
        draft.pop("time", None)
    if u.time:
        draft["time"] = u.time
    if u.professional:
        draft["professional_id"] = next(p["id"] for p in context["professionals"] if p["name"] == u.professional)


async def _choose_appointment(
    state: State, tools: Tools, u: Understanding, draft: JSON, verb: str
) -> tuple[JSON | None, JSON]:
    contact = state.get("contact")
    if contact is None:
        return None, no_records(state)
    appointments = await tools.upcoming_appointments(contact["id"])
    if not appointments:
        return None, say(
            state,
            f"No tienes citas próximas para {verb}. ¿Quieres agendar una?",
            **{**CLEAN, "awaiting": "offer_booking"},
        )
    if "appointment_id" in draft and (known := [a for a in appointments if a["id"] == draft["appointment_id"]]):
        return known[0], {}
    if len(appointments) == 1:
        return appointments[0], {}
    if state.get("awaiting") == "appointment" and u.option and u.option <= len(appointments):
        return appointments[u.option - 1], {}
    matches = [
        a
        for a in appointments
        if (not u.subject or a["subject"]["name"] == u.subject) and (not u.service or a["service"]["name"] == u.service)
    ]
    if state.get("awaiting") == "appointment":
        matches = [
            a
            for a in matches
            if (not u.date or a["starts_at"].startswith(u.date)) and (not u.time or _hhmm(a["starts_at"]) == u.time)
        ]
    if len(matches) == 1:
        return matches[0], {}
    if state.get("awaiting") != "appointment":
        # The new date the customer already gave is not lost while they pick.
        _remember_time(state["tenant_context"], u, draft)
    return None, say(
        state,
        f"¿Cuál quieres {verb}?\n{_numbered([describe(a) for a in appointments])}",
        awaiting="appointment",
        draft=draft,
    )


async def _choose_slot(
    state: State, tools: Tools, u: Understanding, draft: JSON, what: str, ignore: int | None = None
) -> tuple[JSON | None, JSON]:
    proposed = state.get("proposed_slots", []) if state.get("awaiting") == "slot" else []
    if u.option and u.option <= len(proposed):
        return proposed[u.option - 1], {}
    if u.time and proposed:
        same = [
            s for s in proposed if _hhmm(s["starts_at"]) == u.time and (not u.date or s["starts_at"].startswith(u.date))
        ]
        if len(same) == 1:
            return same[0], {}
        if not u.date and "date" not in draft and len(days := {s["starts_at"][:10] for s in proposed}) == 1:
            draft["date"] = days.pop()

    async def search(**overrides: object) -> list[JSON]:
        filters: JSON = {
            "professional_id": draft.get("professional_id"),
            "date": draft.get("date"),
            "part_of_day": draft.get("part_of_day"),
            "limit": 20,
        }
        filters |= overrides
        return await tools.availability(draft["service_id"], ignore_appointment_id=ignore, **filters)

    notice = ""
    time: str | None = draft.get("time")
    wanted = _minutes(time) if time else 0
    if time:
        slots = await search(part_of_day="morning" if time < "12:00" else "afternoon")
        exact = [s for s in slots if _hhmm(s["starts_at"]) == time]
        if exact and "date" in draft:
            return exact[0], {}
        if exact:
            slots = exact[:_OFFER]
        else:
            notice = "A esa hora no tengo espacio. "
            slots = sorted(
                sorted(slots, key=lambda s: abs(_minutes(_hhmm(s["starts_at"])) - wanted))[:_OFFER],
                key=lambda s: s["starts_at"],
            )
        slots = slots or _spread(await search(part_of_day=None))
    else:
        slots = await search()
    if not slots and draft.get("part_of_day"):
        notice = "En esa jornada no tengo espacio. "
        slots = await search(part_of_day=None)
    if not slots and draft.get("date"):
        notice = "Ese día no tengo espacio. Lo más cercano es esto. "
        time, slots = None, await search(date=None, part_of_day=None)
    if not slots and draft.get("professional_id"):
        notice = "Con ese profesional no tengo espacio. Con otra persona del equipo sí. "
        time, slots = None, await search(professional_id=None, date=None, part_of_day=None)
        draft.pop("professional_id")
    if not slots:
        return None, say(
            state,
            "No tengo horarios libres para ese servicio en los próximos días. ¿Quieres que un asesor te ayude?",
            **{**CLEAN, "awaiting": "offer_handoff"},
        )

    if not time:
        slots = _spread(slots) if "date" not in draft else slots[:_OFFER]
    # A rejected time must not filter the next answer.
    draft.pop("time", None)
    names = join(list(dict.fromkeys(s["professional"]["name"] for s in slots)))
    same_professional = len({s["professional"]["id"] for s in slots}) == 1
    lines = [s["label"] if same_professional else _slot_line(s) for s in slots]
    intro = f"{notice}Horarios para {what}" + (f", con {names}:" if same_professional else ":")
    return None, say(
        state,
        f"{intro}\n{_numbered(lines)}\n¿Cuál prefieres? También puedes decirme otro día.",
        awaiting="slot",
        draft=draft,
        proposed_slots=slots,
    )
