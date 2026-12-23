# SPDX-License-Identifier: AGPL-3.0-only
"""Tools the graph can use. Tenant, phone and contact come from the state, never from the model."""

from dataclasses import dataclass, field
from typing import Any

from app.backend import JSON, BackendClient, BackendError


@dataclass
class Tools:
    """Bound to one conversation turn. `calls` lets the test page and the evaluation see what was used."""

    backend: BackendClient
    tenant: str
    phone: str
    calls: list[JSON] = field(default_factory=list)

    async def _call(self, name: str, method: str, path: str, **kwargs: Any) -> Any:
        call: JSON = {"tool": name, "ok": False}
        self.calls.append(call)
        try:
            result = await self.backend.request(self.tenant, method, path, **kwargs)
        except BackendError as error:
            call["error"] = error.code
            raise
        call["ok"] = True
        return result

    async def tenant_context(self) -> JSON:
        return await self.backend.tenant_context(self.tenant)

    # --- Contacts and subjects ---
    async def find_contact(self) -> JSON | None:
        try:
            contact: JSON = await self._call("find_contact", "GET", f"/contacts/by-phone/{self.phone}")
            return contact
        except BackendError as error:
            if error.status == 404:
                return None
            raise

    async def create_contact(self, name: str) -> JSON:
        contact: JSON = await self._call(
            "create_contact", "POST", "/contacts", json={"name": name, "phone": self.phone}, idempotent=True
        )
        return contact

    async def create_subject(self, contact_id: int, type_: str, name: str, species: str | None = None) -> JSON:
        subject: JSON = await self._call(
            "create_subject",
            "POST",
            "/subjects",
            json={"contact_id": contact_id, "type": type_, "name": name, "species": species},
        )
        return subject

    async def subject_summary(self, contact_id: int, subject_id: int) -> JSON:
        summary: JSON = await self._call(
            "get_subject_summary", "GET", f"/subjects/{subject_id}/summary", params={"contact_id": contact_id}
        )
        return summary

    async def reminders(self, contact_id: int, subject_id: int) -> list[JSON]:
        reminders: list[JSON] = await self._call(
            "get_reminders", "GET", f"/subjects/{subject_id}/reminders", params={"contact_id": contact_id}
        )
        return reminders

    # --- Appointments ---
    async def upcoming_appointments(self, contact_id: int) -> list[JSON]:
        appointments: list[JSON] = await self._call(
            "get_appointments", "GET", f"/contacts/{contact_id}/appointments", params={"upcoming": 1}
        )
        return appointments

    async def availability(
        self,
        service_id: int,
        professional_id: int | None = None,
        date: str | None = None,
        part_of_day: str | None = None,
        limit: int = 5,
        ignore_appointment_id: int | None = None,
    ) -> list[JSON]:
        params = {
            "service_id": service_id,
            "professional_id": professional_id,
            "date": date,
            "part_of_day": part_of_day,
            "limit": limit,
            "ignore_appointment_id": ignore_appointment_id,
        }
        result = await self._call(
            "get_availability", "GET", "/availability", params={k: v for k, v in params.items() if v is not None}
        )
        slots: list[JSON] = result["slots"]
        return slots

    async def create_appointment(
        self, contact_id: int, subject_id: int, service_id: int, professional_id: int, starts_at: str
    ) -> JSON:
        payload = {
            "contact_id": contact_id,
            "subject_id": subject_id,
            "service_id": service_id,
            "professional_id": professional_id,
            "starts_at": starts_at,
        }
        appointment: JSON = await self._call("create_appointment", "POST", "/appointments", json=payload)
        return appointment

    async def confirm_appointment(self, contact_id: int, appointment_id: int) -> JSON:
        appointment: JSON = await self._call(
            "confirm_appointment",
            "POST",
            f"/appointments/{appointment_id}/confirm",
            json={"contact_id": contact_id},
            idempotent=True,
        )
        return appointment

    async def reschedule_appointment(
        self, contact_id: int, appointment_id: int, starts_at: str, professional_id: int
    ) -> JSON:
        payload = {"contact_id": contact_id, "starts_at": starts_at, "professional_id": professional_id}
        appointment: JSON = await self._call(
            "reschedule_appointment", "POST", f"/appointments/{appointment_id}/reschedule", json=payload
        )
        return appointment

    async def cancel_appointment(self, contact_id: int, appointment_id: int) -> JSON:
        payload = {"contact_id": contact_id, "reason": "Cancelada por el cliente en WhatsApp"}
        appointment: JSON = await self._call(
            "cancel_appointment", "POST", f"/appointments/{appointment_id}/cancel", json=payload
        )
        return appointment

    # --- Clinical history sharing and handoff ---
    async def request_record_share(
        self, contact_id: int, subject_id: int, recipient: JSON, authorization_text: str
    ) -> JSON:
        payload = {
            "contact_id": contact_id,
            "recipient_name": recipient["name"],
            "recipient_email": recipient.get("email"),
            "recipient_phone": recipient.get("phone"),
            "authorization_text": authorization_text,
        }
        share: JSON = await self._call(
            "request_record_share", "POST", f"/subjects/{subject_id}/record-share-requests", json=payload
        )
        return share

    async def register_handoff(self, reason: str, summary: str, external_conversation_id: str | None) -> JSON:
        payload = {
            "phone": self.phone,
            "reason": reason,
            "summary": summary[:4000],
            "external_conversation_id": external_conversation_id,
        }
        handoff: JSON = await self._call("register_handoff", "POST", "/handoffs", json=payload)
        return handoff
