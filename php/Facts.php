<?php

declare(strict_types=1);

namespace Palworld;

/**
 * What is known about the settings beyond what the game says itself: where they stand in the form, limits the maker names, ready sets.
 * Which settings there are, and of what kind, is never decided here but by the game's own DefaultPalWorldSettings.ini, so new ones appear by themselves.
 * Source: docs.palworldgame.com, Settings and Operations (read for 1.1.0).
 */
final class Facts
{
    public const string DOCS = 'https://docs.palworldgame.com/settings-and-operation/configuration';

    /** group => settings the maker explains; each has words in every language. */
    public const array GROUPS = [
        'server' => ['ServerName', 'ServerDescription', 'ServerPassword', 'AdminPassword', 'ServerPlayerMaxNum', 'CrossplayPlatforms', 'bAllowClientMod', 'bIsShowJoinLeftMessage', 'bShowPlayerList', 'ChatPostLimitPerMinute',
            'bEnableVoiceChat', 'VoiceChatMaxVolumeDistance', 'VoiceChatZeroVolumeDistance', 'bIsUseBackupSaveData'],
        'progress' => ['ExpRate', 'PalCaptureRate', 'PalSpawnNumRate', 'PalEggDefaultHatchingTime', 'CollectionDropRate', 'CollectionObjectHpRate', 'CollectionObjectRespawnSpeedRate', 'EnemyDropItemRate', 'MonsterFarmActionSpeedRate',
            'FishingDifficultyRate', 'SupplyDropSpan', 'DayTimeSpeedRate', 'NightTimeSpeedRate', 'ItemWeightRate', 'ItemCorruptionMultiplier', 'EquipmentDurabilityDamageRate', 'DenyTechnologyList',
            'bAllowEnhanceStat_Health', 'bAllowEnhanceStat_Attack', 'bAllowEnhanceStat_Stamina', 'bAllowEnhanceStat_Weight', 'bAllowEnhanceStat_WorkSpeed'],
        'fight' => ['PlayerDamageRateAttack', 'PlayerDamageRateDefense', 'PlayerStomachDecreaceRate', 'PlayerStaminaDecreaceRate', 'PlayerAutoHPRegeneRate', 'PlayerAutoHpRegeneRateInSleep',
            'PalDamageRateAttack', 'PalDamageRateDefense', 'PalStomachDecreaceRate', 'PalStaminaDecreaceRate', 'PalAutoHPRegeneRate', 'PalAutoHpRegeneRateInSleep'],
        'death' => ['DeathPenalty', 'bPalLost', 'bHardcore', 'bCharacterRecreateInHardcore', 'BlockRespawnTime', 'RespawnPenaltyTimeScale', 'RespawnPenaltyDurationThreshold', 'bExistPlayerAfterLogout'],
        'world' => ['RandomizerType', 'RandomizerSeed', 'bIsRandomizerPalLevelRandom', 'bEnableInvaderEnemy', 'bAllowEnemyCampSpawnNearBaseCamp', 'bEnableFastTravel', 'bEnableFastTravelOnlyBaseCamp', 'bIsStartLocationSelectByMap',
            'bAllowGlobalPalboxExport', 'bAllowGlobalPalboxImport', 'PhysicsActiveDropItemMaxNum'],
        'bases' => ['BaseCampMaxNum', 'BaseCampMaxNumInGuild', 'BaseCampWorkerMaxNum', 'MaxBuildingLimitNum', 'BuildObjectDamageRate', 'BuildObjectDeteriorationDamageRate', 'bBuildAreaLimit', 'bInvisibleOtherGuildBaseCampAreaFX',
            'bEnableBuildingPlayerUIdDisplay', 'GuildPlayerMaxNum', 'GuildRejoinCooldownMinutes', 'bAutoResetGuildNoOnlinePlayers', 'AutoResetGuildTimeNoOnlinePlayers'],
        'pvp' => ['bIsPvP', 'bEnablePlayerToPlayerDamage', 'bEnableDefenseOtherGuildPlayer', 'bCanPickupOtherGuildDeathPenaltyDrop', 'bEnableAimAssistPad', 'bAdditionalDropItemWhenPlayerKillingInPvPMode',
            'AdditionalDropItemWhenPlayerKillingInPvPMode', 'AdditionalDropItemNumWhenPlayerKillingInPvPMode', 'bDisplayPvPItemNumOnWorldMap_BaseCamp', 'bDisplayPvPItemNumOnWorldMap_Player'],
        'technical' => ['PublicPort', 'PublicIP', 'RCONEnabled', 'RCONPort', 'RESTAPIEnabled', 'RESTAPIPort', 'LogFormatType', 'ServerReplicatePawnCullDistance', 'ItemContainerForceMarkDirtyInterval'],
        // The game has them, but its maker says nothing about them. They are shown with their own name.
        'silent' => ['Difficulty', 'BuildObjectHpRate', 'WorkSpeedRate', 'AutoSaveSpan', 'bEnableFriendlyFire', 'bActiveUNKO', 'bEnableAimAssistKeyboard', 'DropItemMaxNum', 'DropItemMaxNum_UNKO', 'DropItemAliveMaxHours', 'bIsMultiplay',
            'bEnableNonLoginPenalty', 'CoopPlayerMaxNum', 'Region', 'bUseAuth', 'BanListURL', 'EnablePredatorBossPal', 'MaxBuildingLimitNumPerPlayer', 'PlayerDataPalStorageUpdateCheckTickInterval', 'AutoTransferMasterCheckIntervalSeconds',
            'AutoTransferMasterThresholdDays', 'MaxGuildsPerFrame', 'BuildingNameDisplayCacheTTLSeconds', 'MaxProductionReservationNum'],
    ];

