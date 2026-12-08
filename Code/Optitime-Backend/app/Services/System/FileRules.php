<?php

namespace App\Services\System;

/**
 * What an uploaded file may be.
 *
 * The plan scans uploads with ClamAV; this installation has no scanner, so a
 * file is accepted only when its extension is allowed, its content is what the
 * extension claims (by the content sniffed from the bytes, not the name or the
 * browser's word for it), and it is under the size limit. `scan_status` stays
 * on the table for a scanner to be plugged in later.
 */
final class FileRules
{
    /** Every extension an administrator may allow, with the content types each may carry. */
    public const MIME_TYPES = [
        'pdf' => ['application/pdf'],
        'png' => ['image/png'],
        'jpg' => ['image/jpeg'],
        'jpeg' => ['image/jpeg'],
        'webp' => ['image/webp'],
        'gif' => ['image/gif'],
        'xlsx' => ['application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', 'application/zip', 'application/octet-stream'],
        'csv' => ['text/csv', 'text/plain', 'application/csv', 'application/vnd.ms-excel'],
        'txt' => ['text/plain'],
        'docx' => ['application/vnd.openxmlformats-officedocument.wordprocessingml.document', 'application/zip', 'application/octet-stream'],
        'pptx' => ['application/vnd.openxmlformats-officedocument.presentationml.presentation', 'application/zip', 'application/octet-stream'],
        'zip' => ['application/zip', 'application/x-zip-compressed'],
    ];

    public const KNOWN_EXTENSIONS = ['pdf', 'png', 'jpg', 'jpeg', 'webp', 'gif', 'xlsx', 'csv', 'txt', 'docx', 'pptx', 'zip'];

    /** Extensions whose content is shown in the browser rather than downloaded. */
    public const INLINE = ['pdf', 'png', 'jpg', 'jpeg', 'webp', 'gif'];

    public static function mimeMatches(string $extension, string $mime): bool
    {
        return in_array(strtolower($mime), self::MIME_TYPES[strtolower($extension)] ?? [], true);
    }

    /** The content type a stored file is served with: the one its extension names first. */
    public static function servedMime(string $extension): string
    {
        return self::MIME_TYPES[strtolower($extension)][0] ?? 'application/octet-stream';
    }
}
