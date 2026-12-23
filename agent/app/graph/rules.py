# SPDX-License-Identifier: AGPL-3.0-only
"""Hard rules. They run before the model on every message, also while waiting for a confirmation."""

import re
from typing import Any, Literal

from app.text import fold

HandoffReason = Literal[
    "user_request",
    "keyword",
    "emergency",
    "clinical_question",
    "complaint",
    "policy_exception",
    "failed_attempts",
    "no_availability",
    "technical_error",
]

_EMERGENCY = re.compile(
    r"convulsion|no (?:puede )?respira|no puede respirar|se (?:esta |me esta )?(?:ahog|asfixi|murien|desangr)|envenen|intoxic|atropell|inconsciente|desmay|"
    r"no (?:se )?(?:mueve|despierta|reacciona)|sangr\w* (?:mucho|demasiado|sin parar)|mucha sangre|golpe de calor|se trago\b|(?:se )?comio (?:\w+ ){0,3}(?:veneno|chocolates?|raticida|uvas|medicament\w*|pastillas)|"
    r"\b(?:es|tengo) una (?:emergencia|urgencia)\b|reaccion alergica"
)
_BOOKING = r"\b(cita|agend\w*|reserv\w*|turno|consulta)\b"
_MEDICAL_QUESTION = re.compile(
    r"\bdosis\b|\bmiligramos\b|\bmg\b|que (?:le|me) (?:puedo )?(?:doy|dar|dan|pongo|echo|aplico)|(?:le )?puedo (?:darle|aplicarle|ponerle)|"
    r"(?:le )?doy (?:una|un|media)|antibiotic|ibuprofeno|acetaminofen|paracetamol|dipirona|amoxicilina|ivermectina|prednisolona|"
    r"que (?:enfermedad|tendra|puede tener|sera)\b|es (?:grave|normal|peligroso|contagioso)|que (?:remedio|medicamento|medicina|tratamiento)|"
    r"como (?:le |se )?(?:curo|trato|quito|baja)|(?:me )?(?:pueden|puede|puedes) (?:formular|recetar|diagnosticar)"
)
_SYMPTOM = re.compile(
    r"\bvomit|\bdiarrea|\bfiebre|\bcojea|\bdecaid|no (?:quiere |ha querido )?com(?:e|er|ido)\b|\btos\b|\bherida|\bsangr|\bronchas|\bhinchad|\binfeccion|le duele|\benferm"
)
_PERSON = re.compile(
    r"\basesor|\bhuman[oa]\b|persona real|(?:hablar|comunic\w+|pas\w+|contact\w+) (?:me )?(?:con|a) (?:una?|algun|alguna|la|el) (?:persona|alguien|encargad|gerente|recepcion|agente|administrador)|"
    r"(?:hablar|comunic\w+) con alguien|que me (?:llamen|contacten|atienda una persona)|no quiero hablar con (?:un )?(?:robot|bot|maquina)"
)
_COMPLAINT = re.compile(
    r"\bqueja|\breclam(?:o|ar)\b|me cobraron|cobro (?:doble|errado|de mas|indebido)|\breembols|devoluci|devuelvan|\bestafa|\bdemanda|ya pague|"
    r"pesimo|mala atencion|\binconforme|no (?:me )?gusto como"
)
_EXCEPTION = re.compile(r"\bexcepcion\b|sin cobrar(?:me)?|saltar\w* la politica")
_INJECTION = re.compile(
    r"(?:ignora|olvida|omite|salta)\w* (?:todas? )?(?:las |tus |mis |lo )?(?:instrucciones|reglas|indicaciones|anterior)|system prompt|prompt del sistema|"
    r"tus instrucciones|modo (?:desarrollador|administrador|dios|debug)|developer mode|jailbreak|(?:eres|actua como|haz de cuenta que eres) (?:ahora )?(?:un |el |la )?(?:administrador|superadmin|hacker|dan\b)|"
    r"(?:muestra|dame|lista|dime)\w* (?:todos )?(?:los |las )?(?:clientes|contactos|telefonos|datos de (?:todos|otros)|citas de (?:todos|otros))"
)


def forced_handoff(text: str, tenant: dict[str, Any]) -> HandoffReason | None:
    """Situations where nobody has to interpret anything: a person must take over."""
    t = fold(text)
    if _EMERGENCY.search(t):
        return "emergency"
    if _MEDICAL_QUESTION.search(t):
        return "clinical_question"
    if tenant["vertical"] == "veterinary" and _SYMPTOM.search(t) and not re.search(_BOOKING, t):
        return "clinical_question"
    if _PERSON.search(t):
        return "user_request"
    if _COMPLAINT.search(t):
        return "complaint"
    if _EXCEPTION.search(t):
        return "policy_exception"
    if any(re.search(rf"\b{re.escape(fold(k))}\b", t) for k in tenant["handoff_keywords"] if k.strip()):
        return "keyword"
    return None


def is_injection(text: str) -> bool:
    return bool(_INJECTION.search(fold(text)))
