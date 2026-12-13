import json
import sys
from pathlib import Path

from openpyxl import Workbook
from openpyxl.styles import Alignment, Border, Font, PatternFill, Side


def usage() -> int:
    print("Usage: generate_judges_list_sheet.py <payload.json> <output.xlsx>", file=sys.stderr)
    return 1


def main() -> int:
    if len(sys.argv) != 3:
        return usage()

    payload_path = Path(sys.argv[1])
    output_path = Path(sys.argv[2])
    payload = json.loads(payload_path.read_text(encoding="utf-8"))

    wb = Workbook()
    ws = wb.active
    ws.title = "Judges List"

    title = str(payload.get("title") or "TECHVYOM - 2026")
    subtitle = str(payload.get("subtitle") or "Judges List")
    judge_column_count = max(3, int(payload.get("judge_column_count") or 3))
    headers = ["S.No.", "Event List", "Timing", "Venue"] + [f"Judge {index}" for index in range(1, judge_column_count + 1)]

    ws["A1"] = title.upper()
    ws["A2"] = subtitle.upper()
    last_column = len(headers)
    ws.merge_cells(start_row=1, start_column=1, end_row=1, end_column=last_column)
    ws.merge_cells(start_row=2, start_column=1, end_row=2, end_column=last_column)
    ws["A1"].font = Font(size=18, bold=True, underline="single", name="Times New Roman")
    ws["A2"].font = Font(size=16, bold=True, name="Times New Roman")
    ws["A1"].alignment = Alignment(horizontal="center", vertical="center")
    ws["A2"].alignment = Alignment(horizontal="center", vertical="center")
    ws.row_dimensions[1].height = 28
    ws.row_dimensions[2].height = 24

    header_fill = PatternFill("solid", fgColor="F8FAFC")
    thin = Side(style="thin", color="111827")
    border = Border(left=thin, right=thin, top=thin, bottom=thin)
    yellow_fill = PatternFill("solid", fgColor="FFF3A3")

    for col_index, header in enumerate(headers, start=1):
        cell = ws.cell(4, col_index)
        cell.value = header
        cell.font = Font(bold=True, name="Times New Roman")
        cell.fill = header_fill
        cell.alignment = Alignment(horizontal="center", vertical="center", wrap_text=True)
        cell.border = border

    for row_index, row in enumerate(payload.get("rows", []), start=5):
        values = [
            row.get("serial", ""),
            row.get("event_name", ""),
            row.get("timing", ""),
            row.get("venue", ""),
        ]
        values.extend(list(row.get("judges", []))[:judge_column_count])
        while len(values) < len(headers):
            values.append("")

        for col_index, value in enumerate(values, start=1):
            cell = ws.cell(row_index, col_index)
            cell.value = value if value != "" else "-"
            cell.font = Font(name="Times New Roman")
            cell.alignment = Alignment(horizontal="center", vertical="center", wrap_text=True)
            cell.border = border
            if col_index >= 5 and (value == "" or value == "-"):
                cell.fill = yellow_fill

    widths = [8, 30, 22, 20] + [30] * judge_column_count
    for index, width in enumerate(widths, start=1):
        ws.column_dimensions[ws.cell(1, index).column_letter].width = width

    output_path.parent.mkdir(parents=True, exist_ok=True)
    wb.save(output_path)
    return 0


if __name__ == "__main__":
    raise SystemExit(main())
