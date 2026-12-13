import json
import sys
from pathlib import Path

from openpyxl import Workbook
from openpyxl.styles import Alignment, Border, Font, Side


def usage() -> int:
    print("Usage: generate_faculty_score_sheet.py <payload.json> <output.xlsx>", file=sys.stderr)
    return 1


def identifier_header(payload: dict) -> str:
    return "Team Name" if payload.get("is_team_event") else "PID/TID"


def coordinator_label(payload: dict) -> str:
    coordinators = [str(name).strip() for name in (payload.get("coordinators") or []) if str(name).strip()]
    return ", ".join(coordinators)


def score_headers(payload: dict) -> list[str]:
    headers = []
    for index, field in enumerate(payload.get("score_fields") or [], start=1):
        label = str(field.get("label") or f"Score {index}").strip() or f"Score {index}"
        max_score = field.get("max_score", "")
        headers.append(f"{label} (Max {max_score})")
    return headers[:4]


def style_range(ws, min_row: int, max_row: int, min_col: int = 1, max_col: int = 8) -> None:
    thin = Side(style="thin", color="000000")
    border = Border(left=thin, right=thin, top=thin, bottom=thin)
    for row in ws.iter_rows(min_row=min_row, max_row=max_row, min_col=min_col, max_col=max_col):
        for cell in row:
            cell.border = border
            cell.alignment = Alignment(horizontal="center", vertical="center", wrap_text=True)
            cell.font = Font(name="Times New Roman", size=12)


def main() -> int:
    if len(sys.argv) != 3:
        return usage()

    payload_path = Path(sys.argv[1])
    output_path = Path(sys.argv[2])
    payload = json.loads(payload_path.read_text(encoding="utf-8-sig"))

    wb = Workbook()
    ws = wb.active
    ws.title = "Score Sheet"

    widths = [8, 14, 22, 22, 22, 18, 14, 14]
    for index, width in enumerate(widths, start=1):
        ws.column_dimensions[ws.cell(1, index).column_letter].width = width

    ws.merge_cells("A1:H1")
    ws.merge_cells("A2:H2")
    ws.merge_cells("A3:H3")
    ws.merge_cells("A4:D4")
    ws.merge_cells("E4:H4")
    ws.merge_cells("A5:H5")

    title = str(payload.get("fest_name") or "TECHVYOM").upper()
    year = str(payload.get("year") or "").strip()
    event_name = str(payload.get("event_name") or "").strip()
    judge_name = str(payload.get("judge_name") or "").strip()

    ws["A1"] = f"{title}-{year}".strip("-")
    ws["A2"] = "SHRI RAM MURTI SMARAK COLLEGE OF ENGINEERING &\nTECHNOLOGY"
    ws["A3"] = f"Event Name - {event_name}"
    ws["A4"] = f"Coordinator Name: {coordinator_label(payload)}"
    ws["E4"] = f"Judge Name: {judge_name}"
    ws["A5"] = "Parameters"

    for row in range(1, 6):
        ws.row_dimensions[row].height = 26 if row == 2 else 22
        cell = ws.cell(row, 1)
        cell.font = Font(name="Times New Roman", size=18 if row == 1 else 14, bold=True)
        cell.alignment = Alignment(horizontal="center", vertical="center", wrap_text=True)

    ws["A3"].font = Font(name="Times New Roman", size=14, bold=False)
    ws["A5"].font = Font(name="Times New Roman", size=14, bold=True)
    ws["E4"].font = Font(name="Times New Roman", size=14, bold=True)
    ws["E4"].alignment = Alignment(horizontal="center", vertical="center")

    headers = ["Sr.\nNo.", identifier_header(payload)]
    labels = score_headers(payload)
    headers.extend(labels)
    while len(headers) < 6:
        headers.append("")
    headers.extend(["Total", "Position"])

    for col, header in enumerate(headers[:8], start=1):
        cell = ws.cell(6, col)
        cell.value = header
        cell.font = Font(name="Times New Roman", size=12, bold=True)
        cell.alignment = Alignment(horizontal="center", vertical="center", wrap_text=True)

    rows = payload.get("rows") or []
    max_rows = max(35, len(rows))
    for offset in range(max_rows):
        row_num = 7 + offset
        item = rows[offset] if offset < len(rows) else {}
        ws.cell(row_num, 1).value = offset + 1
        ws.cell(row_num, 2).value = item.get("identifier", "")
        scores = item.get("scores") or []
        for score_index in range(4):
            ws.cell(row_num, 3 + score_index).value = scores[score_index] if score_index < len(scores) else None
        ws.cell(row_num, 7).value = item.get("total", "")
        ws.cell(row_num, 8).value = item.get("position", "")

    style_range(ws, 1, 6)
    style_range(ws, 7, 6 + max_rows)

    footer_row = 46
    ws.merge_cells(start_row=footer_row, start_column=1, end_row=footer_row, end_column=4)
    ws.merge_cells(start_row=footer_row, start_column=7, end_row=footer_row, end_column=8)
    ws.cell(footer_row, 1).value = "Student Co-ordinator Signature"
    ws.cell(footer_row, 7).value = "Judge's Signature"
    for col in [1, 7]:
        cell = ws.cell(footer_row, col)
        cell.font = Font(name="Times New Roman", size=12, bold=True)
        cell.alignment = Alignment(horizontal="left", vertical="center")

    output_path.parent.mkdir(parents=True, exist_ok=True)
    wb.save(output_path)
    return 0


if __name__ == "__main__":
    raise SystemExit(main())
