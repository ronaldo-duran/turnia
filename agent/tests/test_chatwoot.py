# SPDX-License-Identifier: AGPL-3.0-only
import hashlib
import hmac
import json
import time
from collections.abc import AsyncIterator, Awaitable, Callable
from pathlib import Path
from types import SimpleNamespace
from typing import Any

import httpx
import pytest
import respx
from fastapi import FastAPI

from app.backend import BackendClient
from app.channels import chatwoot
from app.channels.chatwoot import ONLY_TEXT, TROUBLE, ChatwootChannel, Incoming, valid_signature
from app.channels.chatwoot_client import ChatwootClient, ChatwootError
from app.config import Settings
from app.reminders import send_reminders
from tests.conftest import PHONE, make_conversations
from tests.fake_backend import FakeBackend

SECRET = "webhook-secret"
FIXTURE = json.loads((Path(__file__).parent / "fixtures/chatwoot/message_created.json").read_text(encoding="utf-8"))


class MemoryLedger:
    def __init__(self) -> None:
        self.seen: dict[int, bool] = {}
        self.left: list[tuple[int, int]] = []

    async def take(self, message: Incoming) -> bool:
        return self.seen.setdefault(message.message_id, False) is False and not self.seen.update(
            {message.message_id: True}
        )

    async def finish(self, message_id: int) -> None: ...

    async def interrupted(self) -> list[tuple[int, int]]:
        return self.left


class FakeChatwoot:
    """One conversation, with the status rules of Chatwoot."""

    def __init__(self) -> None:
        self.status = "pending"
        self.events: list[tuple[str, Any]] = []
        self.contacts: list[dict[str, Any]] = []
        self.conversations: list[dict[str, Any]] = []
        self.reject_messages = False

    @property
    def replies(self) -> list[str]:
        return [value for kind, value in self.events if kind == "reply"]

    def __call__(self, request: httpx.Request) -> httpx.Response:
        path = request.url.path.removeprefix("/api/v1/accounts/1/")
        body = json.loads(request.content) if request.content else {}
        as_user = path.startswith("contacts")
        assert request.headers["api_access_token"] == ("user-token" if as_user else "bot-token")
        if path == "conversations/2" and request.method == "GET":
            return httpx.Response(200, json={"id": 2, "status": self.status})
        if path.endswith("/messages"):
            if self.reject_messages:
                return httpx.Response(500)
            self.events.append(("note" if body["private"] else "reply", body["content"]))
            if "template_params" in body:
                self.events.append(("template", body["template_params"]))
        elif path.endswith("/toggle_status"):
            self.status = body["status"]
            self.events.append(("status", self.status))
        elif path.endswith("/assignments"):
            self.events.append(("team", body["team_id"]))
        elif path == "contacts/search":
            return httpx.Response(200, json={"payload": self.contacts})
        elif path == "contacts":
            self.events.append(("contact", body["phone_number"]))
            return httpx.Response(200, json={"payload": {"contact": {"id": 9}}})
        elif path.startswith("contacts/"):
            return httpx.Response(200, json={"payload": self.conversations})
        elif path == "conversations":
            self.events.append(("conversation", body["contact_id"]))
            return httpx.Response(200, json={"id": 5})
        else:
            raise AssertionError(path)
        return httpx.Response(200, json={})


@pytest.fixture
def inbox(respx_mock: respx.MockRouter, backend: FakeBackend) -> FakeChatwoot:
    respx_mock.route(host="backend").mock(side_effect=backend)
    fake = FakeChatwoot()
    respx_mock.route(host="chatwoot").mock(side_effect=fake)
    return fake


@pytest.fixture
async def chatwoot_client(settings: Settings) -> AsyncIterator[ChatwootClient]:
    options = {"chatwoot_url": "http://chatwoot", "chatwoot_bot_token": "bot-token", "chatwoot_api_token": "user-token"}
    async with ChatwootClient(Settings(**(settings.model_dump() | options))) as client:
        yield client


@pytest.fixture
def channel(
    inbox: FakeChatwoot, chatwoot_client: ChatwootClient, client: BackendClient, settings: Settings
) -> ChatwootChannel:
    conversations = make_conversations(client, settings)
    return ChatwootChannel(chatwoot_client, client, conversations, MemoryLedger(), SECRET)  # type: ignore[arg-type]


Deliver = Callable[..., Awaitable[str]]


