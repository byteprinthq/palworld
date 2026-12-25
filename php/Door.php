<?php

declare(strict_types=1);

namespace Palworld;

use Pterodactyl\Contracts\Servers\UpdatesServerStartup;
use Pterodactyl\Models\Server;
use Pterodactyl\Models\User;

/**
 * The way to the game's own interface (REST), which its maker does not want to be open to the Internet. A small script of ours starts with the
 * server and hands the panel's questions on inside of it: see door/door.sh. The panel writes a question as a file and reads the answer as one.
 */
final readonly class Door
{
    public const string SCRIPT = ServerFiles::OURS.'/door.sh';

    public const string PREFIX = '[ -f .palworld/door.sh ] && bash .palworld/door.sh; ';

    private const string FOLDER = ServerFiles::OURS.'/door';

    public function __construct(private Place $place) {}

    /** Whether the script starts with the server. That it did start shows only when it answers. */
    public static function set(Server $server): bool
    {
        return str_contains($server->startup, self::PREFIX);
    }

    /** The interface has to be on, and it needs an administrator password. */
    public static function ready(Sheet $sheet): bool
    {
        return $sheet->raw('RESTAPIEnabled') === 'True' && $sheet->plain('AdminPassword') !== '';
    }

    /**
     * Several questions in one go.
     *
     * @param  array<string, array{0: string, 1?: array<string, mixed>}>  $questions  name => [address, body]; with a body it is sent, without one it is read
     * @return array<string, array{status: int, body: string}>|null null: nobody answered
     */
    public function ask(array $questions, int $seconds = 7): ?array
    {
        $sheet = new Sheet($this->place);
        if (! self::set($this->place->server) || ! self::ready($sheet)) {
            return null;
        }
        $port = max(1, min(65535, (int) ($sheet->raw('RESTAPIPort') ?? 8212)));
        // Not to be guessed by a player who puts something like it into a name.
        $mark = bin2hex(random_bytes(12));
        $text = self::config($questions, $port, $sheet->plain('AdminPassword'), $mark);
        $id = bin2hex(random_bytes(8));
        $files = $this->place->files;
        $files->folder(self::FOLDER);
        try {
            $files->write(self::FOLDER."/$id.ask", $text);
            $until = microtime(true) + $seconds;
            do {
                usleep(400_000);
                $files->fresh();
                $found = $files->size(self::FOLDER."/$id.out") !== null;
            } while (! $found && microtime(true) < $until);
            $answer = $found ? $files->text(self::FOLDER."/$id.out", 5_000_000) : null;
        } finally {
            // The question holds the password: it does not stay lying there, also when the node failed in between.
            rescue(function () use ($files, $id): void {
                $files->fresh();
                $left = array_values(array_filter([self::FOLDER."/$id.ask", self::FOLDER."/$id.out"], $files->has(...)));
                $left === [] || $files->remove(...$left);
            }, report: false);
        }

        return $answer === null ? null : self::read($answer, array_keys($questions), $mark);
    }

    /** @param array<string, array{0: string, 1?: array<string, mixed>}> $questions */
    public static function config(array $questions, int $port, string $password, string $mark): string
    {
        $say = fn (string $value): string => '"'.strtr($value, ['\\' => '\\\\', '"' => '\"', "\n" => '\n', "\r" => '\r', "\t" => '\t']).'"';
        $blocks = [];
        foreach ($questions as $question) {
            $lines = ['url = '.$say("http://127.0.0.1:$port/v1/api/{$question[0]}"), 'user = '.$say("admin:$password"), 'basic', 'noproxy = "*"', 'connect-timeout = 3', 'max-time = 20', 'max-filesize = 4000000',
                'write-out = '.$say("\n$mark %{http_code}\n")];
            if (isset($question[1])) {
                $lines[] = 'header = "Content-Type: application/json"';
                $lines[] = 'data-raw = '.$say(json_encode((object) $question[1], JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES));
            }
            $blocks[] = implode("\n", $lines);
        }

        return implode("\nnext\n", $blocks)."\n# end";
    }

    /**
     * @param  list<string>  $names
     * @return array<string, array{status: int, body: string}>|null
     */
    public static function read(string $answer, array $names, string $mark): ?array
    {
        $parts = preg_split('/\n'.$mark.' (\d{3})\n/', $answer, -1, PREG_SPLIT_DELIM_CAPTURE) ?: [];
        $all = [];
        foreach ($names as $at => $name) {
            $status = (int) ($parts[$at * 2 + 1] ?? 0);
            // 000: nothing listens there, the game is still coming up.
            if ($status === 0) {
                return $all === [] ? null : $all;
            }
            $all[$name] = ['status' => $status, 'body' => mb_scrub($parts[$at * 2])];
        }

        return $all;
    }

    /** Puts the script there and lets it start with the server. Takes effect with the next start. */
    public function open(User $user): void
    {
        Sheet::put($this->place->files, self::SCRIPT, (string) file_get_contents(dirname(__DIR__).'/door/door.sh'), false);
        self::set($this->place->server) || $this->startup(self::PREFIX.$this->place->server->startup);
    }

    public function close(): void
    {
        self::set($this->place->server) && $this->startup(str_replace(self::PREFIX, '', $this->place->server->startup));
        $files = $this->place->files;
        $mine = array_values(array_filter([self::SCRIPT, self::FOLDER, ServerFiles::OURS.'/next'], $files->has(...)));
        $mine === [] || $files->remove(...$mine);
    }

    private function startup(string $line): void
    {
        $server = $this->place->server;
        app(UpdatesServerStartup::class)->update($server, ['startup' => $line, 'skip_scripts' => $server->skip_scripts, 'environment' => []], User::USER_LEVEL_ADMIN);
        $server->refresh();
    }
}
