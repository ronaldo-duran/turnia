# SPDX-License-Identifier: AGPL-3.0-only
"""Deterministic brain. It powers the tests, the demo without keys and the fallback when the model fails."""

import re

from app.brain.base import FaqAnswer, Intent, TurnContext, Understanding
from app.text import best_match, fold, keywords, parse_date, parse_option, parse_part_of_day, parse_time

_YES = re.compile(
    r"^(si|sip|claro|dale|listo|ok|okay|vale|correcto|confirmo|confirmado|de acuerdo|perfecto|autorizo|esta bien|asi esta bien|por favor si|hagale|de una|exacto)\b"
)
_NO = re.compile(r"^(no\b|mejor no|olvidalo|dejalo asi|ya no|nada mas|tampoco)")
_EMAIL = re.compile(r"[\w.+-]+@[\w-]+(?:\.[\w-]+)+")
_PHONE = re.compile(r"\+?\d[\d ]{6,14}\d")

_SHARE = r"envi\w*|manden|mandar\w*|mande\w*|compart\w*|remit\w*|pas(?:ar|en|e)\w*|traslad\w*"
_RECORD = r"historia clinica|historial clinico|historia medica|expediente|registros? clinicos?|historia completa"
# Order matters: the first match wins.
_INTENTS: list[tuple[Intent, str]] = [
    (
        "record_share",
        rf"(?:{_SHARE}).*(?:{_RECORD}|historia)|(?:{_RECORD}).*(?:{_SHARE}|otra clinica|otro veterinario)",
    ),
    ("history", rf"{_RECORD}|diagnostic\w*|formula medica|resultados? de"),
    ("cancel", r"\b(cancel\w*|anul\w*)|no (?:puedo|podemos|voy a poder) (?:ir|asistir|llegar)"),
    (
        "reschedule",
        r"\b(reprogram\w*|reagend\w*|aplaz\w*|posponer)|\b(mover|cambiar|correr|pasar|cambio|cambiarla|moverla)\b.*\b(cita|turno|hora|dia|fecha|lunes|martes|miercoles|jueves|viernes|sabado)",
    ),
    (
        "my_appointments",
        r"\b(mis?|proximas?|que) citas?\b|\b(tengo|tenemos)\b.*\bcitas?\b|cuando (es|tengo|tenemos|era)\b.*\bcitas?",
    ),
    (
        "reminders",
        r"recordatorio\w*|pendientes?\b|\ble toca\b|\bme toca\b|proxim[ao] (vacuna|refuerzo|retoque)|refuerzo",
    ),
    (
        "faq",
        r"cuant[oa]s? (cuesta|vale|cobran|dura|demora|tarda|sale|es el)|\bprecios?\b|\bvalor\b|\bdonde\b|direccion|ubicad\w*|\babren\b|\bcierran\b|\babiert\w*|parqueadero|\bpagar\b|\bpagos?\b|tarjeta|politica|que (debo|tengo que|hay que) llevar|atienden|\bmenores\b|acompanante|incluye|\bofrecen\b|\btienen (servicio|guarderia|domicilio)|\bhacen\b|\bvenden\b|garantia|domicilio",
    ),
    (
        "history",
        r"historial|ultim[ao]s? (vez|visita|servicio|color|corte|vacuna)|que (me hicieron|me hice|vacunas)|vacunas (tiene|de)|carne\b|que servicios me|informacion de|datos de|\bcolor me (hicieron|puse)",
    ),
    (
        "book",
        r"\b(agend\w*|reserv\w*|apart\w*|program\w*|separ(?:ar|ame))\b|\b(cita|turno|cupo|espacio)\b|disponib\w*|que horarios?",
    ),
    (
        "smalltalk",
        r"^(hola|buen[oa]s|buen dia|hey|gracias|muchas gracias|listo gracias|chao|adios|hasta luego|que tal|como estas)\b",
    ),
]
_NAME_LEAD = re.compile(r"\b(?:me llamo|mi nombre es|soy)\s+([a-zñáéíóúü]+(?:\s+[a-zñáéíóúü]+){0,3})", re.IGNORECASE)
_PET_LEAD = re.compile(
    r"\b(?:se llama|mi (?:perr\w*|gat\w*|mascota)(?: se llama| es)?|llamad[oa]|para|de|tiene|tuvo)\s+([A-ZÁÉÍÓÚÑ][a-zñáéíóúü]+)"
)
_RECIPIENT = re.compile(
    r"\b(?:a|para) (?:la |el |al )?((?:cl[ií]nica|centro|hospital|veterinari[ao]|consultorio|dra?\.?|doctora?)\s+[^,.;@\n]+?)(?=\s*(?:,|;|\.|$|\bcorreo\b|\bemail\b|\bal correo\b|\bsu correo\b|\bel correo\b|[\w.+-]+@))",
    re.IGNORECASE,
)
_NAME_BREAK = re.compile(r"\s+(?:y|mi|con|tengo|quiero|para|de)\b.*$", re.IGNORECASE)


