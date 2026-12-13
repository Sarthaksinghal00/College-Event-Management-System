const FACULTY_SHEET_NAME = 'Faculty';
const FACULTY_HEADERS = ['sno', 'name', 'department', 'mobile', 'ext', 'email'];

function facultyJson(payload) {
  return ContentService
    .createTextOutput(JSON.stringify(payload))
    .setMimeType(ContentService.MimeType.JSON);
}

function facultySheet() {
  const spreadsheet = SpreadsheetApp.getActiveSpreadsheet();
  let sheet = spreadsheet.getSheetByName(FACULTY_SHEET_NAME);
  if (!sheet) {
    sheet = spreadsheet.getSheets()[0];
  }

  if (sheet.getLastRow() === 0) {
    sheet.appendRow(FACULTY_HEADERS);
  }

  const headers = sheet.getRange(1, 1, 1, sheet.getLastColumn()).getValues()[0]
    .map(value => String(value).trim().toLowerCase());

  FACULTY_HEADERS.forEach(header => {
    if (!headers.includes(header)) {
      sheet.getRange(1, sheet.getLastColumn() + 1).setValue(header);
      headers.push(header);
    }
  });

  return { sheet, headers };
}

function facultyValue(faculty, key) {
  return String((faculty && faculty[key]) || '').trim();
}

function facultyKeyFromObject(faculty) {
  return [
    facultyValue(faculty, 'email').toLowerCase(),
    facultyValue(faculty, 'mobile').replace(/\D+/g, ''),
    facultyValue(faculty, 'phone').replace(/\D+/g, ''),
    facultyValue(faculty, 'name').toLowerCase(),
    facultyValue(faculty, 'full_name').toLowerCase()
  ].filter(Boolean);
}

function facultyFindRow(sheet, headers, faculty) {
  const lastRow = sheet.getLastRow();
  if (lastRow < 2) {
    return 0;
  }

  const keys = facultyKeyFromObject(faculty);
  const rows = sheet.getRange(2, 1, lastRow - 1, headers.length).getValues();
  const emailCol = headers.indexOf('email');
  const mobileCol = headers.indexOf('mobile');
  const phoneCol = headers.indexOf('phone');
  const nameCol = headers.indexOf('name');

  for (let index = 0; index < rows.length; index++) {
    const rowKeys = [];
    if (emailCol >= 0) rowKeys.push(String(rows[index][emailCol]).trim().toLowerCase());
    if (mobileCol >= 0) rowKeys.push(String(rows[index][mobileCol]).replace(/\D+/g, ''));
    if (phoneCol >= 0) rowKeys.push(String(rows[index][phoneCol]).replace(/\D+/g, ''));
    if (nameCol >= 0) rowKeys.push(String(rows[index][nameCol]).trim().toLowerCase());

    if (rowKeys.some(key => key && keys.includes(key))) {
      return index + 2;
    }
  }

  return 0;
}

function facultyRowValues(headers, faculty, rowNumber) {
  return headers.map(header => {
    if (header === 'sno') return rowNumber;
    if (header === 'name') return facultyValue(faculty, 'name') || facultyValue(faculty, 'full_name');
    if (header === 'mobile') return facultyValue(faculty, 'mobile') || facultyValue(faculty, 'phone');
    if (header === 'phone') return facultyValue(faculty, 'phone') || facultyValue(faculty, 'mobile');
    return facultyValue(faculty, header);
  });
}

function facultyRenumber(sheet, headers) {
  const snoCol = headers.indexOf('sno') + 1;
  if (snoCol <= 0 || sheet.getLastRow() < 2) {
    return;
  }

  const values = [];
  for (let row = 2; row <= sheet.getLastRow(); row++) {
    values.push([row - 1]);
  }
  sheet.getRange(2, snoCol, values.length, 1).setValues(values);
}

function doPost(e) {
  try {
    const payload = JSON.parse((e && e.postData && e.postData.contents) || '{}');
    const action = String(payload.action || '').trim();
    const faculty = payload.faculty || {};
    const context = facultySheet();
    const sheet = context.sheet;
    const headers = context.headers;
    const previous = faculty.previous || {};
    const row = facultyFindRow(sheet, headers, previous) || facultyFindRow(sheet, headers, faculty);

    if (action === 'upsert_faculty') {
      const targetRow = row || sheet.getLastRow() + 1;
      sheet.getRange(targetRow, 1, 1, headers.length).setValues([
        facultyRowValues(headers, faculty, targetRow - 1)
      ]);
      facultyRenumber(sheet, headers);
      return facultyJson({ success: true, status: 'updated', row: targetRow });
    }

    if (action === 'delete_faculty') {
      if (row > 1) {
        sheet.deleteRow(row);
        facultyRenumber(sheet, headers);
      }
      return facultyJson({ success: true, status: 'deleted', row });
    }

    return facultyJson({ success: false, message: 'Unknown action: ' + action });
  } catch (error) {
    return facultyJson({ success: false, message: String(error && error.message || error) });
  }
}
