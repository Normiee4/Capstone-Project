"""Stopgap until ModuleETL slice 1: turn the six iFixz .xlsx exports into CSVs today's import accepts.

Usage: python -I prepare_csv.py <folder with the .xlsx files> <output folder>   (needs openpyxl)
Header is row 4 in every export; headers become snake_case; Excel dates become YYYY-MM-DD;
PAID Date_Paid is month first (11/27/2026) and is rewritten as ISO; the 1900 placeholder date becomes empty.
"""
import csv, datetime, re, sys
import openpyxl

FILES = {
    'po_list': 'PO-LIST.xlsx', 'receiving_report': 'RECEIVING-REPORT.xlsx', 'inventory_report': 'INVENTORY-REPORT.xlsx',
    'gp_report': 'GP-REPORT_.xlsx', 'unpaid_dr': 'UPAID.xlsx', 'paid_dr': 'PAID.xlsx',
}
# Codes, not database ids: a column ending in _id reads as a foreign key everywhere else in the codebase.
RENAME = {'customer_id': 'customer_code', 'product_id': 'product_code'}


def snake(header):
    name = re.sub(r'[^a-z0-9]+', '_', str(header).strip().lower()).strip('_')
    return RENAME.get(name, name)


def cell(column, value):
    if value is None:
        return ''
    if isinstance(value, datetime.datetime):
        return '' if value.year == 1900 else value.strftime('%Y-%m-%d')
    if column == 'date_paid' and isinstance(value, str) and '/' in value:
        month, day, year = value.split('/')
        return f'{year}-{int(month):02d}-{int(day):02d}'
    if isinstance(value, float):
        return repr(round(value, 6))
    return str(value).strip()


def main(source, target):
    for key, name in FILES.items():
        rows = list(openpyxl.load_workbook(f'{source}/{name}', data_only=True, read_only=True).worksheets[0].iter_rows(values_only=True))
        header = [snake(h) for h in rows[3]]
        data = [r for r in rows[4:] if any(c not in (None, '') for c in r)]
        with open(f'{target}/{key}.csv', 'w', newline='', encoding='utf-8') as fh:
            writer = csv.writer(fh)
            writer.writerow(header)
            writer.writerows([cell(h, v) for h, v in zip(header, r)] for r in data)
        print(key, len(data), 'rows')


if __name__ == '__main__':
    main(sys.argv[1], sys.argv[2])
