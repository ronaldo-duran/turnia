# SPDX-License-Identifier: AGPL-3.0-only
"""Against a real PostgreSQL with pgvector. Runs only with TEST_DB_PASSWORD, in its own schema."""

import os
import uuid
from collections.abc import AsyncIterator

import psycopg
import pytest
import respx
from psycopg_pool import AsyncConnectionPool

from app.channels.chatwoot import Incoming, Ledger
from app.config import Settings
from app.services import open_services
from tests.conftest import PHONE
from tests.fake_backend import FakeBackend

PASSWORD = os.environ.get("TEST_DB_PASSWORD", "")
USER = os.environ.get("TEST_DB_USER", "turnia_agent")
pytestmark = pytest.mark.skipif(not PASSWORD, reason="TEST_DB_PASSWORD is not set")


@pytest.fixture
async def settings() -> AsyncIterator[Settings]:
    schema = f"test_{uuid.uuid4().hex[:12]}"
    base = Settings(
        backend_url="http://backend",
        agent_service_token="secret",  # type: ignore[arg-type]
        db_user=USER,
        db_password=PASSWORD,  # type: ignore[arg-type]
        rag_sync_seconds=0,
    )
    async with await psycopg.AsyncConnection.connect(base.database_conninfo(), autocommit=True) as admin:
        await admin.execute("CREATE EXTENSION IF NOT EXISTS vector")
        await admin.execute(f"CREATE SCHEMA {schema}")
        yield base.model_copy(update={"db_options": f"-c search_path={schema},public"})
        await admin.execute(f"DROP SCHEMA {schema} CASCADE")


async def test_the_index_follows_the_documents_and_keeps_tenants_apart(
    settings: Settings, backend: FakeBackend, respx_mock: respx.MockRouter
) -> None:
    respx_mock.route(host="backend").mock(side_effect=backend)
    async with open_services(settings) as services:
        knowledge = services.knowledge
        assert "gratis" in (await knowledge.search("test", "¿tienen parqueadero?", []))[0]
        assert await knowledge.sync("test") is None
        assert await knowledge.sync("test", force=True) == 1
        assert await knowledge.search("test", "¿venden bicicletas?", []) == []

        async with services.pool.connection() as connection:
            await connection.execute("UPDATE knowledge_chunks SET tenant = 'other'")
        assert await knowledge.search("test", "¿tienen parqueadero?", []) == []


async def test_a_confirmation_survives_a_restart(
    settings: Settings, backend: FakeBackend, respx_mock: respx.MockRouter
) -> None:
    respx_mock.route(host="backend").mock(side_effect=backend)
    backend.add_contact(PHONE, "Marcela Duarte", "Luna")
    async with open_services(settings) as services:
        turn = await services.conversations.handle("test", PHONE, "Quiero una vacunación mañana a las 9")
        assert turn.awaiting_confirmation
    async with open_services(settings) as services:
        await services.conversations.handle("test", PHONE, "sí")

    assert len(backend.appointments) == 1


async def test_the_ledger_takes_each_message_once(settings: Settings) -> None:
    async with AsyncConnectionPool(settings.database_conninfo(), open=False) as pool:
        ledger = Ledger(pool)
        await ledger.setup()
        first, second = (Incoming(i, account=1, inbox=1, conversation=i, phone=None, text="") for i in (1, 2))

        assert await ledger.take(first)
        assert not await ledger.take(first)
        assert await ledger.take(second)
        await ledger.finish(1)

        assert await ledger.interrupted() == [(1, 2)]
        assert await ledger.interrupted() == []
