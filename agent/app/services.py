# SPDX-License-Identifier: AGPL-3.0-only
"""Builds everything once and closes it in order."""

from collections.abc import AsyncIterator
from contextlib import asynccontextmanager
from dataclasses import dataclass
from typing import Any

from langgraph.checkpoint.postgres.aio import AsyncPostgresSaver
from psycopg.rows import dict_row
from psycopg_pool import AsyncConnectionPool

from app.backend import BackendClient
from app.brain.base import Brain
from app.brain.model import ModelBrain
from app.brain.rules import RuleBrain
from app.channels.chatwoot import ChatwootChannel, Ledger
from app.channels.chatwoot_client import ChatwootClient
from app.config import Settings
from app.conversation import Conversations
from app.graph.build import build_graph
from app.llm import build_chat_model, build_embeddings
from app.rag.knowledge import VectorKnowledge


@dataclass
class Services:
    settings: Settings
    backend: BackendClient
    brain: Brain
    knowledge: VectorKnowledge
    conversations: Conversations
    pool: AsyncConnectionPool[Any]
    chatwoot: ChatwootChannel | None = None


def build_brain(settings: Settings) -> Brain:
    return (
        RuleBrain()
        if settings.llm_provider == "fake"
        else ModelBrain(build_chat_model(settings), settings.llm_rephrase)
    )


@asynccontextmanager
async def open_services(settings: Settings) -> AsyncIterator[Services]:
    conninfo = settings.database_conninfo()
    backend = BackendClient(settings)
    async with (
        AsyncConnectionPool(conninfo, min_size=1, max_size=5, open=False) as pool,
        # The checkpointer needs its own connection settings.
        AsyncConnectionPool(
            conninfo,
            min_size=1,
            max_size=5,
            open=False,
            kwargs={"autocommit": True, "prepare_threshold": 0, "row_factory": dict_row},
        ) as saver_pool,
    ):
        saver = AsyncPostgresSaver(saver_pool)  # type: ignore[arg-type]
        await saver.setup()
        model = f"{settings.embeddings_provider}:{settings.embeddings_model}"
        knowledge = VectorKnowledge(
            pool,
            build_embeddings(settings),
            backend,
            model,
            settings.rag_top_k,
            settings.rag_min_score,
            settings.rag_sync_seconds,
        )
        await knowledge.setup()
        brain = build_brain(settings)
        conversations = Conversations(build_graph(saver), brain, backend, knowledge, settings)
        client = ChatwootClient(settings)
        chatwoot = None
        if settings.chatwoot_enabled:
            ledger = Ledger(pool)
            await ledger.setup()
            secret = settings.chatwoot_webhook_secret.get_secret_value()
            chatwoot = ChatwootChannel(client, backend, conversations, ledger, secret)
        try:
            yield Services(settings, backend, brain, knowledge, conversations, pool, chatwoot)
        finally:
            if chatwoot:
                await chatwoot.drain()
            await client.aclose()
            await backend.aclose()
