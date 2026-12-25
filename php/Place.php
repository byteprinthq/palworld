<?php

declare(strict_types=1);

namespace Palworld;

use Pterodactyl\Models\Server;
use Pterodactyl\Services\Extensions\ExtensionSettings;

/** Whether a server runs Palworld, and where on it things lie. Paths are seen from the root of the server, without a slash in front. */
final readonly class Place
{
    public const string GAMES = 'Pal/Saved/SaveGames';

    public const string WORLDS = self::GAMES.'/0';

    public const string BANS = self::GAMES.'/banlist.txt';

    public const string DEFAULTS = 'DefaultPalWorldSettings.ini';

    private function __construct(public Server $server, public ServerFiles $files, public Bound $bound, public bool $windows) {}

    public static function fits(Server $server): bool
    {
        $chosen = array_filter(array_map(fn (mixed $name): string => mb_strtolower(trim((string) $name)), (array) (new ExtensionSettings('palworld')->get('eggs') ?? [])));

        return $chosen !== [] ? in_array(mb_strtolower($server->egg->name), $chosen, true)
            : preg_match('/PalServer/i', $server->startup) === 1 || preg_match('/\bpalworld\b/i', $server->egg->name) === 1;
    }

    public static function of(Server $server, ?ServerFiles $files = null): self
    {
        throw_unless(self::fits($server), new Refused('game', 404));

        return new self($server, $files ?? new ServerFiles($server), Bound::of($server), preg_match('/Win64|\.exe\b/i', $server->startup) === 1);
    }

    public function config(): string
    {
        return 'Pal/Saved/Config/'.($this->windows ? 'WindowsServer' : 'LinuxServer');
    }

    public function ini(): string
    {
        return $this->config().'/PalWorldSettings.ini';
    }

    /** Holds the name of the folder of the world that is loaded. */
    public function chooser(): string
    {
        return $this->config().'/GameUserSettings.ini';
    }

    /** Settings that wait for the next start. */
    public function next(): string
    {
        return ServerFiles::OURS.'/next/'.$this->ini();
    }

    /** The folder name of the world that is loaded; null when the game has not chosen one yet. */
    public function world(): ?string
    {
        return self::chosen($this->files->text($this->chooser()) ?? '');
    }

    public static function chosen(string $text): ?string
    {
        return preg_match('/^[ \t]*DedicatedServerName[ \t]*=[ \t]*"?([0-9A-Za-z_-]{1,64})"?[ \t]*\r?$/mi', $text, $part) === 1 ? $part[1] : null;
    }

    public static function choose(string $text, string $world): string
    {
        $line = "DedicatedServerName=$world";
        if (preg_match('/^[ \t]*DedicatedServerName[ \t]*=[^\r\n]*/mi', $text) === 1) {
            return (string) preg_replace('/^[ \t]*DedicatedServerName[ \t]*=[^\r\n]*/mi', $line, $text);
        }
        $head = '/Script/Pal.PalGameLocalSettings';
        if (preg_match('/^\['.preg_quote($head, '/').'\][ \t]*\r?$/mi', $text, $at, PREG_OFFSET_CAPTURE) === 1) {
            $to = $at[0][1] + strlen($at[0][0]);

            return substr($text, 0, $to)."\n$line".substr($text, $to);
        }

        return ltrim(rtrim($text)."\n\n[$head]\n$line\n");
    }
}
