-- aowow - custom: the screenshot viewer can stretch an image to a set width:height ([lightbox=screenshot aspect=4:3])
UPDATE `aowow_dbversion` SET `build` = CONCAT(IFNULL(`build`, ''), ' globaljs');
