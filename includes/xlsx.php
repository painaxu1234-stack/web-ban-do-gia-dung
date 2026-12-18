<?php
// Inline strings keep customer-entered values as text, including those beginning with "=".
function xlsx_write(string $path, array $headings, iterable $rows): void {
    $zip = new ZipArchive();
    if ($zip->open($path, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
        throw new RuntimeException('Không thể tạo tệp Excel.');
    }
    $parts = [
        '[Content_Types].xml' => '<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types"><Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/><Default Extension="xml" ContentType="application/xml"/><Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/><Override PartName="/xl/worksheets/sheet1.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/></Types>',
        '_rels/.rels' => '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/></Relationships>',
        'xl/workbook.xml' => '<workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships"><sheets><sheet name="Báo cáo" sheetId="1" r:id="rId1"/></sheets></workbook>',
        'xl/_rels/workbook.xml.rels' => '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet1.xml"/></Relationships>',
    ];
    foreach ($parts as $name => $xml) {
        $zip->addFromString($name, '<?xml version="1.0" encoding="UTF-8"?>'.$xml);
    }
    $sheet = new XMLWriter();
    $sheet->openMemory();
    $sheet->startDocument('1.0','UTF-8');
    $sheet->startElementNS(null, 'worksheet', 'http://schemas.openxmlformats.org/spreadsheetml/2006/main');
    $sheet->startElement('cols');
    $sheet->startElement('col');
    $sheet->writeAttribute('min', '1');
    $sheet->writeAttribute('max', (string)count($headings));
    $sheet->writeAttribute('width', '24');
    $sheet->writeAttribute('customWidth', '1');
    $sheet->endElement();
    $sheet->endElement();
    $sheet->startElement('sheetData');
    $writeRow = static function (array $values) use ($sheet): void {
        $sheet->startElement('row');
        foreach ($values as $value) {
            $sheet->startElement('c');
            if (is_int($value) || is_float($value)) {
                $sheet->writeElement('v', (string)$value);
            } else {
                $sheet->writeAttribute('t', 'inlineStr');
                $sheet->startElement('is');
                $sheet->startElement('t');
                $sheet->writeAttribute('xml:space', 'preserve');
                $sheet->text(preg_replace('/[^\x{9}\x{A}\x{D}\x{20}-\x{D7FF}\x{E000}-\x{FFFD}\x{10000}-\x{10FFFF}]/u', '', (string)$value) ?? '');
                $sheet->endElement();
                $sheet->endElement();
            }
            $sheet->endElement();
        }
        $sheet->endElement();
    };
    $writeRow($headings);
    foreach ($rows as $row) {
        $writeRow($row);
    }
    $sheet->endDocument();
    $zip->addFromString('xl/worksheets/sheet1.xml', $sheet->outputMemory());
    if (!$zip->close()) {
        throw new RuntimeException('Không thể lưu tệp Excel.');
    }
}

function xlsx_download(string $filename, array $headings, iterable $rows): void {
    $path = tempnam(sys_get_temp_dir(), 'xlsx_');
    if ($path === false) {
        throw new RuntimeException('Không thể tạo tệp tải xuống.');
    }
    try {
        xlsx_write($path, $headings, $rows);
        header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
        header('Content-Disposition: attachment; filename="'.$filename.'"');
        header('Cache-Control: private, no-store');
        header('Content-Length: '.filesize($path));
        readfile($path);
    } finally {
        unlink($path);
    }
    exit;
}