@pytest.fixture
async def deliver(channel: ChatwootChannel) -> AsyncIterator[Deliver]:
    """Sends a signed webhook and waits for the work in the background."""
    app = FastAPI()
    app.include_router(chatwoot.router)
    app.state.services = SimpleNamespace(chatwoot=channel)
    async with httpx.AsyncClient(transport=httpx.ASGITransport(app), base_url="http://agent") as web:
        count = 0

        async def send(text: str | None = None, *, wait: bool = True, **changes: Any) -> str:
            nonlocal count
            count += 1
            payload = FIXTURE | {"id": 100 + count, "content": text} | changes
            response = await web.post("/webhooks/chatwoot", content=(raw := json.dumps(payload)), headers=sign(raw))
            assert response.status_code == 200
            if wait:
                await channel.drain()
            return str(response.json()["status"])

        send.web = web  # type: ignore[attr-defined]
        yield send


def sign(body: str, secret: str = SECRET, timestamp: int | None = None) -> dict[str, str]:
    moment = str(timestamp or int(time.time()))
    digest = hmac.new(secret.encode(), f"{moment}.{body}".encode(), hashlib.sha256).hexdigest()
    return {"X-Chatwoot-Timestamp": moment, "X-Chatwoot-Signature": f"sha256={digest}"}


async def test_a_customer_message_gets_an_answer(deliver: Deliver, inbox: FakeChatwoot) -> None:
    assert await deliver("¿tienen parqueadero?") == "accepted"

    assert len(inbox.replies) == 1
    assert "gratis" in inbox.replies[0]
    assert inbox.status == "pending"


async def test_a_repeated_delivery_is_answered_once(deliver: Deliver, inbox: FakeChatwoot) -> None:
    assert await deliver("¿tienen parqueadero?", id=7) == "accepted"
    assert await deliver("¿tienen parqueadero?", id=7) == "duplicate"

    assert len(inbox.replies) == 1


@pytest.mark.parametrize("status", ["open", "resolved", "snoozed"])
async def test_a_conversation_of_a_person_is_left_alone(deliver: Deliver, inbox: FakeChatwoot, status: str) -> None:
    assert await deliver("hola", conversation=FIXTURE["conversation"] | {"status": status}) == "ignored"
    assert inbox.events == []


@pytest.mark.parametrize("change", [{"message_type": "outgoing"}, {"private": True}, {"event": "message_updated"}])
async def test_only_incoming_messages_count(deliver: Deliver, inbox: FakeChatwoot, change: dict[str, Any]) -> None:
    assert await deliver("hola", **change) == "ignored"
    assert inbox.events == []


async def test_an_escalation_leaves_everything_ready_for_the_advisor(
    deliver: Deliver, inbox: FakeChatwoot, backend: FakeBackend
) -> None:
    await deliver("quiero hablar con un asesor")

    assert [kind for kind, _ in inbox.events] == ["reply", "note", "team", "status"]
    assert "Motivo: pidió hablar con una persona" in inbox.events[1][1]
    assert inbox.events[2:] == [("team", 3), ("status", "open")]
    assert backend.handoffs[0]["external_conversation_id"] == "2"


async def test_a_message_queued_behind_an_escalation_is_not_answered(deliver: Deliver, inbox: FakeChatwoot) -> None:
    await deliver("quiero hablar con un asesor", wait=False)
    await deliver("¿tienen parqueadero?")

    assert len(inbox.replies) == 1


async def test_after_resolving_the_agent_answers_again(deliver: Deliver, inbox: FakeChatwoot) -> None:
    await deliver("quiero hablar con un asesor")
    inbox.status = "pending"
    await deliver("¿tienen parqueadero?")

    assert "gratis" in inbox.replies[1]


async def test_a_booking_through_whatsapp(deliver: Deliver, inbox: FakeChatwoot, backend: FakeBackend) -> None:
    backend.add_contact(PHONE, "Marcela Duarte", "Luna")
    await deliver("Quiero una vacunación mañana a las 9")
    assert backend.appointments == []
    await deliver("sí")

    assert "quedó agendada" in inbox.replies[-1]
    assert len(backend.appointments) == 1


async def test_a_voice_note_is_not_ignored(deliver: Deliver, inbox: FakeChatwoot) -> None:
    await deliver(None, attachments=[{"file_type": "audio"}])
    assert inbox.replies == [ONLY_TEXT]


