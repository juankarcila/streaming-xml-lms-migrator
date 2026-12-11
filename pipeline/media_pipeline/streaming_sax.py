"""True O(1)-memory XML SAX streaming parser for large academic student/course catalogs."""

from __future__ import annotations

import xml.sax
from collections.abc import Callable
from dataclasses import dataclass


@dataclass(frozen=True)
class StudentRecord:
    student_id: str
    program_code: str
    cohort: str
    status: str


class _StudentSaxHandler(xml.sax.ContentHandler):
    def __init__(self, on_record: Callable[[StudentRecord], None], record_tag: str = "Student") -> None:
        super().__init__()
        self._on_record = on_record
        self._record_tag = record_tag
        self._in_record = False
        self._current_field: str | None = None
        self._buffer: list[str] = []
        self._fields: dict[str, str] = {}

    def startElement(self, name: str, attrs: xml.sax.xmlreader.AttributesImpl) -> None:
        if name == self._record_tag:
            self._in_record = True
            self._fields = {}
        elif self._in_record:
            self._current_field = name
            self._buffer = []

    def characters(self, content: str) -> None:
        if self._in_record and self._current_field is not None:
            self._buffer.append(content)

    def endElement(self, name: str) -> None:
        if name == self._record_tag and self._in_record:
            student_id = self._fields.get("StudentId", "").strip()
            program_code = self._fields.get("ProgramCode", "").strip().upper()
            cohort = self._fields.get("Cohort", "").strip()
            status = self._fields.get("Status", "active").strip().lower()
            if student_id and program_code:
                self._on_record(
                    StudentRecord(
                        student_id=student_id,
                        program_code=program_code,
                        cohort=cohort,
                        status=status,
                    )
                )
            self._in_record = False
            self._fields = {}
        elif self._in_record and self._current_field == name:
            self._fields[name] = "".join(self._buffer)
            self._current_field = None
            self._buffer = []


def stream_students_sax(xml_path: str, on_record: Callable[[StudentRecord], None]) -> int:
    """Parse an XML file using Python's event-driven SAX parser without buffering DOM trees."""
    count = 0

    def _wrapped(record: StudentRecord) -> None:
        nonlocal count
        count += 1
        on_record(record)

    parser = xml.sax.make_parser()
    parser.setFeature(xml.sax.handler.feature_external_ges, False)
    parser.setContentHandler(_StudentSaxHandler(_wrapped))
    parser.parse(xml_path)
    return count
