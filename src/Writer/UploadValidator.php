<?php

declare(strict_types=1);

namespace ThDsgn\ContaoMcpBundle\Writer;

use enshrined\svgSanitize\Sanitizer;
use ThDsgn\ContaoMcpBundle\Tool\ErrorCode;
use ThDsgn\ContaoMcpBundle\Tool\ToolException;

/**
 * Checks uploaded file contents like the back end upload: file name, allowed file
 * types, size, content signature (magic bytes) and SVG sanitizing.
 */
final class UploadValidator
{
    /**
     * Signatures of binary file types: list of [offset, bytes].
     */
    private const SIGNATURES = [
        'jpg' => [[0, "\xFF\xD8\xFF"]],
        'jpeg' => [[0, "\xFF\xD8\xFF"]],
        'png' => [[0, "\x89PNG\r\n\x1A\n"]],
        'gif' => [[0, 'GIF87a'], [0, 'GIF89a']],
        'webp' => [[8, 'WEBP']],
        'avif' => [[4, 'ftyp']],
        'heic' => [[4, 'ftyp']],
        'jxl' => [[0, "\xFF\x0A"], [0, "\x00\x00\x00\x0CJXL "]],
        'bmp' => [[0, 'BM']],
        'ico' => [[0, "\x00\x00\x01\x00"]],
        'tif' => [[0, "II*\x00"], [0, "MM\x00*"]],
        'tiff' => [[0, "II*\x00"], [0, "MM\x00*"]],
        'pdf' => [[0, '%PDF-']],
        'zip' => [[0, "PK\x03\x04"], [0, "PK\x05\x06"]],
        'docx' => [[0, "PK\x03\x04"]],
        'xlsx' => [[0, "PK\x03\x04"]],
        'pptx' => [[0, "PK\x03\x04"]],
        'odt' => [[0, "PK\x03\x04"]],
        'ods' => [[0, "PK\x03\x04"]],
        'odp' => [[0, "PK\x03\x04"]],
        'doc' => [[0, "\xD0\xCF\x11\xE0\xA1\xB1\x1A\xE1"]],
        'xls' => [[0, "\xD0\xCF\x11\xE0\xA1\xB1\x1A\xE1"]],
        'ppt' => [[0, "\xD0\xCF\x11\xE0\xA1\xB1\x1A\xE1"]],
        'rtf' => [[0, '{\rtf']],
        'gz' => [[0, "\x1F\x8B"]],
        'svgz' => [[0, "\x1F\x8B"]],
        'mp4' => [[4, 'ftyp']],
        'm4v' => [[4, 'ftyp']],
        'm4a' => [[4, 'ftyp']],
        'mov' => [[4, 'ftyp'], [4, 'moov'], [4, 'wide'], [4, 'mdat']],
        'mp3' => [[0, 'ID3'], [0, "\xFF\xFB"], [0, "\xFF\xF3"], [0, "\xFF\xF2"]],
        'wav' => [[8, 'WAVE']],
        'ogg' => [[0, 'OggS']],
        'oga' => [[0, 'OggS']],
        'ogv' => [[0, 'OggS']],
        'webm' => [[0, "\x1A\x45\xDF\xA3"]],
        'woff' => [[0, 'wOFF']],
        'woff2' => [[0, 'wOF2']],
        'ttf' => [[0, "\x00\x01\x00\x00"], [0, 'true']],
        'otf' => [[0, 'OTTO']],
    ];

    /**
     * File types that must be text (no NUL bytes).
     */
    private const TEXT_TYPES = ['svg', 'txt', 'csv', 'css', 'scss', 'less', 'js', 'json', 'xml', 'html', 'htm', 'md', 'vtt', 'srt', 'ics', 'vcf', 'html5', 'twig'];

    public const IMAGE_TYPES = ['gif', 'jpg', 'jpeg', 'png', 'webp', 'avif', 'heic', 'jxl'];

    /**
     * A safe file name as the back end would store it.
     *
     * @throws ToolException
     */
    public function fileName(string $name, string $sanitized): string
    {
        $name = trim($name);

        if ('' === $sanitized || '' === $name || str_starts_with($sanitized, '.') || preg_match('#[/\\\\\x00-\x1F]#', $name) || \in_array($name, ['.', '..'], true)) {
            throw new ToolException(ErrorCode::ValidationFailed, \sprintf('"%s" is not a valid file or folder name.', $name), 'Use a plain name without slashes, e.g. "team-photo.jpg"; names must not start with a dot.');
        }

        return $sanitized;
    }

