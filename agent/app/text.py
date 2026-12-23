# SPDX-License-Identifier: AGPL-3.0-only
"""Deterministic Spanish text helpers: matching, dates and times."""

import re
import unicodedata
from datetime import date, timedelta
from difflib import SequenceMatcher

WEEKDAYS = ["lunes", "martes", "miercoles", "jueves", "viernes", "sabado", "domingo"]
MONTHS = [
    "enero",
    "febrero",
    "marzo",
    "abril",
    "mayo",
    "junio",
    "julio",
    "agosto",
    "septiembre",
    "octubre",
    "noviembre",
    "diciembre",
]
STOPWORDS = frozenset(
    [
        "a",
        "al",
        "algo",
        "ante",
        "cerca",
        "con",
        "cual",
        "cuales",
        "cuando",
        "de",
        "del",
        "desde",
        "el",
        "ella",
        "en",
        "entre",
        "es",
        "esta",
        "este",
        "esto",
        "ese",
        "eso",
        "hay",
        "hasta",
        "la",
        "las",
        "le",
        "les",
        "lo",
        "los",
        "me",
        "mi",
        "mis",
        "muy",
        "no",
        "nos",
        "o",
        "para",
        "pero",
        "por",
        "porque",
        "que",
        "quien",
        "se",
        "ser",
        "si",
        "sin",
        "sobre",
        "son",
        "su",
        "sus",
        "te",
        "tengo",
        "tiene",
        "tienen",
        "tu",
        "tus",
        "u",
        "un",
        "una",
        "unos",
        "unas",
        "hora",
        "horas",
        "uds",
        "ustedes",
        "usted",
        "y",
        "ya",
        "yo",
        "hola",
        "buenas",
        "buenos",
        "dias",
        "tardes",
        "noches",
        "gracias",
        "favor",
        "hace",
        "hacen",
        "hacer",
        "ofrecen",
        "dan",
        "venden",
        "quiero",
        "quisiera",
        "puedo",
        "puede",
        "saber",
    ]
)

# Different words for the same thing, so that rules and local embeddings find them.
SYNONYMS = {
    **dict.fromkeys(
        ("abren", "abre", "abierto", "abiertos", "cierran", "cierra", "atienden", "atiende", "atendemos", "abrimos"),
        "horario",
    ),
    **dict.fromkeys(("cuesta", "cuestan", "vale", "valen", "valor", "cobran", "sale"), "precio"),
    **dict.fromkeys(("direccion", "ubicados", "ubicadas", "quedan", "queda", "estamos", "estan"), "ubicacion"),
    **dict.fromkeys(("dura", "duran", "demora", "tarda", "demoran", "tardan"), "duracion"),
    **dict.fromkeys(("parquear", "parqueo", "estacionamiento", "estacionar"), "parqueadero"),
    "donde": "ubicacion",
}


def fold(text: str) -> str:
    """Lowercase, without accents, single spaces."""
    decomposed = unicodedata.normalize("NFD", text.lower())
    plain = "".join(c for c in decomposed if not unicodedata.combining(c))
    return re.sub(r"\s+", " ", plain).strip()


def stem(word: str) -> str:
    """Crude on purpose: enough to match singular, plural and common verb forms."""
    for suffix in (
        "ciones",
        "cion",
        "amos",
        "emos",
        "imos",
        "aron",
        "ando",
        "iendo",
        "arlo",
        "arla",
        "ar",
        "er",
        "ir",
        "es",
        "an",
        "en",
        "as",
        "os",
        "s",
        "a",
        "o",
        "e",
    ):
        if word.endswith(suffix) and len(word) - len(suffix) >= 3:
            return word[: -len(suffix)]
    return word


def keywords(text: str) -> list[str]:
    words = (SYNONYMS.get(w, w) for w in re.findall(r"[a-z0-9]+", fold(text)))
    return [stem(w) for w in words if w not in STOPWORDS and len(w) > 1]


def best_match(query: str, names: list[str], threshold: float = 0.82) -> str | None:
    """The name mentioned in the query, tolerating typos. None if nothing is close enough."""
    q = fold(query)
    if not q:
        return None
    exact = [n for n in names if re.search(rf"\b{re.escape(fold(n))}\b", q) or fold(n) == q]
    if exact:
        return max(exact, key=len)
    query_words = keywords(query)
    raw_words = [w for w in q.split() if w not in STOPWORDS]
    best: tuple[float, str] | None = None
    for name in names:
        words = keywords(name)
        if not words or not query_words:
            continue
        # The first word identifies the item: "consulta" for "Consulta general".
        scores = [max(SequenceMatcher(None, w, q_).ratio() for q_ in query_words) for w in words]
        whole = max((SequenceMatcher(None, fold(name).split()[0], w).ratio() for w in raw_words), default=0)
        score = max(scores[0], sum(scores) / len(scores), whole)
        if score >= threshold and (best is None or score > best[0]):
            best = (score, name)
    return best[1] if best else None


