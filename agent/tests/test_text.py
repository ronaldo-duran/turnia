# SPDX-License-Identifier: AGPL-3.0-only
from datetime import date

import pytest

from app.text import (
    best_match,
    keywords,
    match_person,
    numbers,
    parse_date,
    parse_option,
    parse_part_of_day,
    parse_time,
)

WEDNESDAY = date(2026, 3, 4)


@pytest.mark.parametrize(
    ("text", "expected"),
    [
        ("hoy por la tarde", date(2026, 3, 4)),
        ("mañana a las 10", date(2026, 3, 5)),
        ("mañana por la mañana", date(2026, 3, 5)),
        ("en la mañana", None),
        ("pasado mañana", date(2026, 3, 6)),
        ("el viernes", date(2026, 3, 6)),
        ("el próximo miércoles", date(2026, 3, 11)),
        ("el 20 de marzo", date(2026, 3, 20)),
        ("el 2 de enero", date(2027, 1, 2)),
        ("el 15/4", date(2026, 4, 15)),
        ("el 31 de febrero", None),
        ("cuando puedas", None),
    ],
)
def test_dates(text: str, expected: date | None) -> None:
    assert parse_date(text, WEDNESDAY) == expected


@pytest.mark.parametrize(
    ("text", "expected"),
    [
        ("a las 3", "15:00"),
        ("a las 10", "10:00"),
        ("8:30 am", "08:30"),
        ("4 p. m.", "16:00"),
        ("a las 9 y media", "09:30"),
        ("a las 7 de la noche", "19:00"),
        ("el 12 de abril", None),
        ("la 2", None),
    ],
)
def test_times(text: str, expected: str | None) -> None:
    assert parse_time(text) == expected


@pytest.mark.parametrize(
    ("text", "expected"),
    [
        ("2", 2),
        ("la 2", 2),
        ("la segunda", 2),
        ("opción 3 por favor", 3),
        ("sí, la primera", 1),
        ("a las 2", None),
        ("tengo 2 perros", None),
    ],
)
def test_options(text: str, expected: int | None) -> None:
    assert parse_option(text) == expected


def test_part_of_day() -> None:
    assert parse_part_of_day("el lunes en la mañana") == "morning"
    assert parse_part_of_day("por la tarde") == "afternoon"
    assert parse_part_of_day("mañana") is None


def test_names_are_matched_with_typos_but_not_invented() -> None:
    services = ["Consulta general", "Vacunación", "Peluquería canina"]
    assert best_match("quiero vacunar", services) is None or best_match("quiero vacunar", services) == "Vacunación"
    assert best_match("una vacunasion", services) == "Vacunación"
    assert best_match("consulta", services) == "Consulta general"
    assert best_match("un tatuaje", services) is None


def test_a_name_shared_by_two_people_is_not_guessed() -> None:
    names = ["Natalia Franco Zapata", "Natalia Acosta Gaitán", "Laura Mejía"]
    assert match_person("natalia", names) is None
    assert match_person("natalia acosta", names) == "Natalia Acosta Gaitán"
    assert match_person("Laura", names) == "Laura Mejía"
    assert match_person("Pedro", names) is None


def test_figures_are_compared_without_thousand_separators() -> None:
    assert numbers("Cuesta $65.000 y dura 1,5 horas") == {"65000", "1,5"}
    assert numbers("65000") == numbers("65.000")


def test_synonyms_share_a_keyword() -> None:
    assert keywords("¿cuánto vale?")[-1] == keywords("precio")[0]
