<?php

declare(strict_types=1);

namespace Palworld;

/**
 * The one long line of PalWorldSettings.ini: OptionSettings=(Name=value,Name=value,...). Only the values that are asked for are exchanged; every
 * other sign of the file, also names nobody here has heard of, stays as it was.
 */
final class Options
{
    public const string SECTION = '[/Script/Pal.PalGameWorldSettings]';

    /** @param list<array{string, string}> $pairs */
    private function __construct(private readonly string $before, private array $pairs, private readonly string $after, public readonly bool $whole) {}

    /** Null: the file holds no such line. Not "whole": the line breaks off or is spread over several, and the game would not read all of it. */
    public static function read(string $text): ?self
    {
        if (preg_match('/^[ \t]*OptionSettings[ \t]*=[ \t]*\(/mi', $text, $head, PREG_OFFSET_CAPTURE) !== 1) {
            return null;
        }
        $from = $head[0][1] + strlen($head[0][0]);
        $size = strlen($text);
        $pairs = [];
        $piece = '';
        $deep = 1;
        $quoted = false;
        $whole = true;
        for ($at = $from; $at < $size; $at++) {
            $sign = $text[$at];
            if ($sign === "\n" || $sign === "\r") {
                $whole = false;
                // The next section begins, or an open quote never ended: what is left over is not ours to read.
                if ($quoted || preg_match('/\G\s*(?:\[|$)/', $text, offset: $at) === 1) {
                    break;
                }

                continue;
            }
            if ($quoted) {
                $piece .= $sign;
                if ($sign === '\\' && $at + 1 < $size) {
                    $piece .= $text[++$at];
                } elseif ($sign === '"') {
                    $quoted = false;
                }

                continue;
            }
            $quoted = $sign === '"';
            $deep += $sign === '(' ? 1 : ($sign === ')' ? -1 : 0);
            if ($deep === 0) {
                self::add($pairs, $piece);

                return new self(substr($text, 0, $from), $pairs, substr($text, $at), $whole);
            }
            if ($sign === ',' && $deep === 1) {
                self::add($pairs, $piece);
                $piece = '';
            } else {
                $piece .= $sign;
            }
        }
        // It broke off: the last piece may be half a value, so it is left out.
        return new self(substr($text, 0, $from), $pairs, ')'.substr($text, $at), false);
    }

    /** @param list<array{string, string}> $pairs */
    private static function add(array &$pairs, string $piece): void
    {
        if (trim($piece) !== '') {
            [$name, $value] = explode('=', $piece, 2) + [1 => ''];
            $pairs[] = [trim($name), trim($value)];
        }
    }

    public function has(string $name): bool
    {
        return $this->raw($name) !== null;
    }

    /** The value as it stands there, with its quotes. The game takes the last one of two. */
    public function raw(string $name): ?string
    {
        $found = null;
        foreach ($this->pairs as [$one, $value]) {
            if (strcasecmp($one, $name) === 0) {
                $found = $value;
            }
        }

        return $found;
    }

    /** @return list<string> */
    public function names(): array
    {
        return array_values(array_unique(array_column($this->pairs, 0)));
    }

    /** @param array<string, string|null> $values raw values; null takes the name out */
    public function with(array $values): self
    {
        $new = clone $this;
        foreach ($values as $name => $value) {
            $name = (string) $name;
            $there = false;
            foreach ($new->pairs as $at => [$one]) {
                if (strcasecmp($one, $name) === 0) {
                    $there = true;
                    if ($value === null) {
                        unset($new->pairs[$at]);
                    } else {
                        $new->pairs[$at][1] = $value;
                    }
                }
            }
            $new->pairs = array_values($new->pairs);
            $there || $value === null || $new->pairs[] = [$name, $value];
        }

        return $new;
    }

    public function text(): string
    {
        return $this->before.implode(',', array_map(fn (array $pair): string => "$pair[0]=$pair[1]", $this->pairs)).$this->after;
    }

    /** A file with nothing but this line in it. */
    public static function fresh(?self $like): self
    {
        return new self(self::SECTION."\nOptionSettings=(", $like->pairs ?? [], ")\n", true);
    }

    /** "2" and "2.000000", "true" and "True" are the same to the game. */
    public static function same(?string $one, ?string $other): bool
    {
        if ($one === null || $other === null) {
            return $one === $other;
        }

        return $one === $other || (is_numeric($one) && is_numeric($other) ? abs((float) $one - (float) $other) < 0.0000005
            : preg_match('/^(true|false)$/iD', $one) === 1 && strcasecmp($one, $other) === 0);
    }

    /** What stands between the quotes. */
    public static function plain(?string $raw): string
    {
        $raw ??= '';

        return strlen($raw) > 1 && $raw[0] === '"' && str_ends_with($raw, '"') ? stripslashes(substr($raw, 1, -1)) : $raw;
    }
}
