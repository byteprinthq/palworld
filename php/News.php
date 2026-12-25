<?php

declare(strict_types=1);

namespace Palworld;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Pterodactyl\Services\Extensions\ExtensionSettings;
use Throwable;

/** The versions of the game as its maker announces them on Steam. Asked by the panel, at most every hour, without a word about any server. */
final class News
{
    private const string URL = 'https://api.steampowered.com/ISteamNews/GetNewsForApp/v2/?appid=1623730&count=30&maxlength=1&feeds=steam_community_announcements';

    private const string KEY = 'palworld:news';

    public static function on(): bool
    {
        return (bool) (new ExtensionSettings('palworld')->get('news') ?? true);
    }

    /** @return list<array{version: string, title: string, url: ?string, at: int}>|null null: not known */
    public static function all(): ?array
    {
        if (! self::on()) {
            return null;
        }
        $known = Cache::get(self::KEY);
        if (is_array($known) && $known['until'] > time()) {
            return $known['all'];
        }
        $all = null;
        try {
            $all = self::read(Http::withHeaders(['User-Agent' => 'Byteprint-Palworld/1.0'])->timeout(8)->connectTimeout(4)->withOptions(['allow_redirects' => false])->get(self::URL)->throw()->json());
        } catch (Throwable $problem) {
            logger()->info('palworld: Steam could not be asked for the newest version', ['problem' => $problem->getMessage()]);
        }
        // What was known before is better than nothing.
        $all ??= $known['all'] ?? null;
        Cache::put(self::KEY, ['all' => $all, 'until' => time() + ($all === null ? 600 : 3600)], 7 * 86_400);

        return $all;
    }

    /** @return list<array{version: string, title: string, url: ?string, at: int}>|null */
    public static function read(mixed $answer): ?array
    {
        $items = is_array($answer) ? $answer['appnews']['newsitems'] ?? null : null;
        if (! is_array($items)) {
            return null;
        }
        $all = [];
        foreach ($items as $item) {
            // "v1.1.1: Bug fixes" and the like. Everything else is no version.
            if (is_array($item) && is_string($item['title'] ?? null) && preg_match('/\bv(?:er(?:sion)?\.?\s*)?(\d+\.\d+(?:\.\d+){0,2})\b/i', $item['title'], $part) === 1) {
                $url = is_string($item['url'] ?? null) && preg_match('#^https://(?:[a-z]+\.)?steam(?:community|powered|store)\.com/#', $item['url']) === 1 ? $item['url'] : null;
                $all[$part[1]] ??= ['version' => $part[1], 'title' => mb_substr($item['title'], 0, 160), 'url' => $url, 'at' => (int) ($item['date'] ?? 0)];
            }
        }
        uksort($all, fn (string|int $one, string|int $other): int => version_compare((string) $other, (string) $one));

        return array_values($all);
    }

    public static function newest(): ?string
    {
        return self::all()[0]['version'] ?? null;
    }

    /** "v1.1.1.106792" is not older than "1.1.1". */
    public static function newer(?string $newest, ?string $installed): bool
    {
        if ($newest === null || $installed === null || preg_match('/\d+(?:\.\d+)+/', $installed, $part) !== 1) {
            return false;
        }
        $some = fn (string $version): string => implode('.', array_slice([...explode('.', $version), '0', '0', '0'], 0, 3));

        return version_compare($some($newest), $some($part[0]), '>');
    }
}
