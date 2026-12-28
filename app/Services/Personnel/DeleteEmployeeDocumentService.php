<?php

declare(strict_types=1);

namespace App\Services\Personnel;

use App\Models\EmployeeDocument;
use App\Support\Files\StoredFileResponder;
use Illuminate\Support\Facades\File;
use RuntimeException;

final class DeleteEmployeeDocumentService
{
    public function execute(EmployeeDocument $document): void
    {
        if (! $document->canDelete()) {
            throw new RuntimeException('Este registro no tiene un archivo para eliminar.');
        }

        $absolute = StoredFileResponder::absolute((string) $document->disk_path);
        if (is_file($absolute)) {
            app(RenderSpreadsheetPdfPreviewService::class)->forget($absolute);
            File::delete($absolute);
        }

        $document->delete();
    }
}
