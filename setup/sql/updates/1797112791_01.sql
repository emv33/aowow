ALTER TABLE `aowow_shapeshiftforms`
    ADD COLUMN `bonusActionBar` tinyint(3) unsigned NOT NULL DEFAULT 0 AFTER `comment`,
    ADD COLUMN `combatRoundTime` smallint(5) unsigned NOT NULL DEFAULT 0 AFTER `bonusActionBar`,
    ADD COLUMN `name_loc0` varchar(64) DEFAULT NULL AFTER `combatRoundTime`,
    ADD COLUMN `name_loc2` varchar(64) DEFAULT NULL AFTER `name_loc0`,
    ADD COLUMN `name_loc3` varchar(64) DEFAULT NULL AFTER `name_loc2`,
    ADD COLUMN `name_loc4` varchar(64) DEFAULT NULL AFTER `name_loc3`,
    ADD COLUMN `name_loc6` varchar(64) DEFAULT NULL AFTER `name_loc4`,
    ADD COLUMN `name_loc8` varchar(64) DEFAULT NULL AFTER `name_loc6`;

-- bonusActionBar and combatRoundTime are now read from the dbc; an already extracted copy lacks them
DROP TABLE IF EXISTS `dbc_spellshapeshiftform`;

UPDATE `aowow_dbversion` SET `sql` = CONCAT(IFNULL(`sql`, ''), ' shapeshiftforms');