    /** Limits the maker names, and ones without which a value makes no sense. Everything else is at least 0. */
    public const array LIMITS = ['ServerPlayerMaxNum' => [1, 32], 'BaseCampMaxNumInGuild' => [1, 10], 'BaseCampWorkerMaxNum' => [1, 50], 'FishingDifficultyRate' => [0.1, 1], 'ServerReplicatePawnCullDistance' => [5000, 15000],
        'PublicPort' => [1, 65535], 'RCONPort' => [1, 65535], 'RESTAPIPort' => [1, 65535], 'GuildPlayerMaxNum' => [1, null], 'PhysicsActiveDropItemMaxNum' => [-1, null],
        'DayTimeSpeedRate' => [0.1, null], 'NightTimeSpeedRate' => [0.1, null]];

    public const array CHOICES = ['DeathPenalty' => ['None', 'Item', 'ItemAndEquipment', 'All'], 'RandomizerType' => ['None', 'Region', 'All'], 'LogFormatType' => ['Text', 'Json']];

    /** More of these is more work for the machine. */
    public const array HEAVY = ['BaseCampMaxNum', 'BaseCampMaxNumInGuild', 'BaseCampWorkerMaxNum', 'PalSpawnNumRate', 'MaxBuildingLimitNum'];

    /** Which of them make up "the rules of the game": what "Normal" puts back to the game's own values. */
    public const array RULES = ['progress', 'fight', 'death', 'world', 'bases', 'pvp'];

    /** Our own proposals; "normal" is worked out from the game's own file. "pvp" is what the maker recommends for it. */
    public const array PRESETS = [
        'relaxed' => ['ExpRate' => '2', 'PalCaptureRate' => '1.5', 'CollectionDropRate' => '2', 'EnemyDropItemRate' => '1.5', 'PalEggDefaultHatchingTime' => '0.5', 'PlayerDamageRateDefense' => '0.7', 'PlayerStomachDecreaceRate' => '0.7',
            'PalStomachDecreaceRate' => '0.7', 'DeathPenalty' => 'None', 'bHardcore' => 'False', 'bPalLost' => 'False', 'bIsPvP' => 'False', 'BuildObjectDeteriorationDamageRate' => '0'],
        'hard' => ['ExpRate' => '0.7', 'PalCaptureRate' => '0.7', 'CollectionDropRate' => '0.7', 'EnemyDropItemRate' => '0.7', 'PalEggDefaultHatchingTime' => '3', 'PlayerDamageRateDefense' => '2', 'PalDamageRateDefense' => '1.3',
            'PlayerStomachDecreaceRate' => '1.3', 'PlayerStaminaDecreaceRate' => '1.3', 'EquipmentDurabilityDamageRate' => '1.5', 'DeathPenalty' => 'All'],
        'light' => ['PalSpawnNumRate' => '0.7', 'BaseCampWorkerMaxNum' => '10', 'BaseCampMaxNumInGuild' => '2', 'MaxBuildingLimitNum' => '1000', 'PhysicsActiveDropItemMaxNum' => '100', 'ServerReplicatePawnCullDistance' => '8000'],
        'pvp' => ['bIsPvP' => 'True', 'bEnablePlayerToPlayerDamage' => 'True', 'bEnableDefenseOtherGuildPlayer' => 'True', 'bAllowEnhanceStat_Health' => 'False', 'bAllowEnhanceStat_Attack' => 'False', 'bEnableFastTravelOnlyBaseCamp' => 'True',
            'bExistPlayerAfterLogout' => 'True', 'bIsStartLocationSelectByMap' => 'True', 'DeathPenalty' => 'All', 'bCanPickupOtherGuildDeathPenaltyDrop' => 'True', 'bBuildAreaLimit' => 'True', 'GuildPlayerMaxNum' => '4',
            'BaseCampMaxNumInGuild' => '2', 'MaxBuildingLimitNum' => '1000', 'GuildRejoinCooldownMinutes' => '60'],
    ];

