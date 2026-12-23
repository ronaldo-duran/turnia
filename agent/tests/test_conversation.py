# SPDX-License-Identifier: AGPL-3.0-only
import asyncio

import pytest
import respx

from app.backend import BackendClient
from app.config import Settings
from tests.conftest import PHONE, make_conversations
from tests.fake_backend import FakeBackend


async def test_an_old_confirmation_is_not_resumed(
    client: BackendClient,
    settings: Settings,
    backend: FakeBackend,
    respx_mock: respx.MockRouter,
    monkeypatch: pytest.MonkeyPatch,
) -> None:
    respx_mock.route(host="backend").mock(side_effect=backend)
    backend.add_contact(PHONE, "Marcela Duarte", "Luna")
    conversations = make_conversations(client, settings)
    assert (await conversations.handle("test", PHONE, "Quiero una vacunación mañana a las 9")).awaiting_confirmation

    clock = __import__("time").time() + settings.conversation_ttl_minutes * 60 + 1
    monkeypatch.setattr("app.conversation.time.time", lambda: clock)
    await conversations.handle("test", PHONE, "sí")

    assert backend.appointments == []


async def test_messages_of_one_customer_are_handled_in_order(
    client: BackendClient, settings: Settings, backend: FakeBackend, respx_mock: respx.MockRouter
) -> None:
    respx_mock.route(host="backend").mock(side_effect=backend)
    backend.add_contact(PHONE, "Marcela Duarte", "Luna")
    conversations = make_conversations(client, settings)
    await conversations.handle("test", PHONE, "Quiero una vacunación mañana a las 9")

    await asyncio.gather(*(conversations.handle("test", PHONE, "sí") for _ in range(3)))

    assert len(backend.appointments) == 1


async def test_conversations_of_different_customers_do_not_mix(
    client: BackendClient, settings: Settings, backend: FakeBackend, respx_mock: respx.MockRouter
) -> None:
    respx_mock.route(host="backend").mock(side_effect=backend)
    backend.add_contact(PHONE, "Marcela Duarte", "Luna")
    conversations = make_conversations(client, settings)
    await conversations.handle("test", PHONE, "Quiero una vacunación mañana a las 9")

    turn = await conversations.handle("test", "+573995550002", "sí")

    assert not turn.awaiting_confirmation and backend.appointments == []
    await conversations.forget("test", PHONE)
    assert await conversations.state("test", PHONE) == {}
