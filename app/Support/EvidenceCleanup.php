<?php

namespace App\Support;

use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;

final class EvidenceCleanup
{
    /** Only use for a new path that did not exist before the current operation. */
    public static function remove(string $disk, string $path): bool
    {
        try {
            if (Storage::disk($disk)->delete($path)) return true;
            $error = 'delete_returned_false';
        } catch (\Throwable $exception) {
            $error = get_class($exception);
        }

        Log::error('No se pudo limpiar una evidencia nueva tras una operación fallida.', [
            'disk' => $disk,
            'path_hash' => hash('sha256', $path),
            'error' => $error,
        ]);
        return false;
    }
}
