<?php

declare(strict_types=1);

namespace Palworld;

/**
 * Mods as the maker made them for the server: a folder with an Info.json for each, and a file that names the ones to load. The Linux program does not
 * load mods at all, so this is only for a server that runs the Windows program (through Proton).
 */
final readonly class Mods
{
    public const string FILE = 'Mods/PalModSettings.ini';

    public const string FOLDER = 'Mods/Workshop';

    private const string NAME = '/^[\w .-]{1,100}$/D';

    public function __construct(private Place $place) {}

    /** @return list<array<string, mixed>> */
    public function all(): array
    {
        $files = $this->place->files;
        $active = self::read($files->text(self::FILE) ?? '')['active'];
        $all = [];
        foreach ($files->in(self::FOLDER) as $folder => $entry) {
            if (! $entry['folder']) {
                continue;
            }
            $info = json_decode((string) preg_replace('/^\xEF\xBB\xBF/', '', $files->text(self::FOLDER."/$folder/Info.json", 200_000) ?? ''), true, 16);
            $info = is_array($info) ? $info : [];
            $text = fn (string $key): ?string => is_scalar($info[$key] ?? null) ? mb_substr((string) $info[$key], 0, 100) : null;
            $package = $text('PackageName');
            $rules = $info['InstallRule'] ?? $info['InstallRules'] ?? null;
            $all[] = ['folder' => (string) $folder, 'package' => $package !== null && preg_match(self::NAME, $package) === 1 ? $package : null, 'name' => $text('ModName') ?? $text('Name') ?? $package ?? (string) $folder, 'version' => $text('Version'), 'author' => $text('Author'),
                // Without this word of its maker a mod does nothing on a server.
                'server' => is_array($rules) && array_any(array_is_list($rules) ? $rules : [$rules], fn (mixed $rule): bool => is_array($rule) && ($rule['IsServer'] ?? false) === true),
                'on' => $package !== null && in_array($package, $active, true)];
        }

        return $all;
    }

    /** @return array{on: bool, active: list<string>} */
    public static function read(string $text): array
    {
        preg_match_all('/^[ \t]*ActiveModList[ \t]*=[ \t]*"?([^"\r\n]*?)"?[ \t]*\r?$/mi', $text, $all);

        return ['on' => preg_match('/^[ \t]*bGlobalEnableMod[ \t]*=[ \t]*true[ \t]*\r?$/mi', $text) === 1, 'active' => array_values(array_unique(array_filter($all[1])))];
    }

    /** Everything else in the file stays. @param list<string> $active */
    public static function with(string $text, bool $on, array $active): string
    {
        $lines = preg_split('/\r\n|\n/', rtrim($text)) ?: [];
        $kept = array_values(array_filter($lines, fn (string $line): bool => preg_match('/^\s*(ActiveModList|bGlobalEnableMod)\s*=/i', $line) !== 1));
        $at = array_find_key($kept, fn (string $line): bool => strcasecmp(trim($line), '[PalModSettings]') === 0);
        if ($at === null) {
            $kept = array_values(array_filter([...$kept, '[PalModSettings]'], fn (string $line): bool => $line !== ''));
            $at = count($kept) - 1;
        }
        array_splice($kept, $at + 1, 0, ['bGlobalEnableMod='.($on ? 'true' : 'false'), ...array_map(fn (string $one): string => "ActiveModList=$one", array_values(array_filter($active, fn (string $one): bool => preg_match(self::NAME, $one) === 1)))]);

        return implode("\n", $kept)."\n";
    }
}
