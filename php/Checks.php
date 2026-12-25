<?php

declare(strict_types=1);

namespace Palworld;

/** How the server is, said in sentences: a word for each, "checks.<word>" in every language. */
final class Checks
{
    /**
     * @param  array<string, mixed>|null  $look
     * @return list<array{word: string, level: string, about: array<string, string|int>, to: ?string}>
     */
    public static function find(Place $place, Sheet $sheet, string $state, ?array $look, ?string $installed): array
    {
        $all = [];
        $say = function (string $word, string $level, array $about = [], ?string $to = null) use (&$all): void {
            $all[] = ['word' => $word, 'level' => $level, 'about' => $about, 'to' => $to];
        };
        $server = $place->server;
        $files = $place->files;
        if ($sheet->empty()) {
            $say('never_started', 'note');

            return $all;
        }
        if ($sheet->trouble === 'missing' && $place->world() === null) {
            $say('never_started', 'note');
        }
        if ($sheet->trouble === 'cut' || $sheet->trouble === 'empty') {
            $say('settings_cut', 'bad', [], 'settings');
        }
        $world = $place->world();
        if ($world !== null && $files->has(Place::WORLDS."/$world")) {
            $worlds = new Worlds($place);
            if (in_array($worlds->whole(Place::WORLDS."/$world"), ['cut', 'foreign'], true)) {
                $say('world_cut', 'bad', [], 'worlds');
            }
            $files->has(Place::WORLDS."/$world/".Worlds::RULES) && $say('world_rules', 'bad', [], 'worlds');
        }
        if ($sheet->waiting) {
            $say('waiting', 'note', [], 'settings');
        }
        if (! Door::set($server)) {
            $say('not_connected', 'note', [], 'more');
        } elseif (! Door::ready($sheet)) {
            $say($sheet->plain('AdminPassword') === '' ? 'no_password' : 'rest_off', 'bad', [], 'more');
        }
        // The interface gives everybody with the password full power, unencrypted: its maker says not to open it.
        $ports = $server->allocations->pluck('port')->map(fn (mixed $port): int => (int) $port)->all();
        foreach (['RESTAPI' => 'rest_port', 'RCON' => 'rcon_port'] as $name => $word) {
            if ($sheet->raw($name.'Enabled') === 'True' && in_array((int) $sheet->raw($name.'Port'), $ports, true)) {
                $say($word, 'bad', ['port' => (int) $sheet->raw($name.'Port')], 'settings');
            }
        }
        if ($server->memory > 0 && $server->memory < 8192) {
            $say('memory_small', 'bad', ['has' => number_format($server->memory / 1024, 1)]);
        } elseif ($server->memory > 0 && $server->memory < 16_000) {
            $say('memory_tight', 'note', ['has' => number_format($server->memory / 1024, 1)]);
        }
        if ($look !== null && $look['fps'] !== null && $look['fps'] < 20 && ($look['uptime'] ?? 0) > 120) {
            $say('slow', 'bad', ['fps' => (int) round($look['fps'])], 'settings');
        }
        $fights = array_map(fn (string $id): bool => $sheet->raw($id) === 'True', ['bIsPvP', 'bEnablePlayerToPlayerDamage', 'bEnableDefenseOtherGuildPlayer']);
        if (in_array(true, $fights, true) && in_array(false, $fights, true)) {
            $say('pvp_half', 'note', [], 'settings');
        }
        if ($sheet->raw('bIsUseBackupSaveData') === 'False') {
            $say('no_backups', 'note', [], 'settings');
        }
        if ($sheet->plain('ServerPassword') === '' && $place->bound->given('publiclobby')) {
            $say('open_to_all', 'note', [], 'settings');
        }
        $newest = News::newest();
        if (News::newer($newest, $installed)) {
            $say('old', 'bad', ['version' => (string) $newest], 'version');
        }
        if ($place->bound->said('AUTO_UPDATE') === '0') {
            $say('no_updates', 'note', [], 'version');
        }

        return $all;
    }
}
