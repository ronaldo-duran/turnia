# SPDX-License-Identifier: AGPL-3.0-only
"""HTTP client of the Laravel API. It is the only door to business data."""

import logging
import time
from typing import Any

import httpx
from tenacity import AsyncRetrying, RetryError, retry_if_exception, stop_after_attempt, wait_exponential_jitter

from app.config import Settings

log = logging.getLogger(__name__)
JSON = dict[str, Any]


class BackendError(Exception):
    """The backend answered with a business error."""

    def __init__(self, code: str, message: str, status: int):
        super().__init__(f"{status} {code}")
        self.code, self.message, self.status = code, message, status


class BackendUnavailable(Exception):
    """The backend did not answer, or answered with a failure that is not about the request."""


class _Retryable(Exception):
    pass


class BackendClient:
    _CONTEXT_TTL = 60.0

    def __init__(self, settings: Settings, transport: httpx.AsyncBaseTransport | None = None):
        self._http = httpx.AsyncClient(
            base_url=settings.backend_url.rstrip("/") + "/api/agent",
            headers={
                "Accept": "application/json",
                "Authorization": f"Bearer {settings.agent_service_token.get_secret_value()}",
            },
            timeout=httpx.Timeout(settings.backend_timeout_seconds, connect=3),
            transport=transport,
        )
        self._contexts: dict[str, tuple[float, JSON]] = {}

    async def aclose(self) -> None:
        await self._http.aclose()

    async def request(
        self, tenant: str | None, method: str, path: str, *, idempotent: bool = False, **kwargs: Any
    ) -> Any:
        safe = method == "GET" or idempotent

        def should_retry(error: BaseException) -> bool:
            # A write is only repeated when the request certainly never arrived.
            return isinstance(error, httpx.ConnectError) or (
                safe and isinstance(error, (httpx.TransportError, _Retryable))
            )

        headers = {"X-Tenant": tenant} if tenant else {}
        try:
            async for attempt in AsyncRetrying(
                retry=retry_if_exception(should_retry),
                stop=stop_after_attempt(3),
                wait=wait_exponential_jitter(initial=0.2, max=2, jitter=0.2),
                reraise=True,
            ):
                with attempt:
                    response = await self._http.request(method, path, headers=headers, **kwargs)
                    if response.status_code in (429, 502, 503, 504):
                        raise _Retryable(str(response.status_code))
        except (httpx.HTTPError, _Retryable, RetryError) as error:
            log.error("backend unavailable: %s %s (%s)", method, path.split("/")[1], type(error).__name__)
            raise BackendUnavailable from error
        return self._parse(response)

    @staticmethod
    def _parse(response: httpx.Response) -> Any:
        if response.is_success:
            return response.json() if response.content else None
        if response.status_code >= 500 or response.status_code == 401:
            log.error("backend failure: HTTP %s", response.status_code)
            raise BackendUnavailable(f"HTTP {response.status_code}")
        try:
            body = response.json()
        except ValueError:
            body = {}
        raise BackendError(body.get("error", "unknown"), body.get("message", ""), response.status_code)

    async def tenant_context(self, tenant: str) -> JSON:
        cached = self._contexts.get(tenant)
        if cached and time.monotonic() - cached[0] < self._CONTEXT_TTL:
            return cached[1]
        context: JSON = await self.request(tenant, "GET", "/tenant-context")
        self._contexts[tenant] = (time.monotonic(), context)
        return context

    async def knowledge_documents(self, tenant: str) -> list[JSON]:
        documents: list[JSON] = await self.request(tenant, "GET", "/knowledge-documents")
        return documents

    async def resolve_inbox(self, provider: str, inbox: int) -> JSON:
        """The only call without a tenant: it is the one that finds it."""
        channel: JSON = await self.request(None, "GET", f"/channel-inboxes/{provider}/{inbox}")
        return channel

    async def inboxes(self, tenant: str) -> list[JSON]:
        channels: list[JSON] = await self.request(tenant, "GET", "/channel-inboxes")
        return channels

    async def claim_reminders(self, tenant: str, hours: int) -> list[JSON]:
        due: list[JSON] = await self.request(tenant, "POST", "/appointments/claim-reminders", json={"hours": hours})
        return due

    async def release_reminder(self, tenant: str, appointment: int) -> None:
        await self.request(tenant, "POST", f"/appointments/{appointment}/release-reminder", idempotent=True)
