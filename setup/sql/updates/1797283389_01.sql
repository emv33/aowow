INSERT IGNORE INTO `aowow_config` (`key`, `value`, `default`, `cat`, `flags`, `comment`) VALUES
    ('acc_disabled', 0, 0, 3, 132, 'disable accounts entirely: no signing in or registering, nobody is logged in, and everything that needs an account (comments, screenshots, videos, votes, favorites, guides, ...) is hidden; turn it back off with php aowow --configure');

UPDATE `aowow_dbversion` SET
    `build` = CONCAT(IFNULL(`build`, ''), ' globaljs')
;
