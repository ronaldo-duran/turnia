# SPDX-License-Identifier: AGPL-3.0-only
from functools import lru_cache
from typing import Literal, Self

from psycopg.conninfo import make_conninfo
from pydantic import SecretStr, model_validator
from pydantic_settings import BaseSettings, SettingsConfigDict

LLMProvider = Literal["fake", "gemini", "openai", "anthropic", "ollama"]
EmbeddingsProvider = Literal["hash", "gemini", "openai", "ollama"]


class Settings(BaseSettings):
    # Compose passes unset variables as empty strings: they mean "use the default".
    model_config = SettingsConfigDict(env_file=None, env_ignore_empty=True, extra="ignore")

    backend_url: str = "http://localhost:8080"
    agent_service_token: SecretStr = SecretStr("")
    backend_timeout_seconds: float = 10
    # Separate values, so a password with any character works.
    db_host: str = "localhost"
    db_port: int = 5432
    db_name: str = "turnia_agent"
    db_user: str = "turnia_agent"
    db_password: SecretStr = SecretStr("")
    db_options: str = ""

    # "fake" is a deterministic, rule-based brain: it needs no key and never leaves the machine.
    llm_provider: LLMProvider = "fake"
    llm_model: str = ""
    llm_api_key: SecretStr = SecretStr("")
    llm_base_url: str = ""
    llm_temperature: float | None = None
    llm_timeout_seconds: float = 30
    # Lets the model adapt informative answers to the tone of the business.
    llm_rephrase: bool = True

    embeddings_provider: EmbeddingsProvider = "hash"
    embeddings_model: str = ""
    embeddings_api_key: SecretStr = SecretStr("")
    embeddings_base_url: str = ""
    rag_top_k: int = 4
    # Cosine similarity under which a passage is not evidence. It depends on the embedding model.
    rag_min_score: float = 0.14
    rag_sync_seconds: int = 300

    # After this silence, a half-finished request is forgotten instead of resumed.
    conversation_ttl_minutes: int = 360
    max_failed_attempts: int = 2

    # Agent bot of Chatwoot. Without a token and a secret, the webhook does not exist.
    chatwoot_url: str = "http://localhost:3000"
    chatwoot_bot_token: SecretStr = SecretStr("")
    chatwoot_webhook_secret: SecretStr = SecretStr("")
    # Token of a user. Only the reminders need it, to look up and create contacts.
    chatwoot_api_token: SecretStr = SecretStr("")
    whatsapp_reminder_template: str = "appointment_reminder"
    whatsapp_template_language: str = "es_CO"

    # Local test chat. It has no login: keep it off in any public deployment.
    chat_enabled: bool = False
    chat_tenants: str = "vet-demo,salon-demo"
    log_level: str = "INFO"

    @model_validator(mode="after")
    def _models_are_explicit(self) -> Self:
        if self.llm_provider != "fake" and not self.llm_model:
            raise ValueError("LLM_MODEL is required when LLM_PROVIDER is not 'fake'")
        if self.embeddings_provider != "hash" and not self.embeddings_model:
            raise ValueError("EMBEDDINGS_MODEL is required when EMBEDDINGS_PROVIDER is not 'hash'")
        return self

    @property
    def chatwoot_enabled(self) -> bool:
        return bool(self.chatwoot_bot_token.get_secret_value() and self.chatwoot_webhook_secret.get_secret_value())

    def database_conninfo(self) -> str:
        return make_conninfo(
            host=self.db_host,
            port=self.db_port,
            dbname=self.db_name,
            user=self.db_user,
            password=self.db_password.get_secret_value(),
            options=self.db_options,
        )


@lru_cache
def get_settings() -> Settings:
    return Settings()
