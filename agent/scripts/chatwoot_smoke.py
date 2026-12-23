# SPDX-License-Identifier: AGPL-3.0-only
"""Whole path without WhatsApp: a customer writes in the "Simulador" inbox, Chatwoot calls the agent, the agent answers.

`make chatwoot-smoke` runs it inside the agent container. It leaves its conversations in Chatwoot.
"""

import os
import sys
import time
from typing import Any

import httpx

URL = os.environ["CHATWOOT_URL"]
api = httpx.Client(headers={"api_access_token": os.environ["CHATWOOT_API_TOKEN"]}, timeout=15)
public = httpx.Client(base_url=f"{URL}/public/api/v1/inboxes", timeout=15)


def get(path: str) -> Any:
    response = api.get(f"{URL}/api/v1/{path}")
    response.raise_for_status()
    return response.json()


class Customer:
    def __init__(self, tenant: str, phone: str):
        self.account = next(a["id"] for a in get("profile")["accounts"] if a["name"] == tenant)
        inboxes = get(f"accounts/{self.account}/inboxes")["payload"]
        self.inbox = next(i["inbox_identifier"] for i in inboxes if i["channel_type"] == "Channel::Api")
        found = get(f"accounts/{self.account}/contacts/search?q=%2B{phone.lstrip('+')}")["payload"]
        if found:
            self.source = next(i["source_id"] for i in found[0]["contact_inboxes"])
        else:
            body = {"name": "Cliente simulado", "phone_number": phone}
            self.source = public.post(f"/{self.inbox}/contacts", json=body).raise_for_status().json()["source_id"]
        conversations = f"/{self.inbox}/contacts/{self.source}/conversations"
        self.conversation = public.post(conversations).raise_for_status().json()["id"]
        self.path = f"{conversations}/{self.conversation}/messages"

    def messages(self) -> list[dict[str, Any]]:
        found: list[dict[str, Any]] = get(f"accounts/{self.account}/conversations/{self.conversation}/messages")[
            "payload"
        ]
        return found

    def status(self) -> str:
        return str(get(f"accounts/{self.account}/conversations/{self.conversation}")["status"])

    def say(self, text: str, expect_reply: bool = True) -> str:
        print(f"> {text}")
        before = len([m for m in self.messages() if m["message_type"] == 1 and not m["private"]])
        public.post(self.path, json={"content": text}).raise_for_status()
        for _ in range(40 if expect_reply else 8):
            time.sleep(0.5)
            replies = [m for m in self.messages() if m["message_type"] == 1 and not m["private"]]
            if len(replies) > before:
                print(replies[-1]["content"], "\n")
                return str(replies[-1]["content"])
        print("(no reply)\n")
        return ""


def check(what: str, ok: bool) -> None:
    print(("PASS" if ok else "FAIL"), what)
    if not ok:
        sys.exit(1)


customer = Customer("vet-demo", f"+57399555{5000 + int(time.time()) % 5000}")
check("a new conversation belongs to the agent", customer.status() == "pending")
check("the agent answers", "lunes" in customer.say("¿a qué hora abren?"))
customer.say("quiero una consulta general el próximo martes")
customer.say("Soy Ana Prueba y mi perro se llama Toby")
customer.say("sí")
answer = customer.say("la primera")
check("the agent asks before booking", "¿La agendo?" in answer)
check("the agent books", "quedó agendada" in customer.say("sí"))
customer.say("quiero hablar con un asesor")
for _ in range(20):
    if customer.status() == "open":
        break
    time.sleep(0.5)
check("the conversation is open for a person", customer.status() == "open")
notes = [m["content"] for m in customer.messages() if m["private"]]
check("a private note has the summary", len(notes) == 1 and "Ana Prueba" in notes[0])
team = get(f"accounts/{customer.account}/conversations/{customer.conversation}")["meta"].get("team") or {}
check("the team is assigned", team.get("name") == "recepción")
check("the agent is silent", customer.say("¿siguen ahí?", expect_reply=False) == "")
resolve = f"{URL}/api/v1/accounts/{customer.account}/conversations/{customer.conversation}/toggle_status"
api.post(resolve, json={"status": "resolved"}).raise_for_status()
check("after resolving, the agent answers again", customer.say("¿tienen parqueadero?") != "")
