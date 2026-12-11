from pathlib import Path

from media_pipeline.streaming_sax import StudentRecord, stream_students_sax


def test_streams_students_with_sax_without_dom_buffering(tmp_path: Path):
    xml_file = tmp_path / "students.xml"
    xml_file.write_text(
        """<?xml version="1.0" encoding="UTF-8"?>
<Roster>
  <Student>
    <StudentId>STU-0001</StudentId>
    <ProgramCode>eng-2026</ProgramCode>
    <Cohort>2026-1</Cohort>
    <Status>Active</Status>
  </Student>
  <Student>
    <StudentId>STU-0002</StudentId>
    <ProgramCode>mba-2026</ProgramCode>
    <Cohort>2026-2</Cohort>
    <Status>Graduated</Status>
  </Student>
  <Student>
    <StudentId></StudentId>
    <ProgramCode>INVALID</ProgramCode>
  </Student>
</Roster>""",
        encoding="utf-8",
    )

    records: list[StudentRecord] = []
    count = stream_students_sax(str(xml_file), records.append)

    assert count == 2
    assert records[0] == StudentRecord("STU-0001", "ENG-2026", "2026-1", "active")
    assert records[1] == StudentRecord("STU-0002", "MBA-2026", "2026-2", "graduated")
