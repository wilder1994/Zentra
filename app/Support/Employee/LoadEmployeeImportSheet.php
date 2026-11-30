<?php

declare(strict_types=1);

namespace App\Support\Employee;

use App\Services\Company\PreviewEmployeeImportService;
use DOMDocument;
use DOMXPath;
use InvalidArgumentException;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Reader\Exception as SpreadsheetReaderException;
use PhpOffice\PhpSpreadsheet\Reader\Xlsx;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;
use XMLReader;
use ZipArchive;

/**
 * Abre solo la hoja de empleados, hasta la última fila con datos y como máximo 10000 filas.
 */
final class LoadEmployeeImportSheet
{
    public const MAX_COLUMNS = 80;

    private int $lastDataRow = 1;

    public function lastDataRow(): int
    {
        return $this->lastDataRow;
    }

    public function load(string $path): Worksheet
    {
        try {
            $reader = IOFactory::createReaderForFile($path);
            $names = $reader->listWorksheetNames($path);
            $sheetName = $this->sheetName($names);
            $columns = $this->columnCount($reader, $path, $sheetName);
            $lastRow = $this->lastRow($reader, $path, $sheetName, $columns);
            $this->lastDataRow = $lastRow;

            $reader->setLoadSheetsOnly([$sheetName]);
            $reader->setReadFilter(new EmployeeImportReadFilter($lastRow, $columns));

            $spreadsheet = $reader->load($path);
        } catch (InvalidArgumentException $exception) {
            throw $exception;
        } catch (SpreadsheetReaderException) {
            throw new InvalidArgumentException('No se pudo leer el Excel.');
        }

        return $spreadsheet->getSheetByName($sheetName) ?? $spreadsheet->getSheet(0);
    }

    public function release(Worksheet $sheet): void
    {
        $spreadsheet = $sheet->getParent();
        if ($spreadsheet instanceof Spreadsheet) {
            $spreadsheet->disconnectWorksheets();
        }
    }

    /** @param list<string> $names */
    private function sheetName(array $names): string
    {
        if (in_array(EmployeeExcelSchema::DATA_SHEET, $names, true)) {
            return EmployeeExcelSchema::DATA_SHEET;
        }

        if (in_array('WM', $names, true)) {
            return 'WM';
        }

        $first = $names[0] ?? '';
        if ($first === '') {
            throw new InvalidArgumentException('El archivo no tiene filas de empleados.');
        }

        return $first;
    }

    private function columnCount(\PhpOffice\PhpSpreadsheet\Reader\IReader $reader, string $path, string $sheetName): int
    {
        $columns = count(EmployeeExcelSchema::headers());
        foreach ($reader->listWorksheetInfo($path) as $info) {
            if (($info['worksheetName'] ?? '') !== $sheetName) {
                continue;
            }
            $columns = max($columns, (int) ($info['totalColumns'] ?? 0));
            break;
        }

        return min(self::MAX_COLUMNS, max(1, $columns));
    }

    private function lastRow(\PhpOffice\PhpSpreadsheet\Reader\IReader $reader, string $path, string $sheetName, int $columns): int
    {
        if ($reader instanceof Xlsx) {
            $span = $this->xlsxSpan($path, $sheetName, $columns);
            if ($span !== null) {
                return $span;
            }
        }

        $totalRows = 1;
        foreach ($reader->listWorksheetInfo($path) as $info) {
            if (($info['worksheetName'] ?? '') === $sheetName) {
                $totalRows = max(1, (int) ($info['totalRows'] ?? 1));
                break;
            }
        }

        if ($totalRows > PreviewEmployeeImportService::MAX_ROWS + 1) {
            throw new InvalidArgumentException('Máximo '.PreviewEmployeeImportService::MAX_ROWS.' filas por carga.');
        }

        return $totalRows;
    }

