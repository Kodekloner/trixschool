-- Optional cleanup for an existing school database after deploying the staff role fix.
-- Preserves staff profiles, distinct role memberships, teacher assignments, and results.
START TRANSACTION;

DELETE membership
FROM `staff_roles` membership
LEFT JOIN `staff` profile ON profile.id = membership.staff_id
WHERE membership.staff_id IS NOT NULL AND profile.id IS NULL;

-- Keep the original membership ID and any active flag from redundant copies.
UPDATE `staff_roles` membership
INNER JOIN (
    SELECT MIN(id) AS id, MAX(is_active) AS is_active
    FROM `staff_roles`
    WHERE staff_id IS NOT NULL AND role_id IS NOT NULL
    GROUP BY staff_id, role_id
    HAVING COUNT(*) > 1
) duplicates ON duplicates.id = membership.id
SET membership.is_active = duplicates.is_active
WHERE NOT (membership.is_active <=> duplicates.is_active);

DELETE duplicate_membership
FROM `staff_roles` duplicate_membership
INNER JOIN `staff_roles` original
    ON original.staff_id = duplicate_membership.staff_id
   AND original.role_id = duplicate_membership.role_id
   AND original.id < duplicate_membership.id;

COMMIT;

SET @staff_role_index_sql = IF(
    EXISTS (
        SELECT 1 FROM information_schema.STATISTICS
        WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'staff_roles' AND NON_UNIQUE = 0
        GROUP BY INDEX_NAME
        HAVING COUNT(*) = 2 AND SUM(COLUMN_NAME IN ('staff_id', 'role_id')) = 2
    ),
    'DO 0',
    'ALTER TABLE `staff_roles` ADD UNIQUE KEY `uq_staff_role_membership` (`staff_id`, `role_id`)'
);
PREPARE staff_role_index_stmt FROM @staff_role_index_sql;
EXECUTE staff_role_index_stmt;
DEALLOCATE PREPARE staff_role_index_stmt;
