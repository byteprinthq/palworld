<?php

declare(strict_types=1);

namespace Palworld;

use Pterodactyl\Exceptions\Http\Connection\DaemonConnectionException;
use Pterodactyl\Facades\Daemon;
use Pterodactyl\Models\Server;
use Pterodactyl\Services\Daemon\DaemonConnection;
use Pterodactyl\Services\Daemon\FilesClient;

/** The files of one server, through the node. Paths are always seen from the root of the server. */
final class ServerFiles
{
    /** Everything of ours lies in here, so that a person can find it and remove it. */
    public const string OURS = '.palworld';

    /** More than this is not listed: a list of that size would not fit into the memory of the panel. */
    private const int MOST_FILES = 50_000;

    private const int MOST_BYTES = 24 * 1024 * 1024;

    /** Lists up to this long are remembered; of the longer ones only the last, or two of them would not fit. */
    private const int SMALL = 500;

    private ?string $large = null;

    private readonly FilesClient $files;

    /** @var array<string, true> folders that were seen */
    private array $known = ['' => true];

    public function __construct(private readonly Server $server)
    {
        $this->files = Daemon::server($server)->files();
    }

    /** @var array<string, array<string, array{name: string, size: int, changed: string, folder: bool}>> */
    private array $listed = [];

    /** @return array<string, array{name: string, size: int, changed: string, folder: bool}> empty when the folder is not there */
    public function in(string $folder): array
    {
        $folder = trim($folder, '/');
        $folder = $folder === '.' ? '' : $folder;
        if (isset($this->listed[$folder])) {
            return $this->listed[$folder];
        }
        if (! $this->there($folder)) {
            return [];
        }
        try {
            $all = $this->list($folder);
        } catch (DaemonConnectionException $problem) {
            throw_unless($this->missing($problem, $folder), $problem);

            return [];
        }
        if (count($all) > self::SMALL) {
            if ($this->large !== null) {
                unset($this->listed[$this->large]);
            }
            $this->large = $folder;
        }

        return $this->listed[$folder] = $all;
    }

    /**
     * Asked of the node directly: the panel's own getDirectory() checks every entry with the validator, which runs out of memory
     * at some thousand files, and a map folder has tens of thousands.
     *
     * @return array<string, array{name: string, size: int, changed: string, folder: bool}>
     */
    private function list(string $folder): array
    {
        $body = DaemonConnection::forNode($this->server->node)
            ->request('GET', "/api/servers/{$this->server->uuid}/files/list-directory", ['query' => ['directory' => "/$folder"]])
            ->body();
        throw_if(strlen($body) > self::MOST_BYTES, new Refused('too_many'));
        $found = json_decode($body, true, 16, JSON_THROW_ON_ERROR);
        unset($body);
        throw_unless(is_array($found), new Refused('unreadable'));
        throw_if(count($found) > self::MOST_FILES, new Refused('too_many'));
        $all = [];
        foreach ($found as $at => $file) {
            unset($found[$at]);
            // A link could lead anywhere, so it is not ours to move or read.
            if (! is_array($file) || ! is_string($file['name'] ?? null) || ($file['symlink'] ?? false)) {
                continue;
            }
            $name = $file['name'];
            $all[$name] = ['name' => $name, 'size' => (int) ($file['size'] ?? 0), 'changed' => (string) ($file['modified'] ?? ''), 'folder' => ($file['file'] ?? true) !== true];
            if ($all[$name]['folder']) {
                $this->known[ltrim("$folder/$name", '/')] = true;
            }
        }

        return $all;
    }

    /** The node writes an error into its log for every folder that is not there. So from the root on, one after the other. */
    private function there(string $folder): bool
    {
        if (! isset($this->known[$folder])) {
            $this->in(str_contains($folder, '/') ? dirname($folder) : '');
        }

        return isset($this->known[$folder]);
    }

