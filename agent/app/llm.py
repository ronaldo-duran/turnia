# SPDX-License-Identifier: AGPL-3.0-only
"""Builds the chat and embedding models. The rest of the code does not know the provider."""

from typing import Any

from langchain.chat_models import init_chat_model
from langchain.embeddings import init_embeddings
from langchain_core.embeddings import Embeddings
from langchain_core.language_models import BaseChatModel

from app.config import Settings

_LANGCHAIN_NAMES = {"gemini": "google_genai", "openai": "openai", "anthropic": "anthropic", "ollama": "ollama"}


def build_chat_model(settings: Settings) -> BaseChatModel:
    provider = settings.llm_provider
    options: dict[str, Any] = {}
    # Some recent models reject the parameter, so it is only sent when it is configured.
    if settings.llm_temperature is not None:
        options["temperature"] = settings.llm_temperature
    if settings.llm_base_url:
        options["base_url"] = settings.llm_base_url
    if provider == "ollama":
        options["client_kwargs"] = {"timeout": settings.llm_timeout_seconds}
    else:
        options |= {"timeout": settings.llm_timeout_seconds, "max_retries": 2}
        if key := settings.llm_api_key.get_secret_value():
            options["api_key"] = key
    model = init_chat_model(settings.llm_model, model_provider=_LANGCHAIN_NAMES[provider], **options)
    assert isinstance(model, BaseChatModel)
    return model


def build_embeddings(settings: Settings) -> Embeddings:
    provider = settings.embeddings_provider
    if provider == "hash":
        from app.rag.hashing import HashEmbeddings

        return HashEmbeddings()
    options: dict[str, Any] = {}
    if settings.embeddings_base_url:
        options["base_url"] = settings.embeddings_base_url
    if key := settings.embeddings_api_key.get_secret_value():
        options["api_key"] = key
    model = init_embeddings(settings.embeddings_model, provider=_LANGCHAIN_NAMES[provider], **options)
    assert isinstance(model, Embeddings)
    return model
