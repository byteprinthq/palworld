<?php

// Files made for the tests: a settings line with every kind of value the game has, and saved files with a true header and nothing in them.
declare(strict_types=1);

function line(array $other = []): string
{
    $all = $other + ['Difficulty' => 'None', 'RandomizerType' => 'None', 'RandomizerSeed' => '""', 'DayTimeSpeedRate' => '1.000000', 'ExpRate' => '1.000000', 'PalCaptureRate' => '1.000000', 'PalSpawnNumRate' => '1.000000', 'CollectionDropRate' => '1.000000', 'EnemyDropItemRate' => '1.000000',
        'PalEggDefaultHatchingTime' => '1.000000', 'PlayerDamageRateDefense' => '1.000000', 'DeathPenalty' => 'Item', 'bHardcore' => 'False', 'bPalLost' => 'False', 'bIsPvP' => 'False', 'bEnablePlayerToPlayerDamage' => 'False', 'bEnableDefenseOtherGuildPlayer' => 'False',
        'PhysicsActiveDropItemMaxNum' => '-1', 'BaseCampWorkerMaxNum' => '15', 'BaseCampMaxNumInGuild' => '4', 'ServerPlayerMaxNum' => '32', 'ServerName' => '"Default Palworld Server"', 'ServerDescription' => '""', 'AdminPassword' => '""', 'ServerPassword' => '""', 'PublicPort' => '8211', 'PublicIP' => '""',
        'RCONEnabled' => 'False', 'RCONPort' => '25575', 'RESTAPIEnabled' => 'False', 'RESTAPIPort' => '8212', 'CrossplayPlatforms' => '(Steam,Xbox,PS5,Mac)', 'bIsUseBackupSaveData' => 'True', 'DenyTechnologyList' => '', 'LogFormatType' => 'Text', 'BanListURL' => '"https://api.palworldgame.com/api/banlist.txt"',
        // Nobody has heard of these three: they came with "a newer version".
        'NewThingRate' => '2.500000', 'NewSecretToken' => '"abc"', 'NewShape' => '(X=1,Y=(2,3))'];

    return implode(',', array_map(fn (string $name, string $value): string => "$name=$value", array_keys($all), $all));
}

function defaults(): string
{
    return "; This configuration file is a sample.\n[/Script/Pal.PalGameWorldSettings]\nOptionSettings=(".line().")\n";
}

function sav(string $body = 'x', int $missing = 0): string
{
    return pack('VV', strlen($body) * 2, strlen($body)).'PlM1'.substr($body, 0, strlen($body) - $missing);
}

/** A tar with files (name => text), folders come by themselves. */
function tar(array $files): string
{
    $out = '';
    foreach ($files as $name => $text) {
        $head = str_pad($name, 100, "\0")."0000644\0"."0001750\0"."0001750\0".sprintf('%011o', strlen($text))."\0".sprintf('%011o', time())."\0".'        0'.str_repeat("\0", 100)."ustar\00000".str_repeat("\0", 247);
        $sum = array_sum(array_map(ord(...), str_split($head)));
        $out .= substr_replace($head, sprintf('%06o', $sum)."\0 ", 148, 8).$text.str_repeat("\0", (512 - strlen($text) % 512) % 512);
    }

    return $out.str_repeat("\0", 1024);
}
