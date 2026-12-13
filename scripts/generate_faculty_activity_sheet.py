import json
import sys
from pathlib import Path

from openpyxl import Workbook
from openpyxl.styles import Alignment, Font, PatternFill


def usage() -> int:
    print("Usage: generate_faculty_activity_sheet.py <payload.json> <output.xlsx>", file=sys.stderr)
    return 1


def main() -> int:
    if len(sys.argv) != 3:
        return usage()

    payload_path = Path(sys.argv[1])
    output_path = Path(sys.argv[2])
    payload = json.loads(payload_path.read_text(encoding="utf-8"))

    wb = Workbook()
    ws = wb.active
    ws.title = "Faculty Activity"

    title = str(payload.get("title") or "Faculty Activity Log")
    timezone = str(payload.get("timezone") or "Asia/Kolkata")
    headers = [
        "Sr. No.",
        "Faculty Name",
        "Department",
        "Username",
        "Login Details Sent",
        "Current Password",
        f"Login Time ({timezone})",
        f"Last Seen ({timezone})",
        f"Logout Time ({timezone})",
        "Status",
    ]

    ws["A1"] = title
    ws["A2"] = f"Timezone: {timezone}"
    ws.merge_cells("A1:J1")
    ws.merge_cells("A2:J2")
    ws["A1"].font = Font(size=16, bold=True)
    ws["A2"].font = Font(size=11, italic=True)
    ws["A1"].alignment = Alignment(horizontal="center")
    ws["A2"].alignment = Alignment(horizontal="center")

    header_fill = PatternFill("solid", fgColor="667EEA")
    for col_index, header in enumerate(headers, start=1):
        cell = ws.cell(4, col_index)
        cell.value = header
        cell.font = Font(bold=True, color="FFFFFF")
        cell.fill = header_fill
        cell.alignment = Alignment(horizontal="center", vertical="center")

    for row_index, row in enumerate(payload.get("rows", []), start=5):
        ws.cell(row_index, 1).value = row.get("sr_no", "")
        ws.cell(row_index, 2).value = row.get("full_name", "")
        ws.cell(row_index, 3).value = row.get("department", "")
        ws.cell(row_index, 4).value = row.get("username", "")
        ws.cell(row_index, 5).value = row.get("login_details_sent_count", 0)
        ws.cell(row_index, 6).value = row.get("current_login_password", "")
        ws.cell(row_index, 7).value = row.get("login_at", "")
        ws.cell(row_index, 8).value = row.get("last_seen_at", "")
        ws.cell(row_index, 9).value = row.get("logout_at", "")
        ws.cell(row_index, 10).value = row.get("status", "")

    widths = {
        "A": 10,
        "B": 28,
        "C": 22,
        "D": 24,
        "E": 18,
        "F": 18,
        "G": 24,
        "H": 24,
        "I": 24,
        "J": 18,
    }
    for col_letter, width in widths.items():
        ws.column_dimensions[col_letter].width = width

    output_path.parent.mkdir(parents=True, exist_ok=True)
    wb.save(output_path)
    return 0


if __name__ == "__main__":
    raise SystemExit(main())
