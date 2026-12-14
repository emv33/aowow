-- aowow - custom: aowow_spell already holds casterAuraState, targetAuraState, casterAuraStateNot and
-- targetAuraStateNot, added by 1794616350_01 (upstream: adds them here after spellFocus)

DROP TABLE IF EXISTS `dbc_spell`;

UPDATE `aowow_dbversion` SET `sql` = CONCAT(IFNULL(`sql`, ''), ' spell');
