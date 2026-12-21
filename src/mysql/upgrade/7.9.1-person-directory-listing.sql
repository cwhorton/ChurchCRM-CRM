-- The member's directory choice (#10869): left out of every church directory, or listed with
-- the address, phones, emails, birthday or wedding date hidden. 0 keeps everyone listed with
-- everything shown.
SET @_sql = IF(
    (SELECT COUNT(*) FROM information_schema.COLUMNS
     WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='person_per' AND COLUMN_NAME='per_DirectoryOptOut')=0,
    'ALTER TABLE `person_per` ADD COLUMN `per_DirectoryOptOut` tinyint(1) unsigned NOT NULL default ''0'', ADD COLUMN `per_DirectoryHideAddress` tinyint(1) unsigned NOT NULL default ''0'', ADD COLUMN `per_DirectoryHidePhone` tinyint(1) unsigned NOT NULL default ''0'', ADD COLUMN `per_DirectoryHideEmail` tinyint(1) unsigned NOT NULL default ''0'', ADD COLUMN `per_DirectoryHideBirthday` tinyint(1) unsigned NOT NULL default ''0'', ADD COLUMN `per_DirectoryHideWedding` tinyint(1) unsigned NOT NULL default ''0''',
    'DO 0'
);
PREPARE _s FROM @_sql;
EXECUTE _s;
DEALLOCATE PREPARE _s;
