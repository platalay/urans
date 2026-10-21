"""Validate the distributed workbook and optionally create isolated HTTP import fixtures."""

import argparse
from datetime import datetime
import importlib.util
from pathlib import Path
import tempfile
from zipfile import ZipFile
import xml.etree.ElementTree as ET

from openpyxl import load_workbook


ROOT = Path(__file__).resolve().parents[1]
SPEC = importlib.util.spec_from_file_location(
    "vessel_template_generator", ROOT / "private" / "python" / "generate_vessel_import_template.py"
)
generator = importlib.util.module_from_spec(SPEC)
SPEC.loader.exec_module(generator)
TEMPLATE = ROOT / "storage" / "templates" / "vessel_import_template.xlsx"
NS = {"s": "http://schemas.openxmlformats.org/spreadsheetml/2006/main"}


def check_template(path):
    workbook = load_workbook(path)
    sheet = workbook.active
    assert workbook.sheetnames == ["Vessel Import"]
    assert sheet.max_row == 1 and sheet.max_column == 11
    assert tuple(cell.value for cell in sheet[1]) == generator.HEADERS
    for cell, expected in zip(sheet[1], generator.NOTES):
        assert cell.comment and cell.comment.text == expected and expected.isascii()
    assert sheet["G1"].comment.text == (
        "Certificate of Registry ID. Enter the official vessel registration identifier as text."
    )
    for column, expected in generator.FORMATS.items():
        assert sheet.column_dimensions[column].number_format == expected
    with ZipFile(path) as archive:
        names = archive.namelist()
        assert not any("threadedcomment" in name.lower() for name in names)
        comments = ET.fromstring(archive.read("xl/comments/comment1.xml"))
        assert [c.attrib["ref"] for c in comments.findall("s:commentList/s:comment", NS)] == [
            f"{chr(65 + i)}1" for i in range(11)
        ]
        vml = ET.fromstring(archive.read("xl/drawings/commentsDrawing1.vml"))
        clients = vml.findall(".//{urn:schemas-microsoft-com:office:excel}ClientData")
        assert len(clients) == 11 and all(c.attrib["ObjectType"] == "Note" for c in clients)
        assert "xl/worksheets/_rels/sheet1.xml.rels" in names
    workbook.close()


def write_fixture(path, expiry, precision_column=None):
    workbook = load_workbook(TEMPLATE)
    sheet = workbook.active
    row = ["000007", "Formatted workbook test", "Test owner", "000123", "MMR",
           "Carrier", "000456", 25.50, 6.20, 150.75, expiry]
    if precision_column:
        row[ord(precision_column) - ord("A")] = 25.501
    sheet.append(row)
    for column, number_format in generator.FORMATS.items():
        sheet[f"{column}2"].number_format = number_format
    workbook.save(path)
    workbook.close()
    reopened = load_workbook(path)
    values = [cell.value for cell in reopened.active[2]]
    assert values == row, "Formatting must not modify stored identifier, decimal, or date values."
    assert reopened.active["D2"].data_type == "s" and reopened.active["G2"].data_type == "s"
    assert reopened.active["H2"].value == row[7]
    assert reopened.active["K2"].value == expiry
    assert all(cell.comment for cell in reopened.active[1])
    reopened.close()


def main():
    parser = argparse.ArgumentParser()
    parser.add_argument("--fixtures", type=Path)
    args = parser.parse_args()
    check_template(TEMPLATE)
    with tempfile.TemporaryDirectory(prefix="urans-template-format-") as directory:
        generated = Path(directory) / "template.xlsx"
        generator.generate_template(generated)
        check_template(generated)
        for column in ("H", "I", "J"):
            write_fixture(Path(directory) / f"roundtrip-{column}.xlsx", datetime(2027, 3, 31), column)
    print("PASS: generator and distributed template: A-K headers, 11 English Legacy Notes, VML links, no extra rows")
    print("PASS: column text/decimal/date formats; leading zeros and excess precision preserved in stored cells")
    if args.fixtures:
        args.fixtures.mkdir(exist_ok=True)
        for name, expiry, precision_column in [
            ("valid", datetime(2027, 3, 31), None),
            ("missing", None, None),
            ("invalid", "31/02/2027", None),
            ("precision_length", datetime(2027, 3, 31), "H"),
            ("precision_width", datetime(2027, 3, 31), "I"),
            ("precision_gt", datetime(2027, 3, 31), "J"),
        ]:
            write_fixture(args.fixtures / f"{name}.xlsx", expiry, precision_column)


if __name__ == "__main__":
    main()
