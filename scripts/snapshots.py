"""Render the first page of every PDF in a folder to PNG.

Usage: python scripts/snapshots.py out docs
Needs: pip install pypdfium2
"""
import sys
from pathlib import Path

import pypdfium2 as pdfium

src, dst = Path(sys.argv[1]), Path(sys.argv[2])
dst.mkdir(parents=True, exist_ok=True)
for pdf_path in sorted(src.glob("*.pdf")):
    pdf = pdfium.PdfDocument(str(pdf_path))
    image = pdf[0].render(scale=110 / 72).to_pil()
    out = dst / (pdf_path.stem + ".png")
    image.save(out, optimize=True)
    print(out)
