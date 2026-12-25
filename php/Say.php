<?php

declare(strict_types=1);

namespace Palworld;

use Pterodactyl\Models\Server;
use Pterodactyl\Models\User;
use Throwable;

/** What players read in the game, in the language of the person who set it up, and what people hear through Zrzur Bot. */
final class Say
{
    /** @param array<string, string|int> $with */
    public static function words(string $key, ?User $user, array $with = []): string
    {
        return (string) trans("ext-palworld::game.$key", $with, $user?->language);
    }

    /** A person's own words; {minutes} stands for the time that is left. Never two lines, never signs nobody sees. */
    public static function restart(string $message, int $minutes, ?User $user): string
    {
        $message = self::clean($message);

        return $message === '' ? trans_choice('ext-palworld::game.restart', $minutes, ['count' => $minutes], $user?->language) : str_replace('{minutes}', (string) $minutes, $message);
    }

    public static function clean(string $text): string
    {
        return mb_substr(trim((string) preg_replace('/[\p{Cc}\p{Cf}\s]+/u', ' ', mb_scrub($text))), 0, 200);
    }

    /** @param array<string, string|int> $facts */
    public static function event(string $kind, Server $server, array $facts = []): void
    {
        $facts += ['server' => $server->name];
        $url = url("/server/{$server->uuidShort}/palworld");
        if (in_array($kind, ['restart_failed', 'memory_high', 'restart_coming'], true) && $server->user !== null) {
            Zrzur::person($server->user, $kind, $facts, $url);
        }
        Zrzur::event($kind, $server, $facts, $url);
    }

    /** To everybody in the game. A message that cannot be said stops nothing. */
    public static function loud(Game $game, string $text): void
    {
        try {
            $game->say($text);
        } catch (Throwable $problem) {
            logger()->info('palworld: a message could not be said', ['problem' => $problem->getMessage()]);
        }
    }
}
