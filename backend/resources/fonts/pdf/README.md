# Fonts of the voucher PDF

DM Sans (SIL Open Font License, `OFL.txt`) for `App\Services\Vouchers\VoucherPdf`. This is dompdf's font directory:
`installed-fonts.json` names the files and each `.ufm` holds the metrics of the `.ttf` next to it, so nothing is
registered or written while a PDF is rendered. A new `.ttf` needs a new `.ufm`:
`FontLib\Font::load('X.ttf')`, `->parse()`, `->saveAdobeFontMetrics('X.ufm')`.

Characters DM Sans does not have (Cyrillic, Greek) fall back to dompdf's DejaVu Sans.
