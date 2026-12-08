-- Run in each school database before deploying Unicode manual comment support.
-- Only the comment text column is converted. Existing comments are retained.
SET @manual_comment_column_sql = (
    SELECT CONCAT(
        'ALTER TABLE `remark` MODIFY COLUMN `remark` ',
        IF(DATA_TYPE IN ('mediumtext', 'longtext'), UPPER(DATA_TYPE), 'TEXT'),
        ' CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci',
        IF(IS_NULLABLE = 'YES', ' NULL', ' NOT NULL')
    )
    FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE()
      AND TABLE_NAME = 'remark'
      AND COLUMN_NAME = 'remark'
      AND CHARACTER_SET_NAME <> 'utf8mb4'
);
SET @manual_comment_column_sql = COALESCE(@manual_comment_column_sql, 'DO 0');
PREPARE manual_comment_column_stmt FROM @manual_comment_column_sql;
EXECUTE manual_comment_column_stmt;
DEALLOCATE PREPARE manual_comment_column_stmt;

SELECT CHARACTER_SET_NAME AS manual_comment_character_set
FROM information_schema.COLUMNS
WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'remark' AND COLUMN_NAME = 'remark';
