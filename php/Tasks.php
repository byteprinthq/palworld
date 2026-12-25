<?php

declare(strict_types=1);

namespace Palworld;

use Closure;
use Pterodactyl\Exceptions\Http\Connection\DaemonConnectionException;
use Pterodactyl\Models\EggVariable;
use Pterodactyl\Services\Extensions\ExtensionSettings;

/**
 * What a job does while the server is off (a copy also while it runs). Each task may be cut off at any place and is called again with what it
 * noted in "s". It gives back the seconds to wait before it is called again, or null when it is finished.
 */
final readonly class Tasks
{
    private const int LONGEST = 3600;

    private ServerFiles $files;

    private Worlds $worlds;

    /** @param Closure(array<string, mixed>): mixed $note keeps the state */
    public function __construct(private Place $place, private Job $job, private Closure $note)
    {
        $this->files = $place->files;
        $this->worlds = new Worlds($place);
    }

    /** @return array<string, mixed> */
    private function state(): array
    {
        return $this->job->data['s'] ?? [];
    }

    /** @param array{values: array<string, string>, only?: array<string, string>} $do */
    public function settings(array $do): ?int
    {
        $sheet = new Sheet($this->place);
        $values = $do['values'];
        foreach ($do['only'] ?? [] as $id => $ours) {
            // Somebody changed it during the event: theirs stays.
            if (! Options::same($sheet->raw((string) $id), $ours)) {
                unset($values[$id]);
            }
        }
        if ($this->job->kind === 'event' && ! isset($this->job->data['before'])) {
            // Read after the stop, right before it is changed.
            $before = [];
            foreach (array_keys($values) as $id) {
                $before[$id] = $sheet->raw((string) $id) ?? $sheet->initial((string) $id);
            }
            $this->job->data = ['before' => $before] + $this->job->data;
            $this->job->save();
        }
        $values === [] && ! $sheet->waiting || $sheet->write($values, $this->job->user());

        return null;
    }

    /** @param array{name: string, value: string} $do */
    public function variable(array $do): ?int
    {
        $variable = $this->place->bound->named($do['name']);
        if ($variable instanceof EggVariable && $this->place->bound->said($do['name']) !== $do['value']) {
            app(\Pterodactyl\Contracts\Servers\UpdatesServerVariable::class)->update($this->place->server, $variable->id, $do['value']);
        }

        return null;
    }

    /** Packs a world into one archive in our folder. @param array{world?: string, why: string} $do */
    public function copy(array $do): ?int
    {
        $s = $this->state();
        $world = $s['world'] ?? $do['world'] ?? $this->place->world();
        if ($world === null || ! $this->files->has(Worlds::path($world).'/Level.sav')) {
            // Before an update or a restart there may simply be no world yet.
            throw_if($do['why'] === 'hand', new Refused('no_world'));

            return null;
        }
        $path = Worlds::path($world);
        $list = fn (): array => array_values(array_filter(array_map(strval(...), array_keys($this->files->in($path))), fn (string $name): bool => str_ends_with($name, '.tar.gz')));
        if (! isset($s['packing'])) {
            // A copy of something broken would push out the good ones.
            throw_if($this->worlds->whole($path) === 'cut', new Refused('world_cut'));
            $s = ['world' => $world, 'before' => $list(), 'mark' => $this->mark($path), 'packing' => time()] + $s;
            ($this->note)($s);
            $names = array_values(array_filter(array_map(strval(...), array_keys($this->files->in($path))), fn (string $name): bool => $name !== 'backup' && ! str_ends_with($name, '.tar.gz')));
            try {
                $this->files->pack($path, $names);
            } catch (DaemonConnectionException $problem) {
                // Nothing is being packed: asked again, not waited for an hour with the server off.
                ($this->note)(array_diff_key($s, ['packing' => 0]));
                throw $problem;
            }
        }
        $made = array_values(array_diff($list(), $s['before']));
        if ($made === [] || ($size = (int) $this->files->size("$path/$made[0]")) === 0 || $size !== ($s['seen'] ?? null)) {
            throw_if(time() - $s['packing'] > self::LONGEST, new Refused('copy_failed'));
            ($this->note)(['seen' => $size ?? 0] + $s);

            return 3;
        }
        if ($s['mark'] !== $this->mark($path)) {
            // The game saved in between: such a copy may hold two different moments.
            $this->files->remove("$path/$made[0]");
            throw_if(($s['again'] ?? 0) >= 6, new Refused('restless'));
            ($this->note)(['world' => $world, 'again' => ($s['again'] ?? 0) + 1]);

            return 2;
        }
        $stamp = Worlds::stamp();
        $this->files->folder(Worlds::COPIES."/$stamp");
        $this->files->move([['from' => "$path/$made[0]", 'to' => Worlds::COPIES."/$stamp/world.tar.gz"]]);
        $this->worlds->sign($stamp, $world, $do['why'], $this->job->user()?->username, true, $this->files->tree($path, ['backup']));
        $this->worlds->tidy((int) (new ExtensionSettings('palworld')->get('copies') ?? 10));

        return null;
    }

    /** Changes when the game saves. */
    private function mark(string $path): string
    {
        $this->files->fresh();
        $times = array_map(fn (array $entry): string => $entry['changed'], array_filter([...$this->files->in($path), ...$this->files->in("$path/Players")], fn (array $entry): bool => str_ends_with($entry['name'], '.sav')));

        return md5(json_encode([$times, $this->files->tree($path, ['backup', ...array_filter(array_map(strval(...), array_keys($this->files->in($path))), fn (string $name): bool => str_ends_with($name, '.tar.gz'))])]) ?: '');
    }

    /** What is in the place of a world now becomes a copy that can come back the same way. @param array<string, mixed> $s @return array<string, mixed> */
    private function aside(string $world, array $s): array
    {
        if ($s['moved'] ?? false) {
            return $s;
        }
        $path = Worlds::path($world);
        if (isset($s['aside'])) {
            // Cut off in the middle of it: the rest follows.
            $s['aside'] === '' || $this->shift($path, Worlds::COPIES."/{$s['aside']}/files");
            $s['moved'] = true;
            ($this->note)($s);

            return $s;
        }
        $tree = $this->files->tree($path, ['backup']);
        $stamp = Worlds::stamp();
        $s = ['world' => $world, 'aside' => $tree === [] ? '' : $stamp] + $s;
        if ($tree !== []) {
            // Signed first: also half of it can be found again.
            $this->worlds->sign($stamp, $world, 'back', $this->job->user()?->username, false, $tree);
            $this->files->folder(Worlds::COPIES."/$stamp/files");
        }
        ($this->note)($s);
        $tree === [] || $this->shift($path, Worlds::COPIES."/$stamp/files");
        $s['moved'] = true;
        ($this->note)($s);

        return $s;
    }

    /** All but the game's own backups. */
    private function shift(string $from, string $to): void
    {
        $moves = [];
        foreach (array_keys($this->files->in($from)) as $name) {
            if ((string) $name !== 'backup' && ! $this->files->has("$to/$name")) {
                $moves[] = ['from' => "$from/$name", 'to' => "$to/$name"];
            }
        }
        $moves === [] || $this->files->move($moves);
    }

    /** A way back went wrong. @param array<string, mixed> $s */
    public function undo(array $s): void
    {
        $path = Worlds::path($s['world']);
        // Where it came from it still is, or it goes back there.
        if (isset($s['source']) && ($s['moved'] ?? false)) {
            $this->files->folder($s['source']);
            $this->shift($path, $s['source']);
        }
        // Only once everything of before is safe aside, what lies here is the half that was being brought.
        if (($s['moved'] ?? false) && isset($s['bringing'])) {
            $half = array_values(array_filter(array_map(strval(...), array_keys($this->files->in($path))), fn (string $name): bool => $name !== 'backup'));
            $half === [] || $this->files->remove(...array_map(fn (string $name): string => "$path/$name", $half));
        }
        if ($s['aside'] !== '') {
            $this->shift(Worlds::COPIES."/{$s['aside']}/files", $path);
            $this->files->remove(Worlds::COPIES."/{$s['aside']}");
        }
    }

    /** Brings a copy back. @param array{copy: string} $do */
    public function back(array $do): ?int
    {
        $note = $this->worlds->note($do['copy']) ?? throw new Refused('gone');
        $s = $this->state();
        $path = Worlds::path($note['world']);
        $home = Worlds::COPIES."/{$do['copy']}";
        if (! isset($s['aside'])) {
            throw_unless($this->files->has($note['packed'] ? "$home/world.tar.gz" : "$home/files/Level.sav"), new Refused('gone'));
        }
        $s = $this->aside($note['world'], $s);
        if (! $note['packed']) {
            $s = ['source' => "$home/files"] + $s;
            ($this->note)($s);
            $this->files->folder($path);
            $this->shift("$home/files", $path);
        } elseif (! isset($s['bringing'])) {
            $this->files->folder($path);
            $s = ['bringing' => time()] + $s;
            ($this->note)($s);
            $done = $this->files->unpack("$home/world.tar.gz", $path);
            ($this->note)($s = ['told' => $done] + $s);
        }
        $this->files->fresh();
        $there = $this->files->tree($path, ['backup']);
        $right = array_all($note['files'], fn (int $size, string $name): bool => ($there[$name] ?? null) === $size);
        if (! $right) {
            throw_if($s['told'] ?? true, new Refused('copy_broken'));
            throw_if(time() - $s['bringing'] > self::LONGEST, new Refused('copy_broken'));

            return 4;
        }
        // The files are the world now: an empty copy is not kept.
        $note['packed'] || $this->files->remove($home);

        return null;
    }

    /** Brings back one of the backups the game makes itself. @param array{world: string, own: string} $do */
    public function own(array $do): ?int
    {
        throw_unless(preg_match('/^[\d.-]{19}$/D', $do['own']) === 1, new Refused('gone'));
        $path = Worlds::path($do['world']);
        $from = "$path/backup/world/{$do['own']}";
        $s = $this->state();
        if (! isset($s['aside'])) {
            throw_unless($this->worlds->whole($from) !== 'missing', new Refused('gone'));
            throw_if(in_array($this->worlds->whole($from), ['cut', 'foreign'], true), new Refused('copy_broken'));
        }
        $s = $this->aside($do['world'], ['source' => $from] + $s);
        ($this->note)($s);
        $this->shift($from, $path);
        throw_unless($this->files->has("$path/Level.sav"), new Refused('copy_broken'));
        $this->files->remove($from);

        return null;
    }

    /** Which world the next start loads. A name that is not there yet: the game makes a new one. @param array{world: string} $do */
    public function choose(array $do): ?int
    {
        throw_unless(preg_match(Worlds::NAME, $do['world']) === 1, new Refused('gone'));
        Sheet::put($this->files, $this->place->chooser(), Place::choose($this->files->text($this->place->chooser()) ?? '', $do['world']), false);

        return null;
    }

    /** A world from another host or from a co-op game. @param array{file: string, choose: bool} $do */
    public function take(array $do): ?int
    {
        throw_unless(Worlds::archive($do['file']), new Refused('gone'));
        $s = $this->state();
        $to = Worlds::UNPACKED."/{$this->job->id}";
        if (! isset($s['bringing'])) {
            throw_unless($this->files->has(Worlds::ARRIVALS."/{$do['file']}"), new Refused('gone'));
            Entries::check($this->files, Worlds::ARRIVALS."/{$do['file']}", Worlds::room($this->place->server));
            $this->files->folder($to);
            ($this->note)($s = ['bringing' => time()]);
            try {
                ($this->note)($s = ['told' => $this->files->unpack(Worlds::ARRIVALS."/{$do['file']}", $to)] + $s);
            } catch (DaemonConnectionException $problem) {
                if (ServerFiles::refused($problem)) {
                    $this->files->remove($to);
                    throw new Refused('archive');
                }
                // The node was away: asked again, not waited for.
                ($this->note)($s = []);
                throw $problem;
            }
        }
        if (! isset($s['name'])) {
            $this->files->fresh();
            $tree = md5(json_encode($this->files->tree($to, [], 8)) ?: '');
            // Without a word from the node it is finished when nothing grows any more.
            if (! ($s['told'] ?? false) && $tree !== ($s['seen'] ?? null)) {
                throw_if(time() - $s['bringing'] > self::LONGEST, new Refused('archive'));
                ($this->note)(['seen' => $tree] + $s);

                return 8;
            }
            $found = $this->worlds->find($to);
            $state = $found === null ? 'missing' : $this->worlds->whole($found);
            if ($found === null || in_array($state, ['cut', 'foreign'], true)) {
                $this->files->remove($to);
                throw new Refused($found === null ? 'no_world_in' : 'world_cut');
            }
            $name = strtoupper(basename($found));
            $name = preg_match('/^[0-9A-F]{32}$/D', $name) === 1 && ! $this->files->has(Place::WORLDS."/$name") ? $name : Worlds::fresh();
            $about = ['rules' => $this->files->has("$found/".Worlds::RULES), 'host' => $this->files->has("$found/Players/00000000000000000000000000000001.sav"), 'world' => $name];
            // Its rules would be stronger than the settings of this server. They stay in the archive.
            $about['rules'] && $this->files->remove("$found/".Worlds::RULES);
            $this->job->data = ['about' => $about + ($this->job->data['about'] ?? [])] + $this->job->data;
            ($this->note)($s = ['name' => $name, 'found' => $found] + $s);
        }
        if (! $this->files->has(Worlds::path($s['name']))) {
            $this->files->folder(Place::WORLDS);
            $this->files->move([['from' => $s['found'], 'to' => Worlds::path($s['name'])]]);
        }
        throw_unless($this->files->has(Worlds::path($s['name']).'/Level.sav'), new Refused('archive'));
        $this->files->has($to) && $this->files->remove($to);

        return $do['choose'] ? $this->choose(['world' => $s['name']]) : null;
    }

    /** Which mods the Windows program loads. @param array{on: bool, active: list<string>} $do */
    public function mods(array $do): ?int
    {
        Sheet::put($this->files, Mods::FILE, Mods::with($this->files->text(Mods::FILE) ?? '', $do['on'], $do['active']), false);

        return null;
    }
}
