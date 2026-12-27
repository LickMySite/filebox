<?php
declare(strict_types=1);

namespace Filebox\Services;

/** Turns video file paths like "Movies/The.Matrix.1999.1080p.mkv" or "Show.S01E02.mkv" into search titles. */
final class TitleParser
{
    // Release tags that never belong to a title; everything from the first one on is dropped.
    private const TAGS = '(?:2160p|1080[pi]|720p|576p|480p|4k|uhd|hdr(?:10)?|bluray|blu-ray|bdrip|brrip|bdremux|remux|webrip|web-?dl|hdtv|hdrip'
        . '|dvdrip|dvdscr|xvid|divx|[xh]\.?26[45]|hevc|avc|aac\d?(?:\.\d)?|e?ac3|dts(?:-hd)?|ddp?\d?(?:\.\d)?|atmos|truehd|10bit|8bit'
        . '|proper|repack|extended|unrated|remastered|directors[\s.]cut|imax|subbed|dubbed|yify|yts|rarbg|\d{3,4}x\d{3,4})';
    private const GENERIC = '/^(?:movies?|films?|videos?|main|feature|title|vts[\s\d]*|video ts|bdmv|stream|dvd|downloads?|title\s*t?\d+|\d+)$/i';
    private const SEASON_FOLDER = '/^(?:season|series|staffel|saison|s)\s*\d+$|^specials?$/i';

    /** @return array{type: string, title: string, year: ?int, season: ?int, episode: ?int}|null */
    public static function parse(string $relativePath): ?array
    {
        $parts = explode('/', $relativePath);
        $base = pathinfo(array_pop($parts), PATHINFO_FILENAME);
        if (preg_match('/(?:^|[\s._-])(?:sample|trailer)(?:[\s._-]|$)/i', $base)) {
            return null;
        }
        if (preg_match('/^(.*?)[\s._-]*\bs(\d{1,2})[\s._-]?e(\d{1,3})(?!\d)/i', $base, $match)
            || preg_match('/^(.*?)[\s._-]*\b(\d{1,2})x(\d{2,3})(?!\d)/i', $base, $match)) {
            [$title, $year] = self::clean($match[1]);
            // "S01E02.mkv" inside "Show Name/Season 1/" takes the show name from the folders.
            for ($i = count($parts) - 1; $title === '' && $i >= 0; $i--) {
                if (!preg_match(self::SEASON_FOLDER, trim($parts[$i]))) {
                    [$title, $year] = self::clean($parts[$i]);
                }
            }
            return $title === '' ? null
                : ['type' => 'tv', 'title' => $title, 'year' => $year, 'season' => (int) $match[2], 'episode' => (int) $match[3]];
        }
        [$title, $year] = self::clean($base);
        // Generic names ("movie.mkv", "VIDEO_TS/VTS_01_1.vob") take the nearest meaningful folder name instead.
        for ($i = count($parts) - 1; ($title === '' || preg_match(self::GENERIC, $title)) && $i >= 0; $i--) {
            [$title, $folderYear] = self::clean($parts[$i]);
            $year ??= $folderYear;
        }
        return $title === '' || preg_match(self::GENERIC, $title) ? null
            : ['type' => 'movie', 'title' => $title, 'year' => $year, 'season' => null, 'episode' => null];
    }

    /** @return array{0: string, 1: ?int} [title, year] */
    private static function clean(string $name): array
    {
        $name = preg_replace('/\[[^\]]*\]|\{[^}]*\}/u', ' ', $name);
        $name = str_replace('_', ' ', $name);
        // Release names use dots as spaces; real titles with spaces keep theirs ("Mr. Robot").
        if (!str_contains(trim($name), ' ')) {
            $name = str_replace('.', ' ', $name);
        }
        if (preg_match('/[\s(\-]' . self::TAGS . '(?![a-z0-9])/i', ' ' . $name, $tag, PREG_OFFSET_CAPTURE)) {
            $name = substr($name, 0, max(0, $tag[0][1] - 1));
        }
        $year = null;
        // The last year that follows some title text wins: "2001 A Space Odyssey (1968)".
        if (preg_match_all('/(?<![0-9])(19\d{2}|20\d{2})(?![0-9])/', $name, $years, PREG_OFFSET_CAPTURE)) {
            foreach (array_reverse($years[1]) as [$value, $offset]) {
                if ($offset > 0 && trim(substr($name, 0, $offset), " \t-.([") !== '') {
                    $year = (int) $value;
                    $name = substr($name, 0, $offset);
                    break;
                }
            }
        }
        $name = trim(preg_replace('/\s+/u', ' ', strtr($name, ['(' => ' ', ')' => ' '])), " \t-.,");
        return [preg_match('//u', $name) ? $name : '', $year];
    }
}