    public function text(string $path, int $most = 1_000_000): ?string
    {
        $path = trim($path, '/');
        // The node breaks off when it is asked to read a folder, which looks as if it were away.
        if ($this->in(str_contains($path, '/') ? dirname($path) : '')[basename($path)]['folder'] ?? true) {
            return null;
        }
        try {
            return $this->files->getContent('/'.$path, $most);
        } catch (DaemonConnectionException $problem) {
            throw_unless($this->missing($problem, $path), $problem);

            return null;
        }
    }

    /** A file piece by piece, without keeping it. @param callable(string): void $take */
    public function pour(string $path, callable $take, int $seconds): void
    {
        $body = DaemonConnection::forNode($this->server->node)
            ->request('GET', "/api/servers/{$this->server->uuid}/files/contents", ['query' => ['file' => '/'.trim($path, '/')], 'stream' => true, 'timeout' => $seconds])->toPsrResponse()->getBody();
        $until = time() + $seconds;
        try {
            while (! $body->eof()) {
                if (($more = $body->read(262_144)) !== '') {
                    $take($more);
                }
                throw_if(time() > $until, new Refused('archive'));
            }
        } finally {
            $body->close();
        }
    }

    /** The first bytes of a file, without having the node send the rest. */
    public function head(string $path, int $bytes): ?string
    {
        $path = trim($path, '/');
        if ($this->in(self::above($path))[basename($path)]['folder'] ?? true) {
            return null;
        }
        try {
            $body = DaemonConnection::forNode($this->server->node)
                ->request('GET', "/api/servers/{$this->server->uuid}/files/contents", ['query' => ['file' => "/$path"], 'stream' => true])->toPsrResponse()->getBody();
        } catch (DaemonConnectionException $problem) {
            throw_unless($this->missing($problem, $path), $problem);

            return null;
        }
        $head = '';
        while (strlen($head) < $bytes && ! $body->eof()) {
            $piece = $body->read(min(65_536, $bytes - strlen($head)));
            if ($piece === '') {
                break;
            }
            $head .= $piece;
        }
        $body->close();

        return $head;
    }

    public function size(string $path): ?int
    {
        $entry = $this->in(self::above($path))[basename($path)] ?? null;

        return $entry === null || $entry['folder'] ? null : $entry['size'];
    }

    public static function above(string $path): string
    {
        return str_contains($path, '/') ? dirname($path) : '';
    }

    /** A second file with the same content. The node names it itself, so it is looked for and then put where it belongs. */
    public function copy(string $from, string $to): void
    {
        $above = self::above($from);
        $this->listed = [];
        $before = $this->in($above);
        $this->files->copyFile('/'.$from);
        $this->listed = [];
        $size = $before[basename($from)]['size'] ?? null;
        $end = pathinfo($from, PATHINFO_EXTENSION);
        $new = array_values(array_filter(array_diff_key($this->in($above), $before), fn (array $file): bool => ! $file['folder'] && str_contains($file['name'], ' copy') && ($end === '' || str_ends_with($file['name'], ".$end"))));
        throw_unless(count($new) === 1, new Refused('copy_failed'));
        $made = ltrim("$above/{$new[0]['name']}", '/');
        if ($size !== null && $new[0]['size'] !== $size) {
            $this->remove($made);
            throw new Refused('copy_failed');
        }
        $this->move([['from' => $made, 'to' => $to]]);
    }

    /**
     * The node goes on by itself when nobody waits any longer, so an answer that does not come in time is no failure.
     *
     * @param  list<string>  $names
     * @return string|null the name the node gave the archive; null: it is still at work
     */
    public function pack(string $folder, array $names, int $seconds = 25): ?string
    {
        $name = $this->patient(fn (): string => (string) DaemonConnection::forNode($this->server->node)
            ->request('POST', "/api/servers/{$this->server->uuid}/files/compress", ['json' => ['root' => "/$folder", 'files' => $names], 'timeout' => $seconds])->json('name'));
        $this->fresh();

        return $name;
    }

