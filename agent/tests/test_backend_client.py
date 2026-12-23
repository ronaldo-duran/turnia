# SPDX-License-Identifier: AGPL-3.0-only
import httpx
import pytest
import respx

from app.backend import BackendClient, BackendError, BackendUnavailable
from app.tools.base import Tools

BASE = "http://backend/api/agent"


@pytest.fixture
def tools(client: BackendClient) -> Tools:
    return Tools(client, "test", "+573995550001")


async def test_requests_carry_the_tenant_and_the_token(tools: Tools, respx_mock: respx.MockRouter) -> None:
    route = respx_mock.get(f"{BASE}/contacts/by-phone/+573995550001").respond(json={"id": 1})

    assert await tools.find_contact() == {"id": 1}
    assert route.calls.last.request.headers["X-Tenant"] == "test"
    assert route.calls.last.request.headers["Authorization"] == "Bearer secret"
    assert tools.calls == [{"tool": "find_contact", "ok": True}]


async def test_an_unknown_contact_is_not_an_error(tools: Tools, respx_mock: respx.MockRouter) -> None:
    respx_mock.get(url__startswith=f"{BASE}/contacts").respond(404, json={"error": "not_found", "message": ""})

    assert await tools.find_contact() is None


async def test_reads_are_retried(tools: Tools, respx_mock: respx.MockRouter) -> None:
    route = respx_mock.get(f"{BASE}/availability")
    route.side_effect = [httpx.ReadTimeout("slow"), httpx.Response(503), httpx.Response(200, json={"slots": []})]

    assert await tools.availability(1, date="2026-03-04") == []
    assert route.call_count == 3
    assert dict(route.calls.last.request.url.params) == {"service_id": "1", "date": "2026-03-04", "limit": "5"}


async def test_a_booking_that_may_have_arrived_is_never_repeated(tools: Tools, respx_mock: respx.MockRouter) -> None:
    route = respx_mock.post(f"{BASE}/appointments").mock(side_effect=httpx.ReadTimeout("slow"))

    with pytest.raises(BackendUnavailable):
        await tools.create_appointment(1, 2, 3, 4, "2026-03-04T10:00:00-05:00")
    assert route.call_count == 1


async def test_a_booking_that_never_left_is_retried(tools: Tools, respx_mock: respx.MockRouter) -> None:
    route = respx_mock.post(f"{BASE}/appointments")
    route.side_effect = [httpx.ConnectError("refused"), httpx.Response(201, json={"id": 9})]

    assert (await tools.create_appointment(1, 2, 3, 4, "2026-03-04T10:00:00-05:00"))["id"] == 9


async def test_business_errors_keep_their_code(tools: Tools, respx_mock: respx.MockRouter) -> None:
    respx_mock.post(f"{BASE}/appointments").respond(409, json={"error": "slot_unavailable", "message": "x"})

    with pytest.raises(BackendError) as raised:
        await tools.create_appointment(1, 2, 3, 4, "2026-03-04T10:00:00-05:00")
    assert raised.value.code == "slot_unavailable"
    assert tools.calls == [{"tool": "create_appointment", "ok": False, "error": "slot_unavailable"}]


async def test_a_rejected_token_is_an_outage_not_a_business_error(tools: Tools, respx_mock: respx.MockRouter) -> None:
    respx_mock.get(f"{BASE}/tenant-context").respond(401, json={"error": "unauthenticated"})

    with pytest.raises(BackendUnavailable):
        await tools.tenant_context()


async def test_every_tool_sends_what_the_api_expects(tools: Tools, respx_mock: respx.MockRouter) -> None:
    respx_mock.route(host="backend").respond(json={})
    await tools.create_contact("Ana")
    await tools.create_subject(1, "pet", "Toby", "perro")
    await tools.subject_summary(1, 2)
    await tools.reminders(1, 2)
    await tools.upcoming_appointments(1)
    await tools.confirm_appointment(1, 5)
    await tools.reschedule_appointment(1, 5, "2026-03-04T10:00:00-05:00", 4)
    await tools.cancel_appointment(1, 5)
    await tools.request_record_share(1, 2, {"name": "Clínica", "email": "a@example.com"}, "Sí")
    await tools.register_handoff("user_request", "x" * 5000, "77")

    sent = [(c.request.method, c.request.url.path.removeprefix("/api/agent")) for c in respx_mock.calls]
    assert sent == [
        ("POST", "/contacts"),
        ("POST", "/subjects"),
        ("GET", "/subjects/2/summary"),
        ("GET", "/subjects/2/reminders"),
        ("GET", "/contacts/1/appointments"),
        ("POST", "/appointments/5/confirm"),
        ("POST", "/appointments/5/reschedule"),
        ("POST", "/appointments/5/cancel"),
        ("POST", "/subjects/2/record-share-requests"),
        ("POST", "/handoffs"),
    ]
    assert len(respx_mock.calls.last.request.content) < 4300
