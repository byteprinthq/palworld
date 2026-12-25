<?php

declare(strict_types=1);

namespace Palworld;

use Pterodactyl\Models\Server;

/**
 * The worlds of a server and the ways back. A world is a folder: Level.sav, LevelMeta.sav, Players, and the copies the game makes itself.
 * Nothing is ever written over: what goes away for something else becomes a copy.
 */
final readonly class Worlds
{
    public const string COPIES = ServerFiles::OURS.'/worlds';

    public const string ARRIVALS = ServerFiles::OURS.'/arrivals';

    public const string UNPACKED = ServerFiles::OURS.'/unpacked';

    /** Beside a world the game reads this and takes the rules in it over the settings of the server. Single player worlds have it. */
    public const string RULES = 'WorldOption.sav';

    public const string NAME = '/^[0-9A-Za-z_-]{1,64}$/D';

    public const string STAMP = '/^\d{4}-\d\d-\d\d_\d\d-\d\d-\d\d-[0-9a-f]{4}$/D';

    public function __construct(private Place $place) {}

    public static function path(string $world): string
    {
        throw_unless(preg_match(self::NAME, $world) === 1, new Refused('gone', 404));

        return Place::WORLDS."/$world";
    }

    /** The most an archive may unpack to: no more than the disk of the server takes. */
    public static function room(Server $server): int
    {
        return $server->disk > 0 ? $server->disk * 1_048_576 : 50_000_000_000;
    }

    public static function stamp(): string
    {
        return gmdate('Y-m-d_H-i-s').'-'.bin2hex(random_bytes(2));
    }

    public static function fresh(): string
    {
        return strtoupper(bin2hex(random_bytes(16)));
    }

    /** @return list<array<string, mixed>> */
    public function all(): array
    {
        $files = $this->place->files;
        $chosen = $this->place->world();
        $all = [];
        foreach ($files->in(Place::WORLDS) as $name => $entry) {
            if ($entry['folder'] && preg_match(self::NAME, (string) $name) === 1 && $files->has(Place::WORLDS."/$name/Level.sav")) {
                $all[] = $this->about((string) $name, $chosen);
            }
        }
        // The one that is loaded, then the one played last.
        usort($all, fn (array $one, array $other): int => [$other['loaded'], $other['changed']] <=> [$one['loaded'], $one['changed']]);

        return $all;
    }

    /** @return array<string, mixed> */
    public function about(string $world, ?string $chosen = null): array
    {
        $files = $this->place->files;
        $path = self::path($world);
        $level = $files->in($path)['Level.sav'] ?? null;
        $people = array_filter($files->in("$path/Players"), fn (array $entry): bool => preg_match('/^[0-9A-F]{32}\.sav$/Di', $entry['name']) === 1);

        return ['id' => $world, 'loaded' => $world === ($chosen ?? $this->place->world()), 'size' => array_sum($files->tree($path, ['backup'])), 'changed' => $level['changed'] ?? '', 'people' => count($people),
            'rules' => $files->has("$path/".self::RULES), 'state' => $this->whole($path), 'own' => $this->own($world)];
    }

    /** Whether the main file can be read: cut files are the usual end of a full disk. */
    public function whole(string $path): string
    {
        $size = $this->place->files->size("$path/Level.sav");

        return $size === null ? 'missing' : SaveFile::state((string) $this->place->files->head("$path/Level.sav", SaveFile::HEAD), $size);
    }

    /** What the game keeps by itself. @return list<array{id: string, at: string}> */
    private function own(string $world): array
    {
        $all = [];
        foreach ($this->place->files->in(self::path($world).'/backup/world') as $name => $entry) {
            // The game writes the time of its machine, which in a container is that of the world clock.
            if ($entry['folder'] && preg_match('/^(\d{4})\.(\d\d)\.(\d\d)-(\d\d)\.(\d\d)\.(\d\d)$/D', (string) $name, $part) === 1) {
                $all[] = ['id' => (string) $name, 'at' => "$part[1]-$part[2]-$part[3]T$part[4]:$part[5]:$part[6]Z"];
            }
        }
        rsort($all);

        return $all;
    }

    /** @return list<array<string, mixed>> */
    public function copies(): array
    {
        $files = $this->place->files;
        $all = [];
        foreach ($files->in(self::COPIES) as $stamp => $entry) {
            if (! $entry['folder'] || preg_match(self::STAMP, (string) $stamp) !== 1) {
                continue;
            }
            $note = $this->note((string) $stamp);
            if ($note !== null) {
                $all[] = ['id' => (string) $stamp, 'at' => $note['at'], 'world' => $note['world'], 'why' => $note['why'], 'by' => $note['by'], 'size' => $files->size(self::COPIES."/$stamp/world.tar.gz") ?? array_sum($note['files']), 'packed' => $note['packed']];
            }
        }
        usort($all, fn (array $one, array $other): int => $other['id'] <=> $one['id']);

        return $all;
    }

    /** @return array{world: string, why: string, by: ?string, at: string, packed: bool, files: array<string, int>}|null null: no copy, or one that is not finished */
    public function note(string $stamp): ?array
    {
        throw_unless(preg_match(self::STAMP, $stamp) === 1, new Refused('gone', 404));
        $note = json_decode($this->place->files->text(self::COPIES."/$stamp/note.json", 5_000_000) ?? '', true, 8);
        // The file lies where people can write: it is not believed.
        if (! is_array($note) || ! is_string($note['world'] ?? null) || preg_match(self::NAME, $note['world']) !== 1 || ! is_array($note['files'] ?? null)) {
            return null;
        }
        $files = array_filter($note['files'], fn (mixed $size, int|string $path): bool => is_int($size) && is_string($path) && ! str_contains($path, '..'), ARRAY_FILTER_USE_BOTH);
        $why = in_array($note['why'] ?? null, ['hand', 'plan', 'back', 'update', 'taken'], true) ? $note['why'] : 'hand';

        return ['world' => $note['world'], 'why' => $why, 'by' => is_string($note['by'] ?? null) ? mb_substr($note['by'], 0, 100) : null, 'at' => is_string($note['at'] ?? null) && strtotime($note['at']) !== false ? $note['at'] : gmdate('c', 0),
            'packed' => ($note['packed'] ?? true) === true, 'files' => $files];
    }

    /** @param array<string, int> $files */
    public function sign(string $stamp, string $world, string $why, ?string $by, bool $packed, array $files): void
    {
        $path = self::COPIES."/$stamp/note.json";
        $this->place->files->folder(dirname($path));
        Sheet::put($this->place->files, $path, json_encode(['world' => $world, 'why' => $why, 'by' => $by, 'at' => gmdate('c'), 'packed' => $packed, 'files' => (object) $files], JSON_THROW_ON_ERROR | JSON_INVALID_UTF8_SUBSTITUTE | JSON_UNESCAPED_SLASHES), false);
    }

    /** Copies made by themselves, over the number the owner of the panel chose. Those made by hand and what was replaced stay. */
    public function tidy(int $most): void
    {
        $old = array_slice(array_values(array_filter($this->copies(), fn (array $copy): bool => in_array($copy['why'], ['plan', 'update'], true))), max(1, $most));
        $old === [] || $this->place->files->remove(...array_map(fn (array $copy): string => self::COPIES."/{$copy['id']}", $old));
    }

    /** Archives that were uploaded or put there by SFTP. @return list<array{name: string, size: int, changed: string}> */
    public function arrivals(): array
    {
        $all = array_filter($this->place->files->in(self::ARRIVALS), fn (array $entry): bool => ! $entry['folder'] && self::archive($entry['name']));

        return array_values(array_map(fn (array $entry): array => array_diff_key($entry, ['folder' => 0]), $all));
    }

    public static function archive(string $name): bool
    {
        return preg_match('/^[^\/\x00-\x1f]{1,200}\.(zip|tar\.gz|tgz|tar)$/Diu', $name) === 1 && ! str_contains($name, '..');
    }

    /** Where in an unpacked archive the world lies. */
    public function find(string $folder, int $deep = 6): ?string
    {
        $in = $this->place->files->in($folder);
        if (isset($in['Level.sav']) && ! $in['Level.sav']['folder']) {
            return $folder;
        }
        // The game's own backups lie in the folder of a world: they are not the world.
        foreach ($deep > 0 ? $in : [] as $name => $entry) {
            $below = $entry['folder'] && strtolower((string) $name) !== 'backup' ? $this->find("$folder/$name", $deep - 1) : null;
            if ($below !== null) {
                return $below;
            }
        }

        return null;
    }
}