    /**
     * @param list<string> $allowedTypes lower case extensions (Contao setting "uploadTypes")
     *
     * @throws ToolException
     */
    public function checkType(string $extension, array $allowedTypes): void
    {
        if ('' === $extension || !\in_array($extension, $allowedTypes, true)) {
            throw new ToolException(ErrorCode::ValidationFailed, \sprintf('The file type "%s" may not be uploaded.', $extension), 'Allowed types: '.implode(', ', $allowedTypes).'. An administrator can change them in the system settings ("Upload file types").');
        }
    }

    /**
     * @throws ToolException
     */
    public function checkSize(int $size, int $maxSize): void
    {
        if ($size < 1) {
            throw new ToolException(ErrorCode::ValidationFailed, 'The file is empty.');
        }

        if ($maxSize > 0 && $size > $maxSize) {
            throw new ToolException(ErrorCode::ValidationFailed, \sprintf('The file is too large (%d bytes, maximum %d bytes).', $size, $maxSize), 'An administrator can raise the maximum upload size in the system settings.');
        }
    }

    /**
     * The contents must match the file type, and must not be a script.
     *
     * @throws ToolException
     */
    public function checkContents(string $extension, string $contents): void
    {
        $head = substr($contents, 0, 8192);
        $trimmed = ltrim($head, "\xEF\xBB\xBF \t\r\n");

        if (str_starts_with($trimmed, '<?php') || str_starts_with($trimmed, '<?=') || str_starts_with($head, '#!') || str_starts_with($head, 'MZ') || str_starts_with($head, "\x7FELF")) {
            throw new ToolException(ErrorCode::ValidationFailed, 'The file contains a script or program and cannot be uploaded.');
        }

        if (isset(self::SIGNATURES[$extension])) {
            foreach (self::SIGNATURES[$extension] as [$offset, $bytes]) {
                if (substr($contents, $offset, \strlen($bytes)) === $bytes) {
                    return;
                }
            }

            throw new ToolException(ErrorCode::ValidationFailed, \sprintf('The contents do not match the file type "%s".', $extension), 'Check the file extension; the file may be damaged or of another type.');
        }

        if (\in_array($extension, self::TEXT_TYPES, true) && str_contains($head, "\x00")) {
            throw new ToolException(ErrorCode::ValidationFailed, \sprintf('The contents do not match the file type "%s" (binary data).', $extension));
        }

        if ('svg' === $extension && !str_contains(strtolower($head), '<svg')) {
            throw new ToolException(ErrorCode::ValidationFailed, 'The file is not an SVG image.');
        }
    }

    /**
     * Removes scripts and other unsafe content from SVG images, like the back end.
     *
     * @throws ToolException
     */
    public function sanitizeSvg(string $extension, string $contents): string
    {
        if (!\in_array($extension, ['svg', 'svgz'], true)) {
            return $contents;
        }

        $gzip = str_starts_with($contents, "\x1F\x8B");
        $data = $gzip ? @gzdecode($contents) : $contents;
        $clean = false === $data ? false : (new Sanitizer())->sanitize($data);

        if (false === $clean || '' === $clean) {
            throw new ToolException(ErrorCode::ValidationFailed, 'The SVG image is invalid and cannot be uploaded.');
        }

        if (!$gzip) {
            return $clean;
        }

        $encoded = gzencode($clean);

        if (false === $encoded) {
            throw new ToolException(ErrorCode::ValidationFailed, 'The SVG image is invalid and cannot be uploaded.');
        }

        return $encoded;
    }

    /**
     * Target size of an image larger than the maximum dimensions (system settings
     * "Maximum image width/height"), or null if it fits.
     *
     * @return array{0: int, 1: int}|null
     */
    public function scaledSize(int $width, int $height, int $maxWidth, int $maxHeight): array|null
    {
        $resize = false;

        if ($maxWidth > 0 && $width > $maxWidth) {
            $height = (int) round($maxWidth * $height / $width);
            $width = $maxWidth;
            $resize = true;
        }

        if ($maxHeight > 0 && $height > $maxHeight) {
            $width = (int) round($maxHeight * $width / $height);
            $height = $maxHeight;
            $resize = true;
        }

        return $resize ? [$width, $height] : null;
    }
}
