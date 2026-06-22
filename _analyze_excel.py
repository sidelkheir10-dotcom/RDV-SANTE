"""Analyze Carnet Sprint RDV.xlsx and write report files."""
import json
import sys
from pathlib import Path

import pandas as pd
from openpyxl import load_workbook

XLSX = Path(r"c:\Users\mts\Downloads\ss\Carnet Sprint RDV.xlsx")
REPORT = Path(r"c:\Users\mts\Downloads\ss\_excel_analysis_report.txt")
JSON_OUT = Path(r"c:\Users\mts\Downloads\ss\_excel_analysis.json")


def main() -> int:
    if not XLSX.exists():
        print(f"ERROR: File not found: {XLSX}", file=sys.stderr)
        return 1

    lines: list[str] = []
    summary: dict = {"file": str(XLSX), "size_bytes": XLSX.stat().st_size, "sheets": {}}

    lines.append(f"File: {XLSX}")
    lines.append(f"Size: {XLSX.stat().st_size:,} bytes")
    lines.append("")

    wb = load_workbook(XLSX, read_only=False, data_only=True)
    lines.append(f"Sheets (openpyxl): {wb.sheetnames}")
    lines.append("")

    for sheet_name in wb.sheetnames:
        ws = wb[sheet_name]
        lines.append("=" * 60)
        lines.append(f"SHEET: {sheet_name}")
        lines.append(f"Dimensions (openpyxl): {ws.max_row} rows x {ws.max_column} cols")
        lines.append("")

        preview_rows = []
        for i, row in enumerate(ws.iter_rows(values_only=True), start=1):
            if any(cell is not None and str(cell).strip() for cell in row):
                preview_rows.append(row)
            if len(preview_rows) >= 15:
                break
        if preview_rows:
            lines.append("Preview (first 15 non-empty rows, openpyxl):")
            for r in preview_rows:
                lines.append("  " + " | ".join("" if c is None else str(c) for c in r))
        lines.append("")

        df = pd.read_excel(XLSX, sheet_name=sheet_name, engine="openpyxl")
        lines.append(f"Pandas shape: {df.shape[0]} rows x {df.shape[1]} cols")
        lines.append(f"Columns: {list(df.columns)}")
        lines.append(f"Dtypes:\n{df.dtypes.to_string()}")
        lines.append("")
        lines.append("Null counts:")
        lines.append(df.isnull().sum().to_string())
        lines.append("")
        lines.append("Head (10 rows):")
        lines.append(df.head(10).to_string())
        lines.append("")

        numeric = df.select_dtypes(include="number")
        if not numeric.empty:
            lines.append("Numeric describe:")
            lines.append(numeric.describe().to_string())
            lines.append("")

        for col in df.select_dtypes(include="object").columns:
            vc = df[col].value_counts(dropna=False).head(15)
            lines.append(f"Top values for '{col}':")
            lines.append(vc.to_string())
            lines.append("")

        summary["sheets"][sheet_name] = {
            "openpyxl_rows": ws.max_row,
            "openpyxl_cols": ws.max_column,
            "pandas_shape": list(df.shape),
            "columns": [str(c) for c in df.columns],
        }

    wb.close()

    REPORT.write_text("\n".join(lines), encoding="utf-8")
    JSON_OUT.write_text(json.dumps(summary, indent=2, ensure_ascii=False), encoding="utf-8")
    print(f"Wrote {REPORT}")
    print(f"Wrote {JSON_OUT}")
    return 0


if __name__ == "__main__":
    sys.exit(main())