    /** What an event of some days may change: rates that do no harm when they go back. */
    public const array EVENT = ['ExpRate', 'PalCaptureRate', 'CollectionDropRate', 'EnemyDropItemRate', 'MonsterFarmActionSpeedRate', 'WorkSpeedRate', 'PalEggDefaultHatchingTime', 'PalSpawnNumRate', 'ItemWeightRate'];

    /** The names the usual egg's helper takes from variables and writes into the file at every start (Palworld-Config-Parser-Tool, 1.0.24). */
    public const array VARIABLES = ['bEnablePlayerToPlayerDamage' => 'ENABLE_PLAYER_TO_PLAYER_DAMAGE', 'bEnableInvaderEnemy' => 'ENABLE_ENEMY', 'PlayerAutoHPRegeneRate' => 'PLAYER_AUTO_HP_REGENE_RATE', 'PalAutoHPRegeneRate' => 'PAL_AUTO_HP_REGENE_RATE',
        'ServerPlayerMaxNum' => 'MAX_PLAYERS', 'PublicPort' => 'SERVER_PORT', 'RCONPort' => 'RCON_PORT', 'RCONEnabled' => 'RCON_ENABLE', 'BanListURL' => 'BAN_LIST_URL', 'Region' => 'SERVER_REGION', 'RESTAPIEnabled' => 'REST_API_ENABLED',
        'RESTAPIPort' => 'REST_API_PORT', 'ChatPostLimitPerMinute' => 'CHAT_POST_LIMIT', 'bInvisibleOtherGuildBaseCampAreaFX' => 'INVISIBLE_OTHER_GUILD_BASE', 'DropItemMaxNum_UNKO' => 'DROP_ITEM_MAX_NUM_UNKO', 'PublicIP' => 'PUBLIC_IP'];

    /** Settings the same helper knows under a name that follows from their own, "ExpRate" as EXP_RATE. */
    public static function variable(string $setting): string
    {
        return self::VARIABLES[$setting] ?? strtoupper((string) preg_replace(['/^b(?=[A-Z])/', '/([a-z0-9])([A-Z])/', '/([A-Z]+)([A-Z][a-z])/'], ['', '$1_$2', '$1_$2'], $setting));
    }

    /** The options of the program that say the same as a setting and are stronger than the file. */
    public const array OPTIONS = ['port' => null, 'players' => 'ServerPlayerMaxNum', 'servername' => 'ServerName', 'serverpassword' => 'ServerPassword', 'adminpassword' => 'AdminPassword', 'publicport' => 'PublicPort', 'publicip' => 'PublicIP', 'logformat' => 'LogFormatType'];

    public static function group(string $setting): string
    {
        return array_find_key(self::GROUPS, fn (array $names): bool => in_array($setting, $names, true)) ?? 'new';
    }

    /** A setting that must never reach the browser, also one that comes with a later version. */
    public static function secret(string $setting): bool
    {
        return preg_match('/password|secret|token/i', $setting) === 1;
    }
}
