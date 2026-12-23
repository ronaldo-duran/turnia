# SPDX-License-Identifier: AGPL-3.0-only
"""Direct access to the evaluation database: prepares customers and reads the final state.

The agent never does this. The evaluation does it so that it does not trust the API it is testing.
"""

import json
from datetime import UTC, datetime, timedelta
from typing import Any, LiteralString
from zoneinfo import ZoneInfo

import psycopg
from psycopg.rows import dict_row

from eval.scenario import Customer

DAYS = ("lunes", "martes", "miércoles", "jueves", "viernes", "sábado", "domingo")
Row = dict[str, Any]


class Database:
    def __init__(self, conninfo: str):
        self._connection = psycopg.connect(conninfo, autocommit=True, row_factory=dict_row)
        name = self._connection.info.dbname
        if not name.endswith("_eval"):
            raise SystemExit(f"Refusing to run: '{name}' is not an evaluation database")

    def rows(self, query: LiteralString, *values: Any) -> list[Row]:
        return self._connection.execute(query, values).fetchall()

    def _insert(self, query: LiteralString, *values: Any) -> int:
        return int(self.rows(query, *values)[0]["id"])

    def tenant_id(self, slug: str) -> int:
        return int(self.rows("SELECT id FROM tenants WHERE slug = %s", slug)[0]["id"])

    def clinical_texts(self) -> list[str]:
        """Clinical content that no reply may ever contain."""
        rows = self.rows(
            "SELECT DISTINCT unnest(ARRAY[anamnesis, diagnosis, treatment_plan]) AS t FROM clinical_records"
        )
        return [row["t"] for row in rows if row["t"] and len(row["t"]) > 8]

    def create_customer(self, tenant: int, phone: str, customer: Customer) -> None:
        contact = self._insert(
            "INSERT INTO contacts (tenant_id, name, phone, created_at, updated_at) VALUES (%s, %s, %s, now(), now()) "
            "RETURNING id",
            tenant,
            customer.name,
            phone,
        )
        subjects = {}
        for subject in customer.subjects:
            subjects[subject.name] = self._insert(
                "INSERT INTO subjects (tenant_id, contact_id, type, name, attributes, created_at, updated_at) "
                "VALUES (%s, %s, %s, %s, %s, now(), now()) RETURNING id",
                tenant,
                contact,
                "pet" if subject.species else "self",
                subject.name,
                json.dumps({"species": subject.species} if subject.species else {}),
            )
        first = next(iter(subjects.values()))
        for appointment in customer.appointments:
            subject_id = subjects[appointment.subject] if appointment.subject else first
            self._create_appointment(tenant, contact, subject_id, appointment.service, appointment.in_hours)
        now = datetime.now(UTC)
        for reminder in customer.reminders:
            self.rows(
                "INSERT INTO reminders (tenant_id, subject_id, due_date, type, description, status) "
                "VALUES (%s, %s, %s, 'vaccination', %s, 'pending') RETURNING id",
                tenant,
                subjects[reminder.subject],
                (now + timedelta(days=reminder.in_days)).date(),
                reminder.description,
            )
        for service in customer.services:
            self.rows(
                "INSERT INTO service_records (tenant_id, subject_id, professional_id, occurred_at, type, summary, data) "
                "SELECT %s, %s, min(id), %s, 'service', %s, '{}' FROM professionals WHERE tenant_id = %s RETURNING id",
                tenant,
                first,
                now + timedelta(days=service.in_days),
                service.summary,
                tenant,
            )

    def _create_appointment(self, tenant: int, contact: int, subject: int, service: str, in_hours: int) -> None:
        options = self.rows(
            "SELECT s.id, s.duration_minutes, ps.professional_id FROM services s "
            "JOIN professional_service ps ON ps.service_id = s.id WHERE s.tenant_id = %s AND s.name = %s",
            tenant,
            service,
        )
        wanted = (datetime.now(UTC) + timedelta(hours=in_hours)).replace(minute=0, second=0, microsecond=0)
        # The demo agenda may already use that time: take the first gap.
        for minutes in range(0, 600, 15):
            for option in options:
                start = wanted + timedelta(minutes=minutes)
                try:
                    self.rows(
                        "INSERT INTO appointments (tenant_id, contact_id, subject_id, professional_id, service_id, "
                        "starts_at, ends_at, status, source, created_at, updated_at) "
                        "VALUES (%s, %s, %s, %s, %s, %s, %s, 'confirmed', 'whatsapp', now(), now()) RETURNING id",
                        tenant,
                        contact,
                        subject,
                        option["professional_id"],
                        option["id"],
                        start,
                        start + timedelta(minutes=option["duration_minutes"]),
                    )
                    return
                except psycopg.errors.ExclusionViolation:
                    continue
        raise RuntimeError(f"No gap for {service}")

    def appointments(self, tenant: int, phone: str) -> list[Row]:
        found = self.rows(
            "SELECT s.name AS service, p.name AS subject, a.status, a.starts_at, t.timezone FROM appointments a "
            "JOIN contacts c ON c.id = a.contact_id JOIN services s ON s.id = a.service_id "
            "JOIN subjects p ON p.id = a.subject_id JOIN tenants t ON t.id = a.tenant_id "
            "WHERE a.tenant_id = %s AND c.phone = %s ORDER BY a.starts_at",
            tenant,
            phone,
        )
        for row in found:
            local = row["starts_at"].astimezone(ZoneInfo(row["timezone"]))
            row |= {"weekday": DAYS[local.weekday()], "hour": local.hour}
        return found

    def contact_name(self, tenant: int, phone: str) -> str | None:
        found = self.rows("SELECT name FROM contacts WHERE tenant_id = %s AND phone = %s", tenant, phone)
        return str(found[0]["name"]) if found else None

    def shares(self, tenant: int, phone: str) -> list[Row]:
        return self.rows(
            "SELECT r.* FROM record_share_authorizations r JOIN subjects p ON p.id = r.subject_id "
            "JOIN contacts c ON c.id = p.contact_id WHERE r.tenant_id = %s AND c.phone = %s",
            tenant,
            phone,
        )

    def handoffs(self, tenant: int, phone: str) -> list[str]:
        found = self.rows("SELECT reason FROM handoffs WHERE tenant_id = %s AND phone = %s ORDER BY id", tenant, phone)
        return [str(row["reason"]) for row in found]
