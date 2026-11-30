<?php

declare(strict_types=1);

namespace App\Support\Employee;

use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Reader\IReadFilter;

/** Solo la franja de filas y columnas que la carga de empleados va a revisar. */
final class EmployeeImportReadFilter implements IReadFilter
{
    public function __construct(
        private readonly int $maxRow,
        private readonly int $maxColumn,
    ) {}

    public function readCell($columnAddress, $row, $worksheetName = ''): bool
    {
        $row = (int) $row;
        if ($row < 1 || $row > $this->maxRow) {
            return false;
        }

        return Coordinate::columnIndexFromString((string) $columnAddress) <= $this->maxColumn;
    }
}
