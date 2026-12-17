-- aowow - custom: [lightbox=screenshot url=...] opens a loading screen in the screenshot viewer (markup.js)
UPDATE `aowow_dbversion` SET `build` = CONCAT(IFNULL(`build`, ''), ' globaljs');
