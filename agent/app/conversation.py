# SPDX-License-Identifier: AGPL-3.0-only
"""One customer message in, one reply out. Every channel uses this."""

import asyncio
import logging
import time
from collections import defaultdict
from dataclasses import dataclass, field
from typing import Any

from langchain_core.messages import HumanMessage
from langchain_core.runnables import RunnableConfig
from langgraph.graph.state import CompiledStateGraph
from langgraph.types import Command

from app.backend import BackendClient, BackendError, BackendUnavailable
from app.brain.base import Brain
from app.config import Settings
from app.graph.nodes.closing import REASONS, customer_message
from app.graph.state import CLEAN, JSON, Deps
from app.rag.knowledge import KnowledgeBase
from app.tools.base import Tools

log = logging.getLogger(__name__)
_GENERIC_CONTEXT: JSON = {"vertical": "other", "policies": {"cancellation_policy_hours": 0}}


@dataclass
class Turn:
    reply: str
    intent: str | None = None
    node: str | None = None
    escalated: bool = False
    handoff_reason: str | None = None
    summary: str | None = None
    awaiting_confirmation: bool = False
    tool_calls: list[JSON] = field(default_factory=list)
    trace: list[str] = field(default_factory=list)


def mask(phone: str) -> str:
    return f"***{phone[-4:]}"


class Conversations:
    def __init__(
        self,
        graph: CompiledStateGraph[Any, Deps, Any, Any],
        brain: Brain,
        backend: BackendClient,
        knowledge: KnowledgeBase,
        settings: Settings,
    ):
        self._graph, self._brain, self._backend, self._knowledge, self._settings = (
            graph,
            brain,
            backend,
            knowledge,
            settings,
        )
        # Messages of one customer are handled in order. This holds within one process: run a single worker.
        self._locks: defaultdict[str, asyncio.Lock] = defaultdict(asyncio.Lock)

    @staticmethod
    def _config(tenant: str, phone: str) -> RunnableConfig:
        return {"configurable": {"thread_id": f"{tenant}:{phone}"}, "recursion_limit": 25}

    async def handle(self, tenant: str, phone: str, text: str, external_conversation_id: str | None = None) -> Turn:
        async with self._locks[f"{tenant}:{phone}"]:
            return await self._handle(tenant, phone, text.strip()[:2000], external_conversation_id)

    async def _handle(self, tenant: str, phone: str, text: str, external_conversation_id: str | None) -> Turn:
        config = self._config(tenant, phone)
        deps = Deps(self._brain, Tools(self._backend, tenant, phone), self._knowledge, self._settings)
        snapshot = await self._graph.aget_state(config)
        now = time.time()
        expired = now - snapshot.values.get("last_seen", now) > self._settings.conversation_ttl_minutes * 60
        payload: Any
        if snapshot.interrupts and not expired:
            payload = Command(resume=text, update={"last_seen": now})
        else:
            payload = {
                "tenant": tenant,
                "phone": phone,
                "external_conversation_id": external_conversation_id,
                "last_seen": now,
                "messages": [HumanMessage(text)],
            }
            if expired:
                payload |= {**CLEAN, "failed_attempts": 0}
        try:
            result = await self._graph.ainvoke(payload, config, context=deps)
        except (BackendUnavailable, BackendError) as error:
            log.error("turn failed: tenant=%s phone=%s error=%s", tenant, mask(phone), error)
            return self._technical_failure(deps)
        interrupts = result.get("__interrupt__")
        log.info(
            "turn: tenant=%s phone=%s intent=%s path=%s escalated=%s",
            tenant,
            mask(phone),
            result.get("intent"),
            ">".join(deps.trace),
            result.get("escalate"),
        )
        return Turn(
            reply=interrupts[0].value["text"] if interrupts else result["reply"],
            intent=result.get("intent"),
            node="confirm_action" if interrupts else deps.trace[-2] if len(deps.trace) > 1 else None,
            escalated=bool(result.get("escalate")) and not interrupts,
            handoff_reason=result.get("handoff_reason"),
            summary=result.get("summary"),
            awaiting_confirmation=bool(interrupts),
            tool_calls=deps.tools.calls,
            trace=deps.trace,
        )

    @staticmethod
    def _technical_failure(deps: Deps) -> Turn:
        return Turn(
            reply=customer_message("technical_error", _GENERIC_CONTEXT),
            intent="handoff",
            node="handoff",
            escalated=True,
            handoff_reason="technical_error",
            summary=f"Motivo: {REASONS['technical_error']}. El agente no pudo consultar el sistema de citas. Revisa el último mensaje del cliente.",
            tool_calls=deps.tools.calls,
            trace=deps.trace,
        )

    async def state(self, tenant: str, phone: str) -> JSON:
        snapshot = await self._graph.aget_state(self._config(tenant, phone))
        values: JSON = snapshot.values
        return values

    async def is_escalated(self, tenant: str, phone: str) -> bool:
        return bool((await self.state(tenant, phone)).get("escalate"))

    async def set_escalated(self, tenant: str, phone: str, escalated: bool) -> None:
        """For channels without their own notion of who has the conversation."""
        await self._graph.aupdate_state(self._config(tenant, phone), {"escalate": escalated}, as_node="respond")

    async def forget(self, tenant: str, phone: str) -> None:
        checkpointer = self._graph.checkpointer
        if checkpointer and not isinstance(checkpointer, bool):
            await checkpointer.adelete_thread(f"{tenant}:{phone}")
