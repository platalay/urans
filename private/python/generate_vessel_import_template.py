"""Generate the static Vessel Import workbook using openpyxl."""

from pathlib import Path

from openpyxl import Workbook
from openpyxl.comments import Comment


HEADERS = (
    "id", "vessel_name", "owner_name", "license_no", "flag_country",
    "vessel_type", "registry_id", "length_m", "width_m", "gross_tonnage_gt",
    "license_expiry_date",
)

NOTES = (
    "Record ID. Optional source-file reference, retained in the raw import evidence. "
    "Not a Vessel Master ID and not used to match vessels. You may leave this value blank.",
    "Vessel Name. Enter the vessel's registered name.",
    "Vessel Owner Name. Enter the vessel owner's name.",
    "Fishing Vessel License Number. Enter as text to preserve leading zeros.",
    "Flag. Myanmar vessels only. Use MYANMAR, MMR, or MM.",
    "Vessel Type. Enter the vessel type as text (maximum 50 characters).",
    "Certificate of Registry ID. Enter the official vessel registration identifier as text.",
    "Length (m). Numeric value with two decimal places. Example: 25.50. "
    "More than two decimal places will be rejected, not rounded during import.",
    "Width (m). Numeric value with two decimal places. Example: 6.20. "
    "More than two decimal places will be rejected, not rounded during import.",
    "Gross Tonnage (GT). Numeric value with two decimal places. Example: 150.75. "
    "More than two decimal places will be rejected, not rounded during import.",
    "License Expiry Date. Recommended format: DD/MM/YYYY. Example: 31/03/2027. "
    "Required when license_no is supplied. Do not enter an expiry date without a license number.",
)

FORMATS = {
    "A": "@", "D": "@", "G": "@",
    "H": "0.00", "I": "0.00", "J": "0.00", "K": "dd/mm/yyyy",
}


def generate_template(path: Path) -> None:
    workbook = Workbook()
    sheet = workbook.active
    sheet.title = "Vessel Import"
    sheet.append(HEADERS)
    for column, note in enumerate(NOTES, 1):
        cell = sheet.cell(1, column)
        cell.comment = Comment(note, "URANS")
        cell.comment.width = 420
        cell.comment.height = 110
    for column in "ABCDEFGHIJK":
        sheet.column_dimensions[column].width = 22 if column == "K" else 19 if column == "J" else 14
    # Column defaults format future entries without adding empty data rows.
    for column, number_format in FORMATS.items():
        sheet.column_dimensions[column].number_format = number_format
    workbook.save(path)
    workbook.close()


if __name__ == "__main__":
    generate_template(
        Path(__file__).resolve().parents[2] / "storage" / "templates" / "vessel_import_template.xlsx"
    )
