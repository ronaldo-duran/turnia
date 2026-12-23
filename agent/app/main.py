# SPDX-License-Identifier: AGPL-3.0-only
import logging
from collections.abc import AsyncIterator
from contextlib import asynccontextmanager

from fastapi import FastAPI

from app.channels import chat, chatwoot
from app.config import get_settings
from app.services import open_services


@asynccontextmanager
async def lifespan(app: FastAPI) -> AsyncIterator[None]:
    settings = get_settings()
    logging.basicConfig(level=settings.log_level, format="%(asctime)s %(levelname)s %(name)s %(message)s")
    # httpx logs full URLs, and ours contain phone numbers.
    logging.getLogger("httpx").setLevel(logging.WARNING)
    async with open_services(settings) as services:
        app.state.services = services
        if services.chatwoot:
            await services.chatwoot.recover()
        yield


app = FastAPI(title="Turnia agent", lifespan=lifespan, docs_url=None, redoc_url=None, openapi_url=None)
if get_settings().chatwoot_enabled:
    app.include_router(chatwoot.router)
if get_settings().chat_enabled:
    app.include_router(chat.router)


@app.get("/health")
async def health() -> dict[str, str]:
    async with app.state.services.pool.connection() as connection:
        await connection.execute("SELECT 1")
    return {"status": "ok"}
