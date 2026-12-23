# SPDX-License-Identifier: AGPL-3.0-only
"""Brain backed by a chat model. Every failure falls back to the deterministic brain."""

import json
import logging
import re
from collections.abc import Awaitable, Callable
from datetime import date
from pathlib import Path
from string import Template

from langchain_core.language_models import BaseChatModel
from langchain_core.messages import HumanMessage, SystemMessage

from app.brain.base import FaqAnswer, TurnContext, Understanding
from app.brain.rules import RuleBrain
from app.text import WEEKDAYS, best_match, fold, match_person, numbers

log = logging.getLogger(__name__)
_PROMPTS = Path(__file__).parent.parent / "graph" / "prompts"
# Fields that the rules only fill when the customer writes them.
_LITERAL = (
    "date",
    "time",
    "part_of_day",
    "option",
    "professional",
    "answer",
    "species",
    "recipient_name",
    "recipient_email",
    "recipient_phone",
)
_MENTIONS_TODAY = re.compile(r"\b(hoy|ya|ahora|ahorita|pronto|antes posible)\b")
_MENTIONS_A_DAY = re.compile(
    r"\d|\b(hoy|manana|dias|semanas?|mes|quincena|finde|fin de|proxim\w*|lunes|martes|mierc\w*|jueves|viernes"
    r"|sabados?|domingos?|festivo|navidad|ano|ya|ahora|ahorita|pronto)\b"
)
_MENTIONS_AN_HOUR = re.compile(
    r"\d|\b(mediodia|medio dia|tarde|temprano|noche|almuerzo|trabajo|hora|a las?|una|dos|tres|cuatro|cinco|seis|siete|ocho|nueve|diez|once|doce)\b"
)


def _names(person: str, folded_text: str) -> bool:
    """Accepts short forms such as "Nati" for Natalia."""
    words = re.findall(r"\w{4,}", folded_text)
    return any(part.startswith(word) for part in fold(person).split() for word in words)


def load_prompt(name: str, context: TurnContext, **extra: str) -> str:
    tenant = context.tenant
    today: date = context.today
    label = tenant["subject_label"]
    return Template((_PROMPTS / f"{name}.md").read_text(encoding="utf-8")).substitute(
        business=tenant["name"],
        vertical="clínica veterinaria"
        if context.is_vet
        else "salón de belleza"
        if tenant["vertical"] == "beauty_salon"
        else "negocio",
        tone=tenant["agent_tone"],
        subject=label["singular"],
        subjects=", ".join(context.subjects) or "ninguno",
        services="; ".join(context.services),
        professionals="; ".join(context.professionals),
        today=f"{WEEKDAYS[today.weekday()]} {today.isoformat()}",
        awaiting=context.awaiting or "nada",
        task=context.task or "ninguna",
        **extra,
    )


def _untrusted(payload: object) -> HumanMessage:
    """User text travels as JSON data, so it cannot close a delimiter."""
    return HumanMessage(json.dumps(payload, ensure_ascii=False))


class ModelBrain:
    def __init__(self, model: BaseChatModel, rephrase: bool = True):
        self._model = model
        self._rephrase = rephrase
        self._fallback = RuleBrain()
        self.failures = 0

    async def _guarded[T](self, name: str, call: Callable[[], Awaitable[T]], fallback: Callable[[], Awaitable[T]]) -> T:
        try:
            return await call()
        except Exception as error:
            self.failures += 1
            log.warning("model call failed, using rules: step=%s error=%s", name, type(error).__name__)
            return await fallback()

    async def understand(self, text: str, context: TurnContext) -> Understanding:
        async def call() -> Understanding:
            system = load_prompt("understand", context)
            payload = {"conversation": context.history[-8:], "last_message": text}
            result = await self._model.with_structured_output(Understanding).ainvoke(
                [SystemMessage(system), _untrusted(payload)]
            )
            if not isinstance(result, Understanding):
                raise TypeError("unstructured answer")
            facts = await self._fallback.understand(text, context)
            return self._ground(self._clean(result, context), facts, text, context)

        return await self._guarded("understand", call, lambda: self._fallback.understand(text, context))

    @staticmethod
    def _clean(result: Understanding, context: TurnContext) -> Understanding:
        """Keeps only values that exist or are well formed."""
        result.service = best_match(result.service or "", context.services)
        result.professional = match_person(result.professional or "", context.professionals)
        parsed = result.parsed_date()
        result.date = parsed.isoformat() if parsed and parsed >= context.today else None
        if result.time and not re.fullmatch(r"([01]\d|2[0-3]):[0-5]\d", result.time):
            result.time = None
        for name in ("subject", "contact_name", "recipient_name", "recipient_email", "recipient_phone"):
            value = getattr(result, name)
            setattr(result, name, value.strip()[:120] or None if isinstance(value, str) else None)
        return result

    @staticmethod
    def _ground(result: Understanding, facts: Understanding, text: str, context: TurnContext) -> Understanding:
        """What the rules read literally in the message wins. The rest must have some basis in it.

        Small models fill every field: a professional nobody named, or a date for "the first one".
        """
        for name in _LITERAL:
            if (value := getattr(facts, name)) is not None:
                setattr(result, name, value)
        t = fold(text)
        if facts.date is None and (
            not _MENTIONS_A_DAY.search(t)
            or (result.date == context.today.isoformat() and not _MENTIONS_TODAY.search(t))
        ):
            result.date = None
        if facts.part_of_day is None and not _MENTIONS_AN_HOUR.search(t):
            result.part_of_day = None
        if facts.time is None and not _MENTIONS_AN_HOUR.search(t):
            result.time = None
        if facts.professional is None and result.professional and not _names(result.professional, t):
            result.professional = None
        return result

    async def answer(self, question: str, evidence: list[str], context: TurnContext) -> FaqAnswer:
        async def call() -> FaqAnswer:
            result = await self._model.with_structured_output(FaqAnswer).ainvoke(
                [SystemMessage(load_prompt("faq", context)), _untrusted({"evidence": evidence, "question": question})]
            )
            if not isinstance(result, FaqAnswer):
                raise TypeError("unstructured answer")
            # A figure that is not in the evidence is an invented one.
            if result.found and not numbers(result.answer) <= numbers(" ".join(evidence)):
                raise ValueError("ungrounded figure")
            return result

        return await self._guarded("answer", call, lambda: self._fallback.answer(question, evidence, context))

    async def summarize(self, history: list[dict[str, str]], context: TurnContext) -> str:
        async def call() -> str:
            result = await self._model.ainvoke(
                [SystemMessage(load_prompt("summary", context)), _untrusted({"conversation": history[-12:]})]
            )
            text = result.text.strip()
            if not text:
                raise ValueError("empty summary")
            return text[:1200]

        return await self._guarded("summarize", call, lambda: self._fallback.summarize(history, context))

    async def rephrase(self, text: str, context: TurnContext) -> str:
        if not self._rephrase:
            return text

        async def call() -> str:
            result = await self._model.ainvoke(
                [SystemMessage(load_prompt("rephrase", context)), _untrusted({"message": text})]
            )
            new = result.text.strip()
            # The model may change the tone, never the facts.
            if not new or len(new) > 2 * len(text) + 80 or numbers(new) != numbers(text) or "http" in new:
                raise ValueError("facts changed")
            return new

        async def same() -> str:
            return text

        return await self._guarded("rephrase", call, same)