    /** $archive is seen from the root of the server. False: the node is still at work. */
    public function unpack(string $archive, string $folder, int $seconds = 25): bool
    {
        $done = $this->patient(function () use ($archive, $folder, $seconds): string {
            DaemonConnection::forNode($this->server->node)->request('POST', "/api/servers/{$this->server->uuid}/files/decompress",
                ['json' => ['root' => "/$folder", 'file' => str_repeat('../', substr_count($folder, '/') + 1).$archive], 'timeout' => $seconds]);

            return 'done';
        });
        $this->fresh();

        return $done !== null;
    }

    private function patient(\Closure $ask): ?string
    {
        try {
            return $ask();
        } catch (DaemonConnectionException $problem) {
            for ($deep = $problem; $deep !== null; $deep = $deep->getPrevious()) {
                if (str_contains($deep->getMessage(), 'cURL error 28')) {
                    return null;
                }
            }
            throw $problem;
        }
    }

    /** An answer of the node that this did not work, not a node that is away. */
    public static function refused(\Throwable $problem): bool
    {
        return $problem instanceof DaemonConnectionException && ! self::full($problem) && ! in_array($problem->getStatusCode(), [502, 503, 504], true);
    }

    public function has(string $path): bool
    {
        return isset($this->in(self::above($path))[basename($path)]);
    }

    /**
     * Everything in a folder and below it, with sizes. Deep or endless trees are not walked.
     *
     * @return array<string, int> path below the folder => size
     */
    public function tree(string $folder, array $without = [], int $deep = 4): array
    {
        $all = [];
        foreach ($this->in($folder) as $name => $entry) {
            if (in_array((string) $name, $without, true)) {
                continue;
            }
            if (! $entry['folder']) {
                $all[(string) $name] = $entry['size'];
            } elseif ($deep > 0) {
                foreach ($this->tree("$folder/$name", [], $deep - 1) as $below => $size) {
                    $all["$name/$below"] = $size;
                }
            }
        }
        throw_if(count($all) > self::MOST_FILES, new Refused('too_many'));

        return $all;
    }

    /** Ask the node anew: something else than this may have changed the files. */
    public function fresh(): void
    {
        $this->known = ['' => true];
        $this->listed = [];
    }

    /** Wings answers 404 for what is not there, but 500 when already a folder above it is missing. */
    private function missing(DaemonConnectionException $problem, string $path): bool
    {
        if (in_array($problem->getStatusCode(), [400, 404], true)) {
            return true;
        }
        $path = trim($path, '/');
        $above = str_contains($path, '/') ? dirname($path) : '/';

        return $path !== '' && $problem->getStatusCode() === 500 && ! isset($this->in($above)[basename($path)]);
    }

    /** The disk of the server or of the node is full. */
    public static function full(\Throwable $problem): bool
    {
        for ($deep = $problem; $deep !== null; $deep = $deep->getPrevious()) {
            if (preg_match('/disk space|not enough space|no space left/i', $deep->getMessage()) === 1) {
                return true;
            }
        }

        return false;
    }

    public function write(string $path, string $content): void
    {
        $this->files->putContent('/'.$path, $content);
        $this->listed = [];
    }

    /** With every folder above it. */
    public function folder(string $path): void
    {
        $above = '';
        foreach (explode('/', $path) as $part) {
            if (! $this->there($above.$part)) {
                $this->files->createDirectory($part, '/'.$above);
                $this->listed = [];
                $this->known[$above.$part] = true;
            }
            $above .= "$part/";
        }
    }

    /** @param list<array{from: string, to: string}> $moves */
    public function move(array $moves): void
    {
        foreach (array_chunk($moves, 500) as $some) {
            $this->files->renameFiles('/', $some);
        }
        $this->known = ['' => true];
        $this->listed = [];
    }

    public function remove(string ...$paths): void
    {
        $this->files->deleteFiles('/', array_values($paths));
        $this->known = ['' => true];
        $this->listed = [];
    }
}