class RuleBrain:
    async def understand(self, text: str, context: TurnContext) -> Understanding:
        t = fold(text)
        found = Understanding(intent="other", confidence=0.3)
        self._entities(found, text, t, context)
        for intent, pattern in _INTENTS:
            if re.search(pattern, t):
                found.intent, found.confidence = intent, 0.9
                break
        if found.intent == "faq" and re.search(r"\bhorarios?\b|disponib", t) and (found.date or found.service):
            found.intent = "book"
        if (
            found.intent in ("other", "smalltalk")
            and (found.service or re.search(r"\bquiero (ir|llevar)", t))
            and context.awaiting is None
        ):
            found.intent, found.confidence = "book", 0.7
        if found.intent == "other" and re.search(r"\bhorarios?\b", t):
            found.intent, found.confidence = "faq", 0.8
        if found.intent == "other" and "?" in text and context.awaiting is None:
            found.intent, found.confidence = "faq", 0.5
        found.asks_clinical_record = found.intent == "history" and bool(
            re.search(rf"{_RECORD}|diagnostic|formula medica|resultado|tratamiento", t)
        )
        return found

    def _entities(self, found: Understanding, text: str, t: str, context: TurnContext) -> None:
        found.service = best_match(text, context.services)
        found.professional = next(
            (
                p
                for p in context.professionals
                if re.search(rf"\b(con|doctora?|dra?\.?) {re.escape(fold(p).split()[0])}\b", t)
            ),
            None,
        )
        parsed = parse_date(text, context.today)
        found.date = parsed.isoformat() if parsed else None
        found.part_of_day = parse_part_of_day(text)  # type: ignore[assignment]
        found.time = parse_time(text)
        found.option = parse_option(text)
        found.answer = "yes" if _YES.search(t) else "no" if _NO.search(t) else None
        found.subject = next((s for s in context.subjects if re.search(rf"\b{re.escape(fold(s))}\b", t)), None)
        found.species = (
            "perro" if re.search(r"\bperr\w*|\bcachorr\w*", t) else "gato" if re.search(r"\bgat\w*", t) else None
        )
        if match := _NAME_LEAD.search(text):
            found.contact_name = _NAME_BREAK.sub("", match[1]).strip().title()
        if (
            found.subject is None
            and context.is_vet
            and (match := _PET_LEAD.search(text))
            and not best_match(match[1], context.services)
        ):
            found.subject = match[1]
        if context.awaiting in ("contact_name", "new_subject", "species"):
            self._registration(found, text, context)
        if context.awaiting == "recipient" or re.search(rf"{_RECORD}", t):
            self._recipient(found, text, context)

    @staticmethod
    def _registration(found: Understanding, text: str, context: TurnContext) -> None:
        """Answers such as "Ana Ruiz, y mi perro es Toby"."""
        parts = [p.strip(" .!") for p in re.split(r",|;|\n| y ", text) if p.strip(" .!")]
        plain = [
            p
            for p in parts
            if re.fullmatch(r"[A-Za-zÁÉÍÓÚÑÜáéíóúñü]+(?: [A-Za-zÁÉÍÓÚÑÜáéíóúñü]+){0,3}", p)
            and not re.search(r"\b(perr|gat|mascota|es|hola)\w*\b", fold(p))
        ]
        plain = [p for p in plain if not _YES.search(fold(p)) and not _NO.search(fold(p))]
        if context.awaiting == "contact_name" and found.contact_name is None and plain:
            found.contact_name = plain.pop(0).title()
        if context.is_vet and found.subject is None:
            if match := re.search(
                r"(?:perr[oa]|gat[oa]|mascota)\s+(?:se llama\s+|es\s+)?([A-Za-zÁÉÍÓÚÑáéíóúñ]+)", text, re.IGNORECASE
            ):
                found.subject = match[1].title() if fold(match[1]) not in ("y", "se", "es", "un", "una") else None
            elif match := re.search(
                r"([A-Za-zÁÉÍÓÚÑáéíóúñ]+),? (?:es )?(?:un |una |mi )?(?:perr|gat)", text, re.IGNORECASE
            ):
                found.subject = match[1].title()
            else:
                candidates = [p for p in plain if fold(p) != fold(found.contact_name or "")]
                found.subject = candidates[0].title() if candidates else None

    @staticmethod
    def _recipient(found: Understanding, text: str, context: TurnContext) -> None:
        if match := _EMAIL.search(text):
            found.recipient_email = match[0].rstrip(".")
        rest = _EMAIL.sub("", text)
        if match := _PHONE.search(rest):
            found.recipient_phone = "+" + re.sub(r"\D", "", match[0])
            rest = rest.replace(match[0], "")
        if match := _RECIPIENT.search(text):
            found.recipient_name = match[1].strip()
        elif context.awaiting == "recipient":
            name = re.split(r",|;|\n|\b(?:correo|email|tel[eé]fono|cel(?:ular)?)\b", rest)[0]
            name = re.sub(
                r"^\s*(?:es|a|para|se llama)?\s*(?:la|el|al)?\s+(?=\w)", "", " " + name, flags=re.IGNORECASE
            ).strip(" .:")
            found.recipient_name = name if len(name) > 2 and not _YES.search(fold(name)) else None

    async def answer(self, question: str, evidence: list[str], context: TurnContext) -> FaqAnswer:
        """Returns the most relevant sentences as they are written."""
        asked = set(keywords(question))
        scored: list[tuple[int, int, str]] = []
        for order, passage in enumerate(evidence):
            title, _, body = passage.partition("\n")
            bonus = len(asked & set(keywords(title)))
            for sentence in re.split(r"(?<=[^.\s][^.\s]\.)\s+|\n+", body or title):
                overlap = len(asked & set(keywords(sentence)))
                if overlap:
                    scored.append((overlap * 2 + bonus, -order, sentence.strip()))
        if not scored:
            return FaqAnswer(found=False)
        scored.sort(reverse=True)
        best = scored[0][0]
        covered = asked & set(keywords(" ".join(evidence)))
        if len(covered) * 2 < len(asked):
            return FaqAnswer(found=False)
        chosen = list(dict.fromkeys(sentence for score, _, sentence in scored if score == best))[:2]
        return FaqAnswer(found=True, answer=" ".join(chosen))

    async def summarize(self, history: list[dict[str, str]], context: TurnContext) -> str:
        said = [m["content"] for m in history if m["role"] == "user"][-3:]
        return "Últimos mensajes del cliente: " + " / ".join(s[:200] for s in said)

    async def rephrase(self, text: str, context: TurnContext) -> str:
        return text
