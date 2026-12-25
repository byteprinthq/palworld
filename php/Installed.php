<?php

declare(strict_types=1);

namespace Palworld;

use Illuminate\Support\Facades\Cache;

/** What is installed. The number of the build is in Steam's own file; the name of the version only the running game knows, so it is remembered for that build. */
final class Installed
{
    /** @return array{version: ?string, build: ?string, changed: ?string} */
    public static function of(Place $place): array
    {
        $file = 'steamapps/appmanifest_2394010.acf';
        $text = $place->files->text($file) ?? '';
        $build = preg_match('/"buildid"\s+"(\d{1,20})"/', $text, $part) === 1 ? $part[1] : null;
        $known = Cache::get(self::key($place));

        return ['version' => is_array($known) && $known['build'] === $build ? $known['version'] : null, 'build' => $build, 'changed' => $place->files->in('steamapps')[basename($file)]['changed'] ?? null];
    }

    public static function saw(Place $place, ?string $version): void
    {
        if ($version !== null) {
            Cache::put(self::key($place), ['version' => $version, 'build' => self::of($place)['build']], 90 * 86_400);
        }
    }

    private static function key(Place $place): string
    {
        return 'palworld:version:'.$place->server->id;
    }
}
