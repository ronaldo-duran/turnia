# SPDX-License-Identifier: AGPL-3.0-only
"""Who the request is about, and the short registration of new customers."""

from app.brain.base import Understanding
from app.graph.state import JSON, State, say
from app.text import fold, join


def is_vet(state: State) -> bool:
    return bool(state["tenant_context"]["vertical"] == "veterinary")


def no_records(state: State) -> JSON:
    return say(
        state, "No encuentro registros con este número. ¿Quieres agendar una cita?", awaiting="offer_booking", task=None
    )


def pick_subject(state: State, u: Understanding, draft: JSON) -> JSON | None:
    """One of the customer's own profiles, or None if it is not clear which."""
    own = state["subjects"]
    if u.subject and (named := [s for s in own if fold(s["name"]) == fold(u.subject)]):
        draft["subject_id"] = named[0]["id"]
    elif state.get("awaiting") == "subject" and u.option and u.option <= len(own):
        draft["subject_id"] = own[u.option - 1]["id"]
    elif "subject_id" not in draft and len(own) == 1 and not (u.subject and is_vet(state)):
        draft["subject_id"] = own[0]["id"]
    return next((s for s in own if s["id"] == draft.get("subject_id")), None)


def ask_subject(state: State, u: Understanding, draft: JSON, question: str) -> JSON:
    """For requests about existing profiles. Never says whether a name belongs to somebody else."""
    label = state["tenant_context"]["subject_label"]
    names = [s["name"] for s in state["subjects"]]
    if not names:
        return no_records(state)
    if u.subject:
        text = f"No tengo a {u.subject} entre las {label['plural']} de este número. Solo puedo darte información de las tuyas: {join(names)}. {question}"
    else:
        text = f"Con este número tengo a {join(names)}. {question}"
    return say(state, text, awaiting="subject", draft=draft)


def ensure_profile(state: State, u: Understanding, draft: JSON) -> JSON | None:
    """For bookings. Returns the next step while the customer or the profile is not registered."""
    vet = is_vet(state)
    if state.get("contact") is None:
        if u.contact_name:
            draft["contact_name"] = u.contact_name
        return _register(state, u, draft, new_contact=True)
    if not state["subjects"] and not vet:
        assert state["contact"] is not None
        draft["new_subject"] = {"type": "self", "name": state["contact"]["name"]}
        return _confirm_registration(state, draft, new_contact=False)
    if pick_subject(state, u, draft):
        draft.pop("new_subject", None)
        return None
    if u.subject or draft.get("new_subject") or not state["subjects"]:
        return _register(state, u, draft, new_contact=False)
    names = [s["name"] for s in state["subjects"]]
    label = state["tenant_context"]["subject_label"]["singular"]
    text = f"¿Para quién es la cita? Con este número tengo a {join(names)}. Si es otra {label}, dime su nombre."
    return say(state, text, awaiting="subject", draft=draft)


def _register(state: State, u: Understanding, draft: JSON, *, new_contact: bool) -> JSON:
    vet = is_vet(state)
    if vet:
        new = dict(draft.get("new_subject") or {"type": "pet"})
        if u.subject:
            new["name"] = u.subject
        if u.species:
            new["species"] = u.species
        draft["new_subject"] = new
        if new_contact and "contact_name" not in draft and "name" not in new:
            text = "Este número todavía no está registrado. ¿Me dices tu nombre, cómo se llama tu mascota y si es perro o gato?"
            return say(state, text, awaiting="contact_name", draft=draft)
        if new_contact and "contact_name" not in draft:
            return say(
                state,
                "Este número todavía no está registrado. ¿Cuál es tu nombre?",
                awaiting="contact_name",
                draft=draft,
            )
        if "name" not in new:
            return say(state, "¿Cómo se llama tu mascota y es perro o gato?", awaiting="new_subject", draft=draft)
        if "species" not in new:
            return say(state, f"¿{new['name']} es perro o gato?", awaiting="species", draft=draft)
    else:
        if "contact_name" not in draft:
            return say(
                state,
                "Este número todavía no está registrado. ¿Cuál es tu nombre y apellido?",
                awaiting="contact_name",
                draft=draft,
            )
        draft["new_subject"] = {"type": "self", "name": draft["contact_name"]}
    return _confirm_registration(state, draft, new_contact=new_contact)


def _confirm_registration(state: State, draft: JSON, *, new_contact: bool) -> JSON:
    new = draft["new_subject"]
    if new["type"] == "self":
        prompt = f"Voy a guardar tu nombre ({new['name']}) y este número para manejar tus citas. ¿Está bien?"
    elif new_contact:
        prompt = f"Voy a guardar tu nombre ({draft['contact_name']}), este número y los datos de {new['name']} ({new['species']}) para manejar tus citas. ¿Está bien?"
    else:
        prompt = f"Voy a registrar a {new['name']} ({new['species']}) con este número. ¿Está bien?"
    action = {"type": "register", "prompt": prompt, "contact_name": draft.get("contact_name"), "subject": new}
    return {"draft": draft, "awaiting": None, "pending_action": action, "next": "confirm_action"}
