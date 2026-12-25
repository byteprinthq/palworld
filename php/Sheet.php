<?php

declare(strict_types=1);

namespace Palworld;

use Pterodactyl\Models\User;
use Throwable;

/** The settings of a server: what they are, what may be written, and writing them so that a file is never left cut. */
final class Sheet
{
    public const string COPIES = ServerFiles::OURS.'/settings';

    private const int KEPT = 30;

    private ?Options $now;

    private ?Options $defaults;

    /** "waiting": values wait for the next start. "missing", "cut": the file of the game is not there or not whole. */
    public readonly bool $waiting;

    public readonly ?string $trouble;

    public function __construct(private readonly Place $place)
    {
        $files = $place->files;
        $this->defaults = Options::read($files->text(Place::DEFAULTS) ?? '');
        $next = Options::read($files->text($place->next()) ?? '');
        $this->waiting = $next !== null && $next->whole;
        $text = $this->waiting ? null : $files->text($place->ini());
        $this->now = $this->waiting ? $next : Options::read($text ?? '');
        $this->trouble = $this->waiting ? null : ($text === null ? 'missing' : ($this->now === null ? 'empty' : ($this->now->whole ? null : 'cut')));
    }

    /** A game that was never started has neither file: then there is nothing to show. */
    public function empty(): bool
    {
        return $this->defaults === null && $this->now === null;
    }

    /** @return list<string> */
    public function names(): array
    {
        return array_values(array_unique([...($this->defaults?->names() ?? []), ...($this->now?->names() ?? [])]));
    }

    public function initial(string $id): ?string
    {
        return $this->defaults?->raw($id);
    }

    /** What counts for the game at its next start, as it would stand in the file. */
    public function raw(string $id): ?string
    {
        $file = $this->now?->raw($id) ?? $this->initial($id);
        $said = $this->place->bound->value($id);
        if ($said === null) {
            return $file;
        }

        return match ($this->kind($id)) {
            'text', 'secret' => '"'.$said.'"',
            'switch' => in_array(strtolower($said), ['1', 'true', 'yes', 'on'], true) ? 'True' : 'False',
            // A variable left empty is no number: the file stays as it is.
            default => $said === '' ? $file : $said,
        };
    }

    public function plain(string $id): string
    {
        return Options::plain($this->raw($id));
    }

    public function kind(string $id): string
    {
        $like = $this->initial($id) ?? $this->now?->raw($id) ?? '';

        return match (true) {
            Facts::secret($id) => 'secret',
            isset(Facts::CHOICES[$id]) => 'choice',
            $id === 'DenyTechnologyList' => 'names',
            preg_match('/^(true|false)$/iD', $like) === 1 => 'switch',
            preg_match('/^-?\d+$/D', $like) === 1 => 'whole',
            preg_match('/^-?\d*\.\d+$/D', $like) === 1 => 'number',
            str_starts_with($like, '"') => 'text',
            preg_match('/^\([\w,\s]*\)$/D', $like) === 1 => 'list',
            $like !== '' && preg_match('/^\w+$/D', $like) === 1 => 'word',
            default => 'raw',
        };
    }

    /** @return array{0: int|float|null, 1: int|float|null} */
    private function limits(string $id): array
    {
        $limits = Facts::LIMITS[$id] ?? null;
        if ($limits !== null) {
            return $limits;
        }

        // What the game itself ships below zero may be below zero.
        return [(float) ($this->initial($id) ?? 0) < 0 ? null : 0, null];
    }

    /** @return list<string> */
    private static function parts(string $raw): array
    {
        return array_values(array_filter(array_map(fn (string $one): string => trim($one, " \t\""), explode(',', trim($raw, '() '))), fn (string $one): bool => $one !== ''));
    }

    /** What the form shows for a raw value. */
    private function shown(string $id, ?string $raw): mixed
    {
        return match ($this->kind($id)) {
            'secret' => null,
            'switch' => strcasecmp((string) $raw, 'true') === 0,
            'number', 'whole' => is_numeric($raw) ? +$raw : null,
            'list', 'names' => self::parts((string) $raw),
            default => Options::plain($raw),
        };
    }

    /** @return list<array<string, mixed>> */
    public function rows(?User $user): array
    {
        $rows = [];
        foreach ($this->names() as $id) {
            $kind = $this->kind($id);
            [$least, $most] = in_array($kind, ['number', 'whole'], true) ? $this->limits($id) : [null, null];
            $raw = $this->raw($id);
            $first = $this->initial($id);
            $all = $kind === 'list' ? array_values(array_unique([...self::parts((string) $first), ...self::parts((string) $raw)])) : (Facts::CHOICES[$id] ?? []);
            // A choice that came with a newer version is kept and shown, not thrown away.
            if ($kind === 'choice' && ! in_array(Options::plain($raw), $all, true)) {
                $all[] = Options::plain($raw);
            }
            $rows[] = ['id' => $id, 'group' => Facts::group($id), 'kind' => $kind, 'value' => $this->shown($id, $raw), 'default' => $first === null ? null : $this->shown($id, $first), 'set' => Options::plain($raw) !== '',
                'usual' => $first === null || Options::same($raw, $first), 'min' => $least, 'max' => $most, 'choices' => $all, 'open' => $this->place->bound->open($id, $user), 'egg' => $this->place->bound->has($id),
                'heavy' => in_array($id, Facts::HEAVY, true)];
        }

        return $rows;
    }

