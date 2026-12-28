<?php

namespace App\Services\Legacy;

use Illuminate\Support\Facades\Storage;

/** Resolve only PDF files inside the existing TI evidence directory. */
final class EvidenceFile
{
    public static function resolve(string $value): ?string
    {
        $path = ltrim(str_replace('\\', '/', trim($value)), '/');
        if ($path === '' || preg_match('/[\x00-\x1f\x7f]/', $path)
            || preg_match('#(^|/)\.\.?(/|$)#', $path)
            || preg_match('/^[a-z]:/i', $path)
            || !str_ends_with(strtolower($path), '.pdf')) {
            return null;
        }

        $disk = Storage::disk('public');
        $root = realpath($disk->path(''));
        $file = realpath($disk->path($path));
        if ($root === false || $file === false || !is_file($file)) return null;

        $prefix = rtrim($root, DIRECTORY_SEPARATOR).DIRECTORY_SEPARATOR;
        $inside = DIRECTORY_SEPARATOR === '\\'
            ? strncasecmp($file, $prefix, strlen($prefix)) === 0
            : str_starts_with($file, $prefix);

        return $inside ? $path : null;
    }
}
