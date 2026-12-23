# SPDX-License-Identifier: AGPL-3.0-only
from collections.abc import AsyncIterator
from types import SimpleNamespace

import httpx
import pytest
import respx
from fastapi import FastAPI

from app.backend import BackendClient
from app.channels import chat
from app.config import Settings
from tests.conftest import PHONE, make_conversations
from tests.fake_backend import FakeBackend

THREAD = {"tenant": "test", "phone": PHONE}


@pytest.fixture
async def web(
    client: BackendClient, settings: Settings, backend: FakeBackend, respx_mock: respx.MockRouter
) -> AsyncIterator[httpx.AsyncClient]:
    respx_mock.route(host="backend").mock(side_effect=backend)
    app = FastAPI()
    app.include_router(chat.router)
    settings.chat_tenants = "test"
    app.state.services = SimpleNamespace(
        settings=settings, backend=client, conversations=make_conversations(client, settings)
    )
    async with httpx.AsyncClient(transport=httpx.ASGITransport(app), base_url="http://agent") as web:
        yield web


async def test_the_page_and_the_tenants_load(web: httpx.AsyncClient) -> None:
    assert "Estado del grafo" in (await web.get("/")).text
    assert (await web.get("/chat/tenants")).json() == [{"slug": "test", "name": "Negocio de prueba"}]


async def test_a_message_returns_the_state_of_the_graph(web: httpx.AsyncClient) -> None:
    body = (await web.post("/chat", json={**THREAD, "text": "¿tienen parqueadero?"})).json()

    assert "gratis" in body["reply"]
    assert (body["intent"], body["node"], body["escalated"]) == ("faq", "faq_rag", False)


async def test_the_agent_is_silent_until_the_case_is_resolved(web: httpx.AsyncClient) -> None:
    first = (await web.post("/chat", json={**THREAD, "text": "quiero hablar con un asesor"})).json()
    assert first["escalated"]
    assert "Motivo: pidió hablar con una persona" in first["summary"]
    assert (await web.post("/chat", json={**THREAD, "text": "hola"})).json()["reply"] is None

    assert (await web.post("/chat/resolve", json=THREAD)).status_code == 204
    assert (await web.post("/chat", json={**THREAD, "text": "hola"})).json()["reply"]


async def test_an_outage_also_leaves_it_to_a_person(web: httpx.AsyncClient, backend: FakeBackend) -> None:
    backend.down = True
    assert (await web.post("/chat", json={**THREAD, "text": "hola"})).json()["handoff_reason"] == "technical_error"
    assert (await web.post("/chat", json={**THREAD, "text": "hola"})).json()["reply"] is None


@pytest.mark.parametrize("phone", ["+573001234567", "3995550001", "+5739955500011"])
async def test_only_fictitious_numbers_are_accepted(web: httpx.AsyncClient, phone: str) -> None:
    assert (await web.post("/chat", json={"tenant": "test", "phone": phone, "text": "hola"})).status_code == 422


async def test_reset_forgets_the_conversation(web: httpx.AsyncClient) -> None:
    await web.post("/chat", json={**THREAD, "text": "quiero hablar con un asesor"})
    await web.post("/chat/reset", json=THREAD)

    assert (await web.post("/chat", json={**THREAD, "text": "hola"})).json()["reply"]
