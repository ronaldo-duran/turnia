# SPDX-License-Identifier: AGPL-3.0-only
"""Webhook of the Chatwoot agent bot. WhatsApp messages arrive here.

Chatwoot decides who has the conversation: the agent only speaks while it is `pending`. Handing it to a person means
setting it to `open`; when the person resolves it, the next message of the customer sets it back to `pending`.
"""

import asyncio
import hashlib
import hmac
import json
import logging
import re
import time
from collections import defaultdict
from dataclasses import dataclass
from typing import Any, Literal

from fastapi import APIRouter, HTTPException, Request
from psycopg_pool import AsyncConnectionPool

from app.backend import BackendClient, BackendError, BackendUnavailable
from app.channels.chatwoot_client import ChatwootClient, ChatwootError
from app.conversation import Conversations, mask

log = logging.getLogger(__name__)
router = APIRouter()

MAX_AGE_SECONDS = 300
MAX_BODY_BYTES = 1_000_000
ONLY_TEXT = (
    "Por ahora solo puedo leer mensajes de texto. Escríbeme qué necesitas, "
    "o «asesor» si prefieres hablar con una persona."
)
TROUBLE = "Tuve un problema para atender tu mensaje. Te paso con una persona del equipo."


def valid_signature(secret: str, timestamp: str, body: bytes, signature: str, now: float) -> bool:
    expected = "sha256=" + hmac.new(secret.encode(), timestamp.encode() + b"." + body, hashlib.sha256).hexdigest()
    # Compare bytes: compare_digest rejects non-ASCII strings with an exception.
    if not hmac.compare_digest(expected.encode(), signature.encode()):
        return False
    return timestamp.isdigit() and abs(now - int(timestamp)) <= MAX_AGE_SECONDS


@dataclass(frozen=True)
class Incoming:
    message_id: int
    account: int
    inbox: int
    conversation: int
    phone: str | None
    text: str


def parse(payload: dict[str, Any]) -> Incoming | None:
    """Only messages written by a customer in a conversation that the agent has."""
    if (
        payload.get("event") != "message_created"
        or payload.get("message_type") != "incoming"
        or payload.get("private")
        or payload["conversation"].get("status") != "pending"
    ):
        return None
    phone = re.sub(r"[^\d+]", "", (payload.get("sender") or {}).get("phone_number") or "")
    return Incoming(
        message_id=int(payload["id"]),
        account=int(payload["account"]["id"]),
        inbox=int(payload["inbox"]["id"]),
        conversation=int(payload["conversation"]["id"]),
        phone=phone or None,
        text=(payload.get("content") or "").strip(),
    )


class Ledger:
    """Which messages were already taken. It keeps identifiers only, never text or phone numbers."""

    def __init__(self, pool: AsyncConnectionPool[Any]):
        self._pool = pool

    async def setup(self) -> None:
        async with self._pool.connection() as connection:
            await connection.execute(
                """
                CREATE TABLE IF NOT EXISTS chatwoot_messages (
                    message_id bigint PRIMARY KEY,
                    account bigint NOT NULL,
                    conversation bigint NOT NULL,
                    done boolean NOT NULL DEFAULT false,
                    received_at timestamptz NOT NULL DEFAULT now()
                )
                """
            )
            await connection.execute("DELETE FROM chatwoot_messages WHERE received_at < now() - interval '30 days'")

    async def take(self, message: Incoming) -> bool:
        """False if somebody took it before: Chatwoot repeats a delivery when it gets no answer in time."""
        async with self._pool.connection() as connection:
            cursor = await connection.execute(
                "INSERT INTO chatwoot_messages (message_id, account, conversation) VALUES (%s, %s, %s) "
                "ON CONFLICT DO NOTHING",
                (message.message_id, message.account, message.conversation),
            )
            return bool(cursor.rowcount == 1)

    async def finish(self, message_id: int) -> None:
        async with self._pool.connection() as connection:
            await connection.execute("UPDATE chatwoot_messages SET done = true WHERE message_id = %s", (message_id,))

    async def interrupted(self) -> list[tuple[int, int]]:
        """Conversations left halfway by a restart. Each one is returned once."""
        async with self._pool.connection() as connection:
            cursor = await connection.execute(
                "UPDATE chatwoot_messages SET done = true WHERE NOT done RETURNING account, conversation"
            )
            return sorted({(row[0], row[1]) for row in await cursor.fetchall()})


