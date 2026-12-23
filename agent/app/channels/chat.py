# SPDX-License-Identifier: AGPL-3.0-only
"""Local test chat. It has no login, so it only accepts fictitious numbers and must stay off in public deployments."""

from pathlib import Path
from typing import Annotated, Any

from fastapi import APIRouter, HTTPException, Request
from fastapi.responses import FileResponse
from pydantic import BaseModel, Field

from app.backend import BackendError, BackendUnavailable
from app.conversation import Conversations

router = APIRouter()
_PAGE = Path(__file__).parent.parent / "static" / "chat.html"

Tenant = Annotated[str, Field(pattern=r"^[a-z0-9-]{1,64}$")]
# Range that no operator assigns: the test chat can never open the conversation of a real customer.
Phone = Annotated[str, Field(pattern=r"^\+57399555\d{4}$")]


class Thread(BaseModel):
    tenant: Tenant
    phone: Phone


class Message(Thread):
    text: Annotated[str, Field(min_length=1, max_length=2000)]


class Reply(BaseModel):
    # None while a person has the conversation: the agent stays silent.
    reply: str | None
    intent: str | None = None
    node: str | None = None
    trace: list[str] = []
    tool_calls: list[dict[str, Any]] = []
    awaiting_confirmation: bool = False
    escalated: bool = False
    handoff_reason: str | None = None
    summary: str | None = None


def _conversations(request: Request) -> Conversations:
    conversations: Conversations = request.app.state.services.conversations
    return conversations


@router.get("/", include_in_schema=False)
async def page() -> FileResponse:
    return FileResponse(
        _PAGE,
        headers={
            "Content-Security-Policy": "default-src 'self'; script-src 'unsafe-inline'; style-src 'unsafe-inline'; frame-ancestors 'none'"
        },
    )


@router.get("/chat/tenants")
async def tenants(request: Request) -> list[dict[str, str]]:
    services = request.app.state.services
    found = []
    for slug in services.settings.chat_tenants.split(","):
        try:
            context = await services.backend.tenant_context(slug.strip())
        except (BackendError, BackendUnavailable):
            continue
        found.append({"slug": slug.strip(), "name": context["name"]})
    return found


@router.post("/chat")
async def chat(message: Message, request: Request) -> Reply:
    conversations = _conversations(request)
    if await conversations.is_escalated(message.tenant, message.phone):
        return Reply(reply=None, escalated=True)
    try:
        await request.app.state.services.backend.tenant_context(message.tenant)
    except BackendError as error:
        raise HTTPException(404, "Ese negocio no existe.") from error
    except BackendUnavailable:
        pass  # The conversation answers with its own message for outages.
    turn = await conversations.handle(message.tenant, message.phone, message.text)
    if turn.escalated:
        await conversations.set_escalated(message.tenant, message.phone, True)
    return Reply(**{name: getattr(turn, name) for name in Reply.model_fields})


@router.post("/chat/resolve", status_code=204)
async def resolve(thread: Thread, request: Request) -> None:
    """What happens when the advisor closes the conversation in Chatwoot."""
    await _conversations(request).set_escalated(thread.tenant, thread.phone, False)


@router.post("/chat/reset", status_code=204)
async def reset(thread: Thread, request: Request) -> None:
    await _conversations(request).forget(thread.tenant, thread.phone)
