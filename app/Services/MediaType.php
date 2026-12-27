<?php
declare(strict_types=1);

namespace Filebox\Services;

/**
 * Extension-based media detection for drive catalogs. Content sniffing would
 * require reading every file on slow external drives during a scan.
 */
final class MediaType
{
    private const TYPES = [
        'jpg' => ['image', 'image/jpeg'], 'jpeg' => ['image', 'image/jpeg'], 'jpe' => ['image', 'image/jpeg'],
        'png' => ['image', 'image/png'], 'gif' => ['image', 'image/gif'], 'webp' => ['image', 'image/webp'],
        'avif' => ['image', 'image/avif'], 'bmp' => ['image', 'image/bmp'], 'tif' => ['image', 'image/tiff'],
        'tiff' => ['image', 'image/tiff'], 'heic' => ['image', 'image/heic'], 'heif' => ['image', 'image/heif'],
        'jxl' => ['image', 'image/jxl'], 'dng' => ['image', 'image/x-adobe-dng'], 'cr2' => ['image', 'image/x-canon-cr2'],
        'cr3' => ['image', 'image/x-canon-cr3'], 'nef' => ['image', 'image/x-nikon-nef'], 'arw' => ['image', 'image/x-sony-arw'],
        'orf' => ['image', 'image/x-olympus-orf'], 'rw2' => ['image', 'image/x-panasonic-rw2'], 'raf' => ['image', 'image/x-fuji-raf'],
        'mp4' => ['video', 'video/mp4'], 'm4v' => ['video', 'video/mp4'], 'webm' => ['video', 'video/webm'],
        'ogv' => ['video', 'video/ogg'], 'mov' => ['video', 'video/quicktime'], 'mkv' => ['video', 'video/x-matroska'],
        'avi' => ['video', 'video/x-msvideo'], 'wmv' => ['video', 'video/x-ms-wmv'], 'mpg' => ['video', 'video/mpeg'],
        'mpeg' => ['video', 'video/mpeg'], '3gp' => ['video', 'video/3gpp'], 'flv' => ['video', 'video/x-flv'],
        'ts' => ['video', 'video/mp2t'], 'mts' => ['video', 'video/mp2t'], 'm2ts' => ['video', 'video/mp2t'],
        'vob' => ['video', 'video/mpeg'],
        'mp3' => ['audio', 'audio/mpeg'], 'm4a' => ['audio', 'audio/mp4'], 'aac' => ['audio', 'audio/aac'],
        'ogg' => ['audio', 'audio/ogg'], 'oga' => ['audio', 'audio/ogg'], 'opus' => ['audio', 'audio/ogg'],
        'wav' => ['audio', 'audio/wav'], 'flac' => ['audio', 'audio/flac'], 'wma' => ['audio', 'audio/x-ms-wma'],
        'aif' => ['audio', 'audio/aiff'], 'aiff' => ['audio', 'audio/aiff'], 'mka' => ['audio', 'audio/x-matroska'],
        'alac' => ['audio', 'audio/mp4'],
    ];

    /** @return array{0: string, 1: string}|null [kind, MIME type] for supported media, otherwise null. */
    public static function forName(string $name): ?array
    {
        return self::TYPES[strtolower(pathinfo($name, PATHINFO_EXTENSION))] ?? null;
    }

    /**
     * Every file gets a kind; non-media files are "other" and only ever sent as
     * opaque downloads, so their content is never interpreted by the browser.
     *
     * @return array{0: string, 1: string} [kind, MIME type]
     */
    public static function classify(string $name): array
    {
        return self::forName($name) ?? ['other', 'application/octet-stream'];
    }
}
