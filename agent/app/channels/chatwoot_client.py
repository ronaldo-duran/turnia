# SPDX-License-Identifier: AGPL-3.0-only
"""The few Chatwoot endpoints the agent uses. Checked against v4.21.0."""

import logging
from typing import Any, Self

import httpx
from tenacity import AsyncRetrying, retry_if_exception, stop_after_attempt, wait_exponential_jitter

from app.config import Settings

log = logging.getLogger(__name__)
JSON = dict[str, Any]


class ChatwootError(Exception):
    pass


def _never_arrived(error: BaseException) -> bool:
    # Repeating a message that may have arrived would send it twice to the customer.
    return isinstance(error, httpx.ConnectError) or (
        isinstance(error, httpx.HTTPStatusError) and error.response.status_code == 429
    )


class ChatwootClient:
    def __init__(self, settings: Settings, transport: httpx.AsyncBaseTransport | None = None):
        self._http = httpx.AsyncClient(
            base_url=settings.chatwoot_url.rstrip("/") + "/api/v1/accounts/", timeout=15, transport=transport
        )
        # The bot token only reaches conversations. The user token is needed to look up and create contacts.
        self._bot = settings.chatwoot_bot_token.get_secret_value()
        self._user = settings.chatwoot_api_token.get_secret_value()

    async def aclose(self) -> None:
        await self._http.aclose()

    async def __aenter__(self) -> Self:
        return self

    async def __aexit__(self, *_: object) -> None:
        await self.aclose()

    async def _call(self, method: str, path: str, *, as_user: bool = False, **kwargs: Any) -> Any:
        headers = {"api_access_token": self._user if as_user else self._bot}
        try:
            async for attempt in AsyncRetrying(
                retry=retry_if_exception(_never_arrived),
                stop=stop_after_attempt(4),
                wait=wait_exponential_jitter(initial=0.5, max=8, jitter=0.5),
                reraise=True,
            ):
                with attempt:
                    response = await self._http.request(method, path, headers=headers, **kwargs)
                    response.raise_for_status()
        except httpx.HTTPError as error:
            status = error.response.status_code if isinstance(error, httpx.HTTPStatusError) else type(error).__name__
            raise ChatwootError(f"{method} {path.split('/', 1)[1].split('?')[0]}: {status}") from error
        return response.json() if response.content else None

    async def status(self, account: int, conversation: int) -> str:
        body: JSON = await self._call("GET", f"{account}/conversations/{conversation}")
        return str(body["status"])

    async def send(self, account: int, conversation: int, text: str, template: JSON | None = None) -> None:
        body: JSON = {"content": text, "message_type": "outgoing", "private": False}
        if template:
            body["template_params"] = template
        await self._call("POST", f"{account}/conversations/{conversation}/messages", json=body)

    async def note(self, account: int, conversation: int, text: str) -> None:
        body = {"content": text, "message_type": "outgoing", "private": True}
        await self._call("POST", f"{account}/conversations/{conversation}/messages", json=body)

    async def assign_team(self, account: int, conversation: int, team: int) -> None:
        await self._call("POST", f"{account}/conversations/{conversation}/assignments", json={"team_id": team})

    async def open(self, account: int, conversation: int) -> None:
        """From here on the conversation belongs to a person."""
        await self._call("POST", f"{account}/conversations/{conversation}/toggle_status", json={"status": "open"})

    async def ensure_contact(self, account: int, inbox: int, name: str, phone: str) -> int:
        found = await self._call("GET", f"{account}/contacts/search", as_user=True, params={"q": phone})
        for contact in found["payload"]:
            if contact["phone_number"] == phone:
                return int(contact["id"])
        body = {"inbox_id": inbox, "name": name, "phone_number": phone}
        created = await self._call("POST", f"{account}/contacts", as_user=True, json=body)
        return int(created["payload"]["contact"]["id"])

    async def ongoing_conversation(self, account: int, inbox: int, contact: int) -> int | None:
        """The last unresolved conversation of the contact in that inbox."""
        found = await self._call("GET", f"{account}/contacts/{contact}/conversations", as_user=True)
        ids = [c["id"] for c in found["payload"] if c["inbox_id"] == inbox and c["status"] != "resolved"]
        return max(ids, default=None)

    async def start_conversation(self, account: int, inbox: int, contact: int) -> int:
        """It starts as `pending`, so that the agent answers the reply."""
        body = {"inbox_id": inbox, "contact_id": contact}
        created: JSON = await self._call("POST", f"{account}/conversations", json=body)
        return int(created["id"])