    /** From what the browser sent to what stands in the file. */
    public function turn(string $id, mixed $sent): string
    {
        throw_unless(in_array($id, $this->names(), true), new Refused('unknown', 422, ['name' => $id]));
        $wrong = new Refused('value_of', 422, ['name' => $id]);
        $like = $this->initial($id) ?? $this->now?->raw($id) ?? '';
        $kind = $this->kind($id);
        // The panel hands an emptied field on as nothing at all: for a text that is the empty one, "no password" for example.
        if ($sent === null && ($kind === 'text' || $kind === 'secret')) {
            $sent = '';
        }
        if ($kind === 'switch') {
            throw_unless(is_bool($sent), $wrong);

            return $sent ? 'True' : 'False';
        }
        if ($kind === 'number' || $kind === 'whole') {
            throw_unless((is_int($sent) || is_float($sent) || is_string($sent)) && is_numeric($sent) && is_finite((float) $sent) && abs((float) $sent) < 1e9, $wrong);
            throw_if($kind === 'whole' && (float) $sent !== floor((float) $sent), $wrong);
            [$least, $most] = $this->limits($id);
            throw_if(($least !== null && $sent < $least) || ($most !== null && $sent > $most), new Refused('range', 422, ['name' => $id, 'min' => $least ?? '', 'max' => $most ?? '']));

            return $kind === 'whole' ? (string) (int) $sent : sprintf('%.6F', (float) $sent);
        }
        if ($kind === 'list' || $kind === 'names') {
            throw_unless(is_array($sent) && array_is_list($sent) && count($sent) <= 500, $wrong);
            foreach ($sent as $one) {
                throw_unless(is_string($one) && preg_match('/^\w{1,100}$/D', $one) === 1, $wrong);
            }
            $sent = array_values(array_unique($sent));
            // Nobody at all could join.
            throw_if($id === 'CrossplayPlatforms' && $sent === [], $wrong);

            return $kind === 'list' ? '('.implode(',', $sent).')' : ($sent === [] ? '' : '("'.implode('","', $sent).'")');
        }
        throw_unless(is_string($sent) && mb_check_encoding($sent, 'UTF-8') && mb_strlen($sent) <= 500 && preg_match('/[\x00-\x1f\x7f"\\\\]/', $sent) !== 1, $wrong);
        if ($kind === 'choice') {
            throw_unless(in_array($sent, Facts::CHOICES[$id], true) || $sent === $this->plain($id), $wrong);

            return $sent;
        }
        if ($kind === 'word') {
            throw_unless(preg_match('/^\w{1,64}$/D', $sent) === 1, $wrong);

            return $sent;
        }
        // A kind nobody here knows: only what can be read back the same is written.
        if ($kind === 'raw') {
            throw_unless(Options::read("OptionSettings=(A=$sent,B=1)")?->raw('A') === trim($sent) && Options::read("OptionSettings=(A=$sent,B=1)")->raw('B') === '1', $wrong);

            return trim($sent);
        }

        return str_starts_with($like, '"') || $kind === 'text' || $kind === 'secret' ? "\"$sent\"" : $sent;
    }

    /**
     * What has to be written for these raw values; everything is checked, nothing is changed yet.
     *
     * @param  array<string, string|null>  $raws
     * @return array{text: string, variables: array<string, string>}
     */
    public function plan(array $raws, ?User $user): array
    {
        $variables = [];
        foreach ($raws as $id => $raw) {
            if ($this->place->bound->has((string) $id) && $raw !== null) {
                $variables[$id] = $this->place->bound->fit((string) $id, Options::plain($raw), $user);
            }
        }
        $base = $this->now;
        if ($base === null || ! $base->whole) {
            throw_if($this->defaults === null && $base === null, new Refused('never_started'));
            // Whatever can still be read of a broken file goes over the game's own values.
            $like = $this->defaults ?? $base;
            foreach ($base?->names() ?? [] as $name) {
                $like = $like->with([$name => $base->raw($name)]);
            }
            $base = Options::fresh($like);
        }
        $text = $base->with($raws)->text();
        $back = Options::read($text);
        // Read once more: every value has to come out as it went in.
        foreach ($raws as $id => $raw) {
            throw_unless($back !== null && $back->whole && $back->raw((string) $id) === $raw, new Refused('value_of', 422, ['name' => $id]));
        }

        return ['text' => $text, 'variables' => $variables];
    }

