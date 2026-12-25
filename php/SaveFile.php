<?php

declare(strict_types=1);

namespace Palworld;

/** The first bytes of a .sav: how long the packed part is, then a mark. That is enough to see a file that was cut. */
final class SaveFile
{
    public const int HEAD = 12;

    /** "whole", "cut", "foreign" (no saved file of this game) or "unsure" (a form nobody here knows yet) */
    public static function state(string $head, int $size): string
    {
        if (strlen($head) < self::HEAD || $size < self::HEAD) {
            return $size === 0 || trim($head, "\0") === '' ? 'cut' : 'foreign';
        }
        $mark = substr($head, 8, 3);
        if ($mark === 'CNK') {
            return 'unsure';
        }
        if (preg_match('/^Pl[A-Z]$/D', $mark) !== 1) {
            return trim($head, "\0") === '' ? 'cut' : 'foreign';
        }
        if ($mark !== 'PlM' && $mark !== 'PlZ') {
            return 'unsure';
        }
        $packed = unpack('V', substr($head, 4, 4))[1];

        // With PlZ and a 2 behind it the length is the one between two rounds of packing: only the newer form can be held against the size.
        return $mark === 'PlM' ? ($size === $packed + self::HEAD ? 'whole' : 'cut') : ($head[11] === '1' && $size !== $packed + self::HEAD ? 'cut' : 'whole');
    }
}