class ChatwootChannel:
    _INBOX_TTL = 60.0

    def __init__(
        self,
        client: ChatwootClient,
        backend: BackendClient,
        conversations: Conversations,
        ledger: Ledger,
        webhook_secret: str,
    ):
        self._client, self._backend, self._conversations, self._ledger = client, backend, conversations, ledger
        self.webhook_secret = webhook_secret
        self._inboxes: dict[int, tuple[float, dict[str, Any]]] = {}
        self._locks: defaultdict[tuple[int, int], asyncio.Lock] = defaultdict(asyncio.Lock)
        self._tasks: set[asyncio.Task[None]] = set()

    async def receive(self, payload: dict[str, Any]) -> Literal["accepted", "ignored", "duplicate"]:
        """Answers at once and works in the background: Chatwoot waits five seconds and a model may need more."""
        message = parse(payload)
        if message is None:
            return "ignored"
        if not await self._ledger.take(message):
            return "duplicate"
        self._spawn(self._process(message))
        return "accepted"

    def _spawn(self, work: Any) -> None:
        task: asyncio.Task[None] = asyncio.create_task(work)
        self._tasks.add(task)
        task.add_done_callback(self._tasks.discard)

    async def drain(self) -> None:
        """Wait for the work in progress."""
        while self._tasks:
            await asyncio.gather(*self._tasks, return_exceptions=True)

    async def recover(self) -> None:
        """A message interrupted by a restart may be half done. A person continues; repeating it is not safe."""
        # Listed before the first request arrives, and handled in the background: Chatwoot may still be starting.
        self._spawn(self._hand_over_interrupted(await self._ledger.interrupted()))

    async def _hand_over_interrupted(self, conversations: list[tuple[int, int]]) -> None:
        for account, conversation in conversations:
            log.warning("interrupted conversation handed to a person: conversation=%s", conversation)
            await self._give_up(account, conversation, "El agente se reinició mientras atendía este mensaje.")

    async def _process(self, message: Incoming) -> None:
        async with self._locks[(message.account, message.conversation)]:
            try:
                await self._answer(message)
            except Exception as error:
                # Whatever happens, the customer must not be left waiting for nobody.
                log.exception("message failed: conversation=%s", message.conversation)
                await self._give_up(message.account, message.conversation, f"El agente falló ({type(error).__name__}).")
            await self._ledger.finish(message.message_id)

    async def _answer(self, message: Incoming) -> None:
        account, conversation = message.account, message.conversation
        # The previous message in the queue may have handed the conversation to a person.
        if await self._client.status(account, conversation) != "pending":
            return
        inbox = await self._inbox(message.inbox)
        if inbox is None:
            log.error("inbox %s has no tenant: run channel:link", message.inbox)
            await self._give_up(account, conversation, f"El inbox {message.inbox} no está vinculado a ningún negocio.")
            return
        if message.phone is None:
            await self._give_up(account, conversation, "El contacto no tiene número de teléfono.")
            return
        if not message.text:
            await self._client.send(account, conversation, ONLY_TEXT)
            return
        turn = await self._conversations.handle(inbox["tenant"], message.phone, message.text, str(conversation))
        await self._client.send(account, conversation, turn.reply)
        if turn.escalated:
            note = turn.summary or "El agente pasó esta conversación a una persona."
            await self._hand_over(account, conversation, note, inbox["team_id"])
            log.info("handed over: phone=%s reason=%s", mask(message.phone), turn.handoff_reason)

    async def _hand_over(self, account: int, conversation: int, note: str, team: str | None) -> None:
        """The note and the team are useful; opening the conversation is essential."""
        try:
            await self._client.note(account, conversation, note)
            if team:
                await self._client.assign_team(account, conversation, int(team))
        except ChatwootError as error:
            log.error("handoff details not saved: %s", error)
        await self._client.open(account, conversation)

    async def _give_up(self, account: int, conversation: int, note: str) -> None:
        try:
            if await self._client.status(account, conversation) != "pending":
                return
            await self._client.send(account, conversation, TROUBLE)
            await self._hand_over(account, conversation, note, None)
        except ChatwootError as error:
            log.error("conversation %s could not be handed to a person: %s", conversation, error)

    async def _inbox(self, inbox: int) -> dict[str, Any] | None:
        cached = self._inboxes.get(inbox)
        if cached and time.monotonic() - cached[0] < self._INBOX_TTL:
            return cached[1]
        try:
            found = await self._backend.resolve_inbox("chatwoot", inbox)
        except BackendError:
            return None
        except BackendUnavailable:
            if cached:
                return cached[1]
            raise
        self._inboxes[inbox] = (time.monotonic(), found)
        return found


@router.post("/webhooks/chatwoot")
async def webhook(request: Request) -> dict[str, str]:
    channel: ChatwootChannel = request.app.state.services.chatwoot
    if int(request.headers.get("content-length") or 0) > MAX_BODY_BYTES:
        raise HTTPException(413)
    body = await request.body()
    timestamp = request.headers.get("x-chatwoot-timestamp", "")
    signature = request.headers.get("x-chatwoot-signature", "")
    if not valid_signature(channel.webhook_secret, timestamp, body, signature, time.time()):
        raise HTTPException(401, "Invalid signature")
    try:
        return {"status": await channel.receive(json.loads(body))}
    except (AttributeError, KeyError, TypeError, ValueError) as error:
        # Signed but not understood: a repetition would not help, so the answer is not an error.
        log.error("unexpected payload: %s", type(error).__name__)
        return {"status": "ignored"}
