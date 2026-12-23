# SPDX-License-Identifier: AGPL-3.0-only
"""Knowledge base of each business: chunks, index and search."""

import hashlib
import json
import logging
import math
import time
from typing import Any, Protocol

from langchain_core.embeddings import Embeddings
from pgvector import Vector
from pgvector.psycopg import register_vector_async
from psycopg import AsyncConnection
from psycopg_pool import AsyncConnectionPool

from app.backend import BackendClient

log = logging.getLogger(__name__)
_CHUNK = 900


class KnowledgeBase(Protocol):
    async def search(self, tenant: str, question: str, extra: list[str]) -> list[str]:
        """Passages that may answer the question. `extra` are live facts that are not in the index."""
        ...


def chunk(title: str, content: str, size: int = _CHUNK) -> list[str]:
    """Joins whole paragraphs up to the size. Each chunk starts with the title of its document."""
    chunks: list[str] = []
    current = ""
    for paragraph in (p.strip() for p in content.split("\n\n")):
        if not paragraph:
            continue
        if current and len(current) + len(paragraph) > size:
            chunks.append(current)
            current = ""
        current = f"{current}\n{paragraph}" if current else paragraph
    return [f"{title}\n{c}" for c in [*chunks, current] if c]


def _similarity(a: list[float], b: list[float]) -> float:
    dot = sum(x * y for x, y in zip(a, b, strict=True))
    return dot / ((math.hypot(*a) * math.hypot(*b)) or 1.0)


class VectorKnowledge:
    SCHEMA = """
        CREATE EXTENSION IF NOT EXISTS vector;
        CREATE TABLE IF NOT EXISTS knowledge_index (
            tenant text NOT NULL, model text NOT NULL, signature text NOT NULL, indexed_at timestamptz NOT NULL DEFAULT now(), PRIMARY KEY (tenant, model)
        );
        CREATE TABLE IF NOT EXISTS knowledge_chunks (
            id bigint GENERATED ALWAYS AS IDENTITY PRIMARY KEY, tenant text NOT NULL, model text NOT NULL, document_id bigint NOT NULL, content text NOT NULL, embedding vector NOT NULL
        );
        CREATE INDEX IF NOT EXISTS knowledge_chunks_tenant ON knowledge_chunks (tenant, model);
    """

    def __init__(
        self,
        pool: AsyncConnectionPool[Any],
        embeddings: Embeddings,
        backend: BackendClient,
        model: str,
        top_k: int,
        min_score: float,
        sync_seconds: int,
    ):
        self._pool, self._embeddings, self._backend, self._model = pool, embeddings, backend, model
        self._top_k, self._min_score, self._sync_seconds = top_k, min_score, sync_seconds
        self._checked: dict[str, float] = {}

    async def setup(self) -> None:
        async with self._pool.connection() as connection:
            await connection.execute(self.SCHEMA)

    async def sync(self, tenant: str, force: bool = False) -> int | None:
        """Rebuilds the index if the documents changed. Returns the number of chunks, or None if nothing changed."""
        documents = await self._backend.knowledge_documents(tenant)
        signature = hashlib.sha256(
            json.dumps([[d["id"], d["title"], d["content"]] for d in documents]).encode()
        ).hexdigest()
        async with self._pool.connection() as connection:
            row = await (
                await connection.execute(
                    "SELECT signature FROM knowledge_index WHERE tenant = %s AND model = %s", (tenant, self._model)
                )
            ).fetchone()
        if row and row[0] == signature and not force:
            return None
        chunks = [(d["id"], c) for d in documents for c in chunk(d["title"], d["content"])]
        vectors = await self._embeddings.aembed_documents([c for _, c in chunks]) if chunks else []
        async with self._pool.connection() as connection, connection.transaction():
            await register_vector_async(connection)
            await connection.execute("DELETE FROM knowledge_chunks WHERE tenant = %s", (tenant,))
            await self._insert(connection, tenant, chunks, vectors)
            await connection.execute(
                "INSERT INTO knowledge_index (tenant, model, signature) VALUES (%s, %s, %s) "
                "ON CONFLICT (tenant, model) DO UPDATE SET signature = EXCLUDED.signature, indexed_at = now()",
                (tenant, self._model, signature),
            )
            await connection.execute(
                "DELETE FROM knowledge_index WHERE tenant = %s AND model <> %s", (tenant, self._model)
            )
        log.info("knowledge indexed: tenant=%s chunks=%s", tenant, len(chunks))
        return len(chunks)

    async def _insert(
        self, connection: AsyncConnection[Any], tenant: str, chunks: list[tuple[int, str]], vectors: list[list[float]]
    ) -> None:
        async with connection.cursor() as cursor:
            await cursor.executemany(
                "INSERT INTO knowledge_chunks (tenant, model, document_id, content, embedding) VALUES (%s, %s, %s, %s, %s)",
                [
                    (tenant, self._model, document_id, content, Vector(vector))
                    for (document_id, content), vector in zip(chunks, vectors, strict=True)
                ],
            )

    async def search(self, tenant: str, question: str, extra: list[str]) -> list[str]:
        if time.monotonic() - self._checked.get(tenant, -math.inf) > self._sync_seconds:
            await self.sync(tenant)
            self._checked[tenant] = time.monotonic()
        query = await self._embeddings.aembed_query(question)
        async with self._pool.connection() as connection:
            await register_vector_async(connection)
            rows = await (
                await connection.execute(
                    "SELECT content, 1 - (embedding <=> %(q)s) AS score FROM knowledge_chunks WHERE tenant = %(t)s AND model = %(m)s ORDER BY embedding <=> %(q)s LIMIT %(k)s",
                    {"q": Vector(query), "t": tenant, "m": self._model, "k": self._top_k},
                )
            ).fetchall()
        scored = [(float(score), content) for content, score in rows]
        if extra:
            vectors = await self._embeddings.aembed_documents(extra)
            scored += [(_similarity(query, v), text) for text, v in zip(extra, vectors, strict=True)]
        scored.sort(key=lambda item: item[0], reverse=True)
        return [text for score, text in scored if score >= self._min_score][: self._top_k + 2]
