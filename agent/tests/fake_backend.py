# SPDX-License-Identifier: AGPL-3.0-only
"""In-memory version of the Laravel API, served through respx. Same routes, fields and error codes."""

import json
import re
from datetime import datetime, timedelta
from typing import Any
from zoneinfo import ZoneInfo

import httpx

JSON = dict[str, Any]
ZONE = ZoneInfo("America/Bogota")
DAYS = ["lunes", "martes", "miércoles", "jueves", "viernes", "sábado", "domingo"]


def error(code: str, status: int) -> httpx.Response:
    return httpx.Response(status, json={"error": code, "message": code})


class FakeBackend:
    def __init__(self, vertical: str = "veterinary"):
        self.now = datetime.now(ZONE)
        vet = vertical == "veterinary"
        names = ["Consulta general", "Vacunación"] if vet else ["Corte", "Color"]
        self.context: JSON = {
            "name": "Negocio de prueba",
            "slug": "test",
            "vertical": vertical,
            "timezone": "America/Bogota",
            "today": self.now.date().isoformat(),
            "subject_label": {"singular": "mascota", "plural": "mascotas"}
            if vet
            else {"singular": "cliente", "plural": "clientes"},
            "subject_types": ["pet" if vet else "self"],
            "agent_tone": "cercano",
            "business_hours": "Lunes a sábado de 8:00 a. m. a 6:00 p. m.",
            "handoff_keywords": ["gerente"],
            "clinical_records_enabled": vet,
            "policies": {"min_booking_notice_hours": 2, "cancellation_policy_hours": 12},
            "services": [
                {"id": i, "name": n, "description": None, "duration_minutes": 30, "price": 10000.0 * i}
                for i, n in enumerate(names, 1)
            ],
            "professionals": [{"id": 1, "name": "Laura Mejía", "specialty": None, "service_ids": [1, 2]}],
        }
        self.contacts: dict[str, JSON] = {}
        self.appointments: list[JSON] = []
        self.shares: list[JSON] = []
        self.handoffs: list[JSON] = []
        self.released: list[int] = []
        self.requests: list[tuple[str, str]] = []
        self.taken: set[str] = set()
        self.fail_next_booking: str | None = None
        self.down = False
        self._id = 100

    def new_id(self) -> int:
        self._id += 1
        return self._id

    def add_contact(self, phone: str, name: str, *subjects: str) -> JSON:
        type_ = self.context["subject_types"][0]
        contact = {"id": self.new_id(), "name": name, "phone": phone, "subjects": []}
        contact["subjects"] = [{"id": self.new_id(), "name": s, "type": type_, "species": "perro"} for s in subjects]
        self.contacts[phone] = contact
        return contact

    def label(self, starts_at: str) -> str:
        at = datetime.fromisoformat(starts_at)
        return f"{DAYS[at.weekday()]} {at.day}, {at:%H:%M}"

    def add_appointment(self, contact: JSON, hours_ahead: float = 72, service: int = 0, subject: int = 0) -> JSON:
        starts_at = (self.now + timedelta(hours=hours_ahead)).replace(minute=0, second=0, microsecond=0).isoformat()
        return self._appointment(contact, contact["subjects"][subject], self.context["services"][service], starts_at)

    def _appointment(self, contact: JSON, subject: JSON, service: JSON, starts_at: str) -> JSON:
        appointment = {
            "id": self.new_id(),
            "contact_id": contact["id"],
            "subject": {"id": subject["id"], "name": subject["name"]},
            "service": {"id": service["id"], "name": service["name"]},
            "professional": {"id": 1, "name": "Laura Mejía"},
            "starts_at": starts_at,
            "label": self.label(starts_at),
            "status": "pending_confirmation",
        }
        self.appointments.append(appointment)
        return appointment

    def slots(self, params: httpx.QueryParams) -> list[JSON]:
        """Every half hour from 8 to 12 and from 14 to 18, starting tomorrow."""
        found = []
        for offset in range(1, 15):
            day = self.now.date() + timedelta(days=offset)
            if params.get("date") not in (None, day.isoformat()):
                continue
            for minutes in [*range(480, 720, 30), *range(840, 1080, 30)]:
                if params.get("part_of_day") not in (None, "morning" if minutes < 720 else "afternoon"):
                    continue
                starts_at = datetime(day.year, day.month, day.day, minutes // 60, minutes % 60, tzinfo=ZONE).isoformat()
                if starts_at not in self.taken:
                    found.append(
                        {
                            "starts_at": starts_at,
                            "label": self.label(starts_at),
                            "professional": {"id": 1, "name": "Laura Mejía"},
                        }
                    )
        return found[: int(params.get("limit", 5))]

    def __call__(self, request: httpx.Request) -> httpx.Response:
        assert request.headers.get("X-Tenant") == "test" or "/channel-inboxes/" in request.url.path
        assert request.headers["Authorization"] == "Bearer secret"
        if self.down:
            return httpx.Response(503)
        path = request.url.path.removeprefix("/api/agent")
        body: JSON = json.loads(request.content) if request.content else {}
        self.requests.append((request.method, path))
        for method, pattern, handler in self._routes():
            if request.method == method and (match := re.fullmatch(pattern, path)):
                result = handler(*match.groups(), body if method == "POST" else request.url.params)
                return result if isinstance(result, httpx.Response) else httpx.Response(200, json=result)
        return error("not_found", 404)

    def _routes(self) -> list[tuple[str, str, Any]]:
        return [
            ("GET", "/tenant-context", lambda q: self.context),
            ("GET", r"/contacts/by-phone/(.+)", lambda phone, q: self.contacts.get(phone) or error("not_found", 404)),
            ("POST", "/contacts", lambda b: self.contacts.get(b["phone"]) or self.add_contact(b["phone"], b["name"])),
            (
                "GET",
                r"/contacts/(\d+)/appointments",
                lambda id_, q: [
                    a for a in self.appointments if a["contact_id"] == int(id_) and a["status"] != "cancelled"
                ],
            ),
            ("POST", "/subjects", self._create_subject),
            ("GET", r"/subjects/(\d+)/summary", self._summary),
            (
                "GET",
                r"/subjects/(\d+)/reminders",
                lambda id_, q: [{"type": "control", "description": "Control general", "due_date": "2026-05-04"}],
            ),
            (
                "POST",
                r"/subjects/(\d+)/record-share-requests",
                lambda id_, b: self.shares.append({"subject_id": int(id_), **b}) or {"id": 1, "status": "requested"},
            ),
            ("GET", "/availability", lambda q: {"slots": self.slots(q)}),
            ("POST", "/appointments", self._book),
            ("POST", r"/appointments/(\d+)/(confirm|reschedule|cancel)", self._change),
            (
                "GET",
                "/knowledge-documents",
                lambda q: [{"id": 1, "title": "Parqueadero", "content": "Hay parqueadero gratis para clientes."}],
            ),
            ("GET", "/channel-inboxes/chatwoot/1", lambda q: {"tenant": "test", "team_id": "3"}),
            ("GET", "/channel-inboxes", lambda q: [{"provider": "chatwoot", "inbox_id": "1", "account_id": "1"}]),
            ("POST", "/appointments/claim-reminders", self._claim),
            ("POST", r"/appointments/(\d+)/release-reminder", lambda id_, b: self.released.append(int(id_)) or {}),
            ("POST", "/handoffs", lambda b: self.handoffs.append(b) or {"id": 1, "status": "open"}),
        ]

    def _owner(self, contact_id: int) -> JSON:
        return next(c for c in self.contacts.values() if c["id"] == contact_id)

    def _create_subject(self, body: JSON) -> JSON:
        subject = {"id": self.new_id(), "name": body["name"], "type": body["type"], "species": body["species"]}
        self._owner(body["contact_id"])["subjects"].append(subject)
        return subject

    def _summary(self, id_: str, params: httpx.QueryParams) -> JSON:
        subject = next(s for s in self._owner(int(params["contact_id"]))["subjects"] if s["id"] == int(id_))
        if self.context["vertical"] == "veterinary":
            rabies = {"vaccine": "Rabia", "applied_at": "2026-01-10", "next_due_at": "2027-01-10"}
            return {
                "id": subject["id"],
                "name": subject["name"],
                "vaccinations": [rabies],
                "last_visit_date": "2026-01-10",
            }
        return {
            "id": subject["id"],
            "name": subject["name"],
            "services": [{"date": "2026-01-10", "summary": "Color de raíz", "professional": "Laura Mejía"}],
        }

    def _book(self, body: JSON) -> Any:
        if self.fail_next_booking:
            code, self.fail_next_booking = self.fail_next_booking, None
            self.taken.add(body["starts_at"])
            return error(code, 409)
        contact = self._owner(body["contact_id"])
        subject = next(s for s in contact["subjects"] if s["id"] == body["subject_id"])
        service = next(s for s in self.context["services"] if s["id"] == body["service_id"])
        self.taken.add(body["starts_at"])
        return self._appointment(contact, subject, service, body["starts_at"])

    def _claim(self, body: JSON) -> list[JSON]:
        return [{"contact": self._owner(a["contact_id"]), "appointment": a} for a in self.appointments]

    def _change(self, id_: str, action: str, body: JSON) -> Any:
        appointment = next(
            (a for a in self.appointments if a["id"] == int(id_) and a["contact_id"] == body["contact_id"]), None
        )
        if appointment is None:
            return error("not_found", 404)
        if action == "reschedule":
            appointment |= {"starts_at": body["starts_at"], "label": self.label(body["starts_at"])}
        else:
            appointment["status"] = {"confirm": "confirmed", "cancel": "cancelled"}[action]
        return appointment

    @property
    def writes(self) -> list[str]:
        return [path for method, path in self.requests if method == "POST"]