    /** @param array<string, string|null> $raws */
    public function write(array $raws, ?User $user, bool $later = false): void
    {
        $plan = $this->plan($raws, $user);
        $files = $this->place->files;
        if ($later) {
            self::put($files, $this->place->next(), $plan['text'], false);
        } else {
            self::put($files, $this->place->ini(), $plan['text'], true);
            $files->size($this->place->next()) === null || $files->remove($this->place->next());
        }
        foreach ($plan['variables'] as $id => $value) {
            $this->place->bound->put($id, $value);
        }
    }

    /**
     * The new text goes beside the file and is read back, and only a whole one takes its place. A disk that is full or a node that goes away
     * in between leaves the old file as it was.
     */
    public static function put(ServerFiles $files, string $path, string $text, bool $keep): void
    {
        $new = "$path.new";
        $files->folder(dirname($path));
        try {
            $files->size($new) === null || $files->remove($new);
            $files->write($new, $text);
            throw_unless($files->text($new, 5_000_000) === $text, new Refused('not_whole'));
        } catch (Throwable $problem) {
            rescue(fn () => $files->remove($new), report: false);
            throw ServerFiles::full($problem) ? new Refused('full') : $problem;
        }
        $there = $files->size($path) !== null;
        $copy = $keep ? self::COPIES.'/'.gmdate('Y-m-d_H-i-s').'-'.bin2hex(random_bytes(2)).'.ini' : "$path.old";
        if ($there) {
            $files->folder(dirname($copy));
            $keep || ! $files->has($copy) || $files->remove($copy);
            $files->move([['from' => $path, 'to' => $copy]]);
        }
        try {
            $files->move([['from' => $new, 'to' => $path]]);
            throw_if($files->size($path) === null, new Refused('not_whole'));
        } catch (Throwable $problem) {
            $there && rescue(fn () => $files->move([['from' => $copy, 'to' => $path]]), report: false);
            throw $problem;
        }
        if ($there) {
            $keep ? self::tidy($files) : $files->remove($copy);
        }
    }

    private static function tidy(ServerFiles $files): void
    {
        $all = array_filter(array_keys($files->in(self::COPIES)), fn (string|int $name): bool => preg_match('/^\d{4}-[\w-]+\.ini$/D', (string) $name) === 1);
        rsort($all);
        $old = array_slice($all, self::KEPT);
        $old === [] || $files->remove(...array_map(fn (string|int $name): string => self::COPIES."/$name", $old));
    }

    /** @return list<array{id: string, at: string}> the settings as they were before each change, the newest first */
    public static function copies(ServerFiles $files): array
    {
        $all = [];
        foreach (array_keys($files->in(self::COPIES)) as $name) {
            if (preg_match('/^(\d{4}-\d\d-\d\d)_(\d\d)-(\d\d)-(\d\d)-\w+\.ini$/D', (string) $name, $part) === 1) {
                $all[] = ['id' => substr((string) $name, 0, -4), 'at' => "$part[1]T$part[2]:$part[3]:$part[4]Z"];
            }
        }
        rsort($all);

        return $all;
    }

    /**
     * What would change if an earlier state came back. Passwords and what the egg decides stay as they are.
     *
     * @return array<string, string> raw values
     */
    public function back(string $id): array
    {
        throw_unless(preg_match('/^\d{4}-\d\d-\d\d_\d\d-\d\d-\d\d-\w+$/D', $id) === 1, new Refused('gone', 404));
        $old = Options::read($this->place->files->text(self::COPIES."/$id.ini") ?? '') ?? throw new Refused('gone', 404);
        $changes = [];
        foreach ($old->names() as $name) {
            $raw = (string) $old->raw($name);
            if (! Facts::secret($name) && ! $this->place->bound->has($name) && ! Options::same($raw, $this->raw($name))) {
                $changes[$name] = $raw;
            }
        }

        return $changes;
    }

    /**
     * What a ready set would change here. Settings this version of the game does not have are left out.
     *
     * @return array<string, string>
     */
    public function preset(string $name): array
    {
        $wanted = Facts::PRESETS[$name] ?? [];
        if (in_array($name, ['normal', 'relaxed', 'hard'], true)) {
            // Relaxed and hard start from the game's own rules too, or "hard" after "relaxed" would keep half of it.
            foreach ($this->names() as $id) {
                if (in_array(Facts::group($id), Facts::RULES, true) && $id !== 'RandomizerSeed' && $id !== 'DenyTechnologyList' && $this->initial($id) !== null) {
                    $wanted += [$id => $this->initial($id)];
                }
            }
        }
        $changes = [];
        foreach ($wanted as $id => $raw) {
            if (in_array($id, $this->names(), true) && ! Options::same($raw, $this->raw($id))) {
                $changes[$id] = $raw;
            }
        }

        return $changes;
    }

    /** Raw values as the form shows them. @param array<string, string> $raws @return array<string, mixed> */
    public function display(array $raws): array
    {
        return array_map(fn (string $id): mixed => $this->shown($id, $raws[$id]), array_combine(array_keys($raws), array_keys($raws)));
    }
}
