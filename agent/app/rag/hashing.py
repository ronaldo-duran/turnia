# SPDX-License-Identifier: AGPL-3.0-only
"""Local embeddings without a model: a hashed bag of stemmed words.

They match words, not meanings. They let the project run and be tested without keys;
a real deployment should configure EMBEDDINGS_PROVIDER.
"""

import hashlib
import math

from langchain_core.embeddings import Embeddings

from app.text import keywords

_DIMENSIONS = 1024


class HashEmbeddings(Embeddings):
    def embed_query(self, text: str) -> list[float]:
        vector = [0.0] * _DIMENSIONS
        for word in keywords(text):
            digest = hashlib.blake2b(word.encode(), digest_size=8).digest()
            vector[int.from_bytes(digest) % _DIMENSIONS] += 1.0
        vector = [math.sqrt(v) for v in vector]
        norm = math.sqrt(sum(v * v for v in vector)) or 1.0
        return [v / norm for v in vector]

    def embed_documents(self, texts: list[str]) -> list[list[float]]:
        return [self.embed_query(t) for t in texts]