async def test_an_inbox_without_tenant_goes_to_a_person(deliver: Deliver, inbox: FakeChatwoot) -> None:
    await deliver("hola", inbox={"id": 99, "name": "Otro"})

    assert inbox.replies == [TROUBLE]
    assert inbox.status == "open"
    assert "no está vinculado" in inbox.events[1][1]


async def test_a_contact_without_phone_goes_to_a_person(deliver: Deliver, inbox: FakeChatwoot) -> None:
    await deliver("hola", sender={"id": 1, "name": "x", "phone_number": None})
    assert inbox.status == "open"


async def test_a_backend_outage_goes_to_a_person(deliver: Deliver, inbox: FakeChatwoot, backend: FakeBackend) -> None:
    backend.down = True
    await deliver("hola")

    assert inbox.status == "open"
    assert len(inbox.replies) == 1


async def test_a_restart_halfway_goes_to_a_person(channel: ChatwootChannel, inbox: FakeChatwoot) -> None:
    channel._ledger.left = [(1, 2)]  # type: ignore[attr-defined]
    await channel.recover()
    await channel.drain()

    assert inbox.replies == [TROUBLE]
    assert inbox.status == "open"


async def test_requests_without_a_valid_signature_are_rejected(deliver: Deliver, inbox: FakeChatwoot) -> None:
    web: httpx.AsyncClient = deliver.web  # type: ignore[attr-defined]
    body = json.dumps(FIXTURE)
    old = int(time.time()) - 3600
    for headers in ({}, sign(body, "other"), sign(body, timestamp=old), sign(body + " ")):
        assert (await web.post("/webhooks/chatwoot", content=body, headers=headers)).status_code == 401
    assert inbox.events == []

    broken = "[1]"
    answer = await web.post("/webhooks/chatwoot", content=broken, headers=sign(broken))
    assert (answer.status_code, answer.json()) == (200, {"status": "ignored"})


def test_strange_signature_headers_do_not_break_the_check() -> None:
    assert not valid_signature(SECRET, "ñ", b"{}", "sha256=ñ", 0)


async def test_a_message_that_may_have_arrived_is_not_sent_twice(
    chatwoot_client: ChatwootClient, respx_mock: respx.MockRouter
) -> None:
    route = respx_mock.post(host="chatwoot").mock(side_effect=httpx.ReadTimeout("slow"))
    with pytest.raises(ChatwootError):
        await chatwoot_client.send(1, 2, "hola")
    assert route.call_count == 1


async def test_a_reminder_uses_the_template(
    chatwoot_client: ChatwootClient,
    client: BackendClient,
    settings: Settings,
    inbox: FakeChatwoot,
    backend: FakeBackend,
) -> None:
    appointment = backend.add_appointment(backend.add_contact(PHONE, "Marcela Duarte", "Luna"))

    assert await send_reminders(client, chatwoot_client, settings, "test", 24) == (1, 0)
    assert [kind for kind, _ in inbox.events] == ["contact", "conversation", "reply", "template"]
    template = inbox.events[-1][1]
    assert template["name"] == "appointment_reminder"
    assert list(template["processed_params"]["body"].values()) == [
        "Marcela",
        appointment["label"],
        "Consulta general de Luna",
        "Negocio de prueba",
    ]
    assert all(value in inbox.replies[0] for value in template["processed_params"]["body"].values())


async def test_a_reminder_continues_the_conversation_and_is_released_if_it_fails(
    chatwoot_client: ChatwootClient,
    client: BackendClient,
    settings: Settings,
    inbox: FakeChatwoot,
    backend: FakeBackend,
) -> None:
    appointment = backend.add_appointment(backend.add_contact(PHONE, "Marcela Duarte", "Luna"))
    inbox.contacts = [{"id": 9, "phone_number": PHONE}]
    inbox.conversations = [{"id": 4, "inbox_id": 1, "status": "open"}, {"id": 6, "inbox_id": 1, "status": "resolved"}]
    assert await send_reminders(client, chatwoot_client, settings, "test", 24) == (1, 0)
    assert [kind for kind, _ in inbox.events] == ["reply", "template"]

    inbox.reject_messages = True
    assert await send_reminders(client, chatwoot_client, settings, "test", 24) == (0, 1)
    assert backend.released == [appointment["id"]]
