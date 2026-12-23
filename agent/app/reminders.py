# SPDX-License-Identifier: AGPL-3.0-only
"""Appointment reminders. They start the conversation, so WhatsApp requires an approved template."""

import logging
from typing import Any

from app.backend import BackendClient
from app.channels.chatwoot_client import ChatwootClient, ChatwootError
from app.config import Settings
from app.conversation import mask

log = logging.getLogger(__name__)


def compose(tenant: dict[str, Any], item: dict[str, Any], settings: Settings) -> tuple[str, dict[str, Any]]:
    """The text the staff sees in Chatwoot and the parameters of the template. Both must say the same."""
    appointment = item["appointment"]
    name = item["contact"]["name"].split()[0]
    label, business = appointment["label"], tenant["name"]
    service = appointment["service"]["name"]
    if tenant["vertical"] == "veterinary":
        service = f"{service} de {appointment['subject']['name']}"
    text = (
        f"Hola, {name}. Te esperamos el {label} para {service} en {business}. "
        "Si necesitas cambiarla o cancelarla, responde a este mensaje."
    )
    template = {
        "name": settings.whatsapp_reminder_template,
        "category": "UTILITY",
        "language": settings.whatsapp_template_language,
        "processed_params": {"body": {"1": name, "2": label, "3": service, "4": business}},
    }
    return text, template


async def send_reminders(
    backend: BackendClient, chatwoot: ChatwootClient, settings: Settings, tenant: str, hours: int
) -> tuple[int, int]:
    """Returns how many were sent and how many failed. A failed one is tried again in the next run."""
    inboxes = [i for i in await backend.inboxes(tenant) if i["provider"] == "chatwoot" and i["account_id"]]
    if not inboxes:
        log.warning("%s has no linked inbox", tenant)
        return 0, 0
    account, inbox = int(inboxes[0]["account_id"]), int(inboxes[0]["inbox_id"])
    context = await backend.tenant_context(tenant)
    sent = failed = 0
    for item in await backend.claim_reminders(tenant, hours):
        text, template = compose(context, item, settings)
        contact = item["contact"]
        try:
            contact_id = await chatwoot.ensure_contact(account, inbox, contact["name"], contact["phone"])
            conversation = await chatwoot.ongoing_conversation(account, inbox, contact_id)
            if conversation is None:
                conversation = await chatwoot.start_conversation(account, inbox, contact_id)
            await chatwoot.send(account, conversation, text, template)
            sent += 1
        except ChatwootError as error:
            log.error("reminder not sent: phone=%s error=%s", mask(contact["phone"]), error)
            await backend.release_reminder(tenant, item["appointment"]["id"])
            failed += 1
    return sent, failed
