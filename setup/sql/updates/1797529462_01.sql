-- aowow - custom: Map.dbc gained `loadingScreenId` and MapDifficulty.dbc `raidDuration`, read by the zone page;
-- an already extracted copy lacks them (the `zones` step reads both back in)
DROP TABLE IF EXISTS `dbc_map`;
DROP TABLE IF EXISTS `dbc_mapdifficulty`;

-- new client data copies: bank / stable slot prices (npc page), chat channels, dungeon finder groups and
-- loading screens (zone page), random names (race page), mail stationery (item page), transport animations
-- (object page), loading screen tips (?gametips); the loading screen images themselves come from simpleimg
UPDATE `aowow_dbversion` SET
    `sql`   = CONCAT(IFNULL(`sql`, ''), ' zones bankbagslotprices stableslotprices chatchannels namegen transportanimation gametips loadingscreens stationery lfgdungeongroup'),
    `build` = CONCAT(IFNULL(`build`, ''), ' simpleimg')
;
