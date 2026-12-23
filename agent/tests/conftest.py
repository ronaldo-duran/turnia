# SPDX-License-Identifier: AGPL-3.0-only
from collections.abc import AsyncIterator, Awaitable, Callable
from typing import Any

import pytest
import respx
from langgraph.checkpoint.memory import InMemorySaver

from app.backend import BackendClient
from app.brain.rules import RuleBrain
from app.config import Settings
from app.conversation import Conversations, Turn
from app.graph.build import build_graph
from app.rag.hashing import HashEmbeddings
from app.rag.knowledge import _similarity, chunk
from tests.fake_backend import FakeBackend

PHONE = "+573995550001"
Send = Callable[[str], Awaitable[Turn]]


class MemoryKnowledge:
    """Same scoring as the real index, without a database."""

    def __init__(self, backend: BackendClient):
        self._backend, self._embeddings = backend, HashEmbeddings()

    async def search(self, tenant: str, question: str, extra: list[str]) -> list[str]:
        documents = await self._backend.knowledge_documents(tenant)
        passages = [c for d in documents for c in chunk(d["title"], d["content"])] + extra
        query = self._embeddings.embed_query(question)
        scored = sorted(((_similarity(query, self._embeddings.embed_query(p)), p) for p in passages), reverse=True)
        return [p for score, p in scored if score >= 0.14][:4]


@pytest.fixture
def settings() -> Settings:
    return Settings(backend_url="http://backend", agent_service_token="secret")  # type: ignore[arg-type]


@pytest.fixture
def backend() -> FakeBackend:
    return FakeBackend()


@pytest.fixture
def salon() -> FakeBackend:
    return FakeBackend("beauty_salon")


@pytest.fixture
async def client(settings: Settings) -> AsyncIterator[BackendClient]:
    client = BackendClient(settings)
    yield client
    await client.aclose()


def make_conversations(client: BackendClient, settings: Settings, brain: Any = None) -> Conversations:
    return Conversations(build_graph(InMemorySaver()), brain or RuleBrain(), client, MemoryKnowledge(client), settings)


@pytest.fixture
def talk(client: BackendClient, settings: Settings, respx_mock: respx.MockRouter) -> Callable[..., Send]:
    """talk(fake_backend) returns send(text): one conversation from a fixed phone number."""

    def start(fake: FakeBackend, brain: Any = None, phone: str = PHONE) -> Send:
        respx_mock.route(host="backend").mock(side_effect=fake)
        conversations = make_conversations(client, settings, brain)

        async def send(text: str) -> Turn:
            return await conversations.handle("test", phone, text)

        return send

    return start