    /**
     * Última fila con datos. Null si el xlsx no se pudo recorrer: el llamador usa el tamaño de la hoja.
     */
    private function xlsxSpan(string $path, string $sheetName, int $maxColumn): ?int
    {
        if (! class_exists(ZipArchive::class)) {
            return null;
        }

        $zip = new ZipArchive();
        if ($zip->open($path) !== true) {
            return null;
        }

        $sheetPath = $this->worksheetPath($zip, $sheetName);
        $xml = $sheetPath !== null ? $zip->getFromName($sheetPath) : false;
        $zip->close();

        if (! is_string($xml) || $xml === '') {
            return null;
        }

        $reader = XMLReader::XML($xml);
        unset($xml);
        if ($reader === false) {
            return null;
        }

        $count = 0;
        $lastRow = 1;
        while ($reader->read()) {
            if ($reader->nodeType !== XMLReader::ELEMENT || $reader->localName !== 'row') {
                continue;
            }

            $rowNumber = (int) $reader->getAttribute('r');
            $rowXml = $reader->readOuterXml();
            if ($rowNumber <= 1 || ! $this->rowHasValue($rowXml, $maxColumn)) {
                continue;
            }

            $count++;
            $lastRow = max($lastRow, $rowNumber);
            if ($count > PreviewEmployeeImportService::MAX_ROWS) {
                $reader->close();
                throw new InvalidArgumentException('Máximo '.PreviewEmployeeImportService::MAX_ROWS.' filas por carga.');
            }
        }

        $reader->close();

        return $lastRow;
    }

    private function worksheetPath(ZipArchive $zip, string $sheetName): ?string
    {
        $workbook = $zip->getFromName('xl/workbook.xml');
        $rels = $zip->getFromName('xl/_rels/workbook.xml.rels');
        if (! is_string($workbook) || ! is_string($rels)) {
            return null;
        }

        $rid = $this->sheetRelationshipId($workbook, $sheetName);
        if ($rid === null) {
            return null;
        }

        $target = $this->relationshipTarget($rels, $rid);
        if ($target === null || $target === '') {
            return null;
        }

        $target = ltrim($target, '/');
        if (! str_starts_with($target, 'xl/')) {
            $target = 'xl/'.$target;
        }

        return $target;
    }

    private function sheetRelationshipId(string $workbook, string $sheetName): ?string
    {
        $dom = new DOMDocument();
        if (@$dom->loadXML($workbook) !== true) {
            return null;
        }

        $nodes = (new DOMXPath($dom))->query('//*[local-name()="sheet"]');
        if ($nodes === false) {
            return null;
        }

        $first = null;
        foreach ($nodes as $node) {
            $id = null;
            if ($node->attributes !== null) {
                foreach ($node->attributes as $attribute) {
                    if ($attribute->localName === 'id') {
                        $id = $attribute->nodeValue;
                    }
                }
            }
            $first ??= $id;
            $name = $node->attributes?->getNamedItem('name')?->nodeValue;
            if ($name === $sheetName && is_string($id) && $id !== '') {
                return $id;
            }
        }

        return is_string($first) && $first !== '' ? $first : null;
    }

    private function relationshipTarget(string $rels, string $rid): ?string
    {
        $dom = new DOMDocument();
        if (@$dom->loadXML($rels) !== true) {
            return null;
        }

        $nodes = (new DOMXPath($dom))->query('//*[local-name()="Relationship"]');
        if ($nodes === false) {
            return null;
        }

        foreach ($nodes as $node) {
            if ($node->attributes?->getNamedItem('Id')?->nodeValue !== $rid) {
                continue;
            }

            $target = $node->attributes?->getNamedItem('Target')?->nodeValue;

            return is_string($target) ? $target : null;
        }

        return null;
    }

    private function rowHasValue(string $rowXml, int $maxColumn): bool
    {
        $matched = preg_match_all(
            '/<(?:[\w]+:)?c\b([^>]*?)(?:\/>|>(.*?)<\/(?:[\w]+:)?c>)/su',
            $rowXml,
            $cells,
            PREG_SET_ORDER,
        );
        if ($matched === false || $matched === 0) {
            return false;
        }

        foreach ($cells as $cell) {
            $attrs = $cell[1];
            $inner = $cell[2] ?? '';
            if (preg_match('/\br="([A-Z]+)\d+"/', $attrs, $ref) === 1
                && Coordinate::columnIndexFromString($ref[1]) > $maxColumn) {
                continue;
            }

            if (preg_match('/<(?:[\w]+:)?(?:v|t)\b[^>]*>\s*\S/su', $inner) === 1) {
                return true;
            }
        }

        return false;
    }
}