def match_person(query: str, names: list[str]) -> str | None:
    """The person mentioned in the query. None if the name fits several: "Natalia" with two Natalias."""
    words = set(re.findall(r"\w+", fold(query)))
    scores = {name: sum(word in words for word in fold(name).split()) for name in names}
    first_names = [name for name in names if fold(name).split()[0] in words]
    best = [name for name in first_names if scores[name] == max(scores[n] for n in first_names)]
    return best[0] if len(best) == 1 else None


def _in_future(year: int, month: int, day: int, today: date) -> date | None:
    try:
        found = date(year, month, day)
        return found if found >= today else date(year + 1, month, day)
    except ValueError:
        return None


def parse_date(text: str, today: date) -> date | None:
    t = fold(text)
    if "pasado manana" in t:
        return today + timedelta(days=2)
    if match := re.search(rf"\b(\d{{1,2}}) de ({'|'.join(MONTHS)})\b", t):
        return _in_future(today.year, MONTHS.index(match[2]) + 1, int(match[1]), today)
    if match := re.search(r"\b(\d{4})-(\d{2})-(\d{2})\b", t):
        try:
            return date(int(match[1]), int(match[2]), int(match[3]))
        except ValueError:
            return None
    if match := re.search(r"\b(\d{1,2})/(\d{1,2})\b", t):
        return _in_future(today.year, int(match[2]), int(match[1]), today) if int(match[2]) in range(1, 13) else None
    if match := re.search(rf"\b({'|'.join(WEEKDAYS)})\b", t):
        return today + timedelta(days=(WEEKDAYS.index(match[1]) - today.weekday()) % 7 or 7)
    if re.search(r"\bhoy\b", t):
        return today
    if re.search(r"(?<!la )\bmanana\b", t):
        return today + timedelta(days=1)
    return None


def parse_part_of_day(text: str) -> str | None:
    t = fold(text)
    if re.search(r"\b(en|por|de) la manana\b|\btemprano\b", t):
        return "morning"
    if re.search(r"\b(en|por|de) la (tarde|noche)\b|\bdespues de(l)? (medio ?dia|almuerzo)\b", t):
        return "afternoon"
    return None


def parse_time(text: str) -> str | None:
    """HH:MM in 24 hours. Without a. m./p. m., 1 to 6 means the afternoon: nobody opens at 3 a. m."""
    t = re.sub(r"([ap])\. ?m\.?", r"\1m", fold(text))
    match = re.search(
        r"\b(\d{1,2}):(\d{2})\s*(am|pm)?|\b(\d{1,2})\s*(am|pm)\b|\ba las? (\d{1,2})\b(?! de (?:"
        + "|".join(MONTHS)
        + "))",
        t,
    )
    if not match:
        return None
    hour = int(match[1] or match[4] or match[6])
    minute = int(match[2] or 0)
    half = match[3] or match[5]
    if "y media" in t[match.end() : match.end() + 10]:
        minute = 30
    if half == "pm" or (half is None and (parse_part_of_day(t) == "afternoon" or 1 <= hour <= 6)):
        hour = hour + 12 if hour < 12 else hour
    elif half == "am" and hour == 12:
        hour = 0
    return f"{hour:02d}:{minute:02d}" if hour < 24 and minute < 60 else None


def parse_option(text: str) -> int | None:
    """Position in a list that was just shown, starting at 1."""
    t = fold(text)
    ordinals = {"primer": 1, "segund": 2, "tercer": 3, "cuart": 4, "quint": 5}
    if match := re.search(r"\b(primer|segund|tercer|cuart|quint)[oa]?\b", t):
        return ordinals[match[1]]
    if match := re.fullmatch(
        r"(?:(?:si|dale|listo|ok),? )?(?:la |el |opcion |numero |la opcion |el numero |la numero )?(\d)[.)]?(?:,? (?:por favor|porfa|gracias|esta bien))?",
        t,
    ):
        return int(match[1])
    if match := re.search(r"\bopcion (\d)\b", t):
        return int(match[1])
    return None


def numbers(text: str) -> set[str]:
    """Every figure in the text, normalised so 65.000, 65,000 and 65000 are the same."""
    return {re.sub(r"[.,](?=\d{3}\b)", "", n) for n in re.findall(r"\d+(?:[.,]\d+)*", text)}


def join(items: list[str], last: str = "y") -> str:
    return items[0] if len(items) == 1 else f"{', '.join(items[:-1])} {last} {items[-1]}" if items else ""


def money(amount: float) -> str:
    return "$" + f"{amount:,.0f}".replace(",", ".")
