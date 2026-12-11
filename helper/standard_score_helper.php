<?php

require_once __DIR__ . '/promotion_helper.php';

final class Standard_score
{
    const COMPONENTS = array('ca1', 'ca2', 'ca3', 'ca4', 'ca5', 'ca6', 'ca7', 'ca8', 'ca9', 'ca10', 'exam');
    const ALL_UNENTERED = (1 << 11) - 1;

    public static function componentBit($component)
    {
        $index = array_search($component, self::COMPONENTS, true);
        return $index === false ? 0 : 1 << $index;
    }

    public static function isUnentered(array $row, $component)
    {
        return isset($row['unentered_components'], $row[$component])
            && (float) $row[$component] === 0.0
            && ((int) $row['unentered_components'] & self::componentBit($component)) !== 0;
    }

    public static function targetDescriptor($student_id, $class_id, $section_id, $subject_id, $session_id, $term, $descriptor)
    {
        return implode('|', array(
            (int) $student_id, (int) $class_id, (int) $section_id, (int) $subject_id, (int) $session_id, $term, $descriptor,
        ));
    }

    public static function hasUnenteredComponents(mysqli $link)
    {
        $result = $link->query("SHOW COLUMNS FROM score WHERE Field = 'unentered_components'");
        return $result && $result->num_rows !== 0;
    }

    /**
     * Run inside the caller's transaction. This is the same academic row lock
     * used when an online examination has to create the score row.
     */
    private static function lockRowTarget(mysqli $link, $student_id, $class_id, $section_id, $subject_id, $session_id, $term)
    {
        $descriptor = self::targetDescriptor($student_id, $class_id, $section_id, $subject_id, $session_id, $term, 'score:row');
        $hash = hash('sha256', $descriptor);
        $statement = $link->prepare(
            'INSERT INTO onlineexam_result_target_locks (target_hash, target_descriptor, created_at, updated_at)
             VALUES (?, ?, NOW(), NOW()) ON DUPLICATE KEY UPDATE updated_at = NOW()'
        );
        $statement->bind_param('ss', $hash, $descriptor);
        $statement->execute();
        $statement->close();
    }

    public static function ensureRow(mysqli $link, $student_id, $class_id, $section_id, $subject_id, $session_id, $term, $track_unentered)
    {
        $link->begin_transaction();
        try {
            if ($track_unentered) {
                self::lockRowTarget($link, $student_id, $class_id, $section_id, $subject_id, $session_id, $term);
            }
            $columns = $track_unentered ? ', unentered_components' : '';
            $values = $track_unentered ? ', ' . self::ALL_UNENTERED : '';
            $statement = $link->prepare(
                'INSERT INTO score (StudentID, ClassID, SectionID, SubjectID, Session, Term' . $columns . ')
                 SELECT ?, ?, ?, ?, ?, ?' . $values . ' WHERE NOT EXISTS (
                     SELECT 1 FROM score
                     WHERE StudentID = ? AND ClassID = ? AND SectionID = ? AND SubjectID = ? AND Session = ? AND Term = ?
                 )'
            );
            $statement->bind_param(
                'iiiissiiiiss', $student_id, $class_id, $section_id, $subject_id, $session_id, $term,
                $student_id, $class_id, $section_id, $subject_id, $session_id, $term
            );
            $statement->execute();
            $statement->close();
            $link->commit();
        } catch (Throwable $error) {
            $link->rollback();
            throw $error;
        }
    }

    /** Update one edited component using the current stored values for the total. */
    public static function saveComponent(mysqli $link, $id, $session, $term, $component, $value)
    {
        $bit = self::componentBit($component);
        $cleared = $value === '';
        if ($bit === 0 || (!$cleared && (!is_numeric($value) || (float) $value < 0 || (float) $value > 100))) {
            return array('status' => 422, 'message' => 'Enter a score between 0 and 100, or clear the field.');
        }
        $score = $cleared ? 0.0 : (float) $value;
        $track_unentered = self::hasUnenteredComponents($link);

        $link->begin_transaction();
        try {
            $read = $link->prepare('SELECT * FROM score WHERE ID = ? AND Session = ? AND Term = ? AND SubjectID > 0 FOR UPDATE');
            $read->bind_param('iss', $id, $session, $term);
            $read->execute();
            $row = $read->get_result()->fetch_assoc();
            $read->close();
            if (!$row) {
                $link->rollback();
                return array('status' => 404, 'message' => 'The score row was not found. Reload the student list.');
            }

            $assigned = result_assigned_subject_condition($row['ClassID'], $row['SectionID'], $session, (string) (int) $row['SubjectID']);
            if ($link->query("SELECT 1 WHERE $assigned")->num_rows === 0) {
                $link->rollback();
                return array('status' => 422, 'message' => 'This subject is no longer assigned. Reload the subject list.');
            }

            $row[$component] = $score;
            $total = round(array_sum(array_intersect_key($row, array_flip(self::COMPONENTS))), 2);
            if ($total > 100) {
                $link->rollback();
                return array('status' => 422, 'message' => 'The total score cannot be greater than 100.');
            }

            $mask = $row['unentered_components'] ?? null;
            if ($track_unentered && ($cleared || $mask !== null)) {
                $mask = $cleared ? (int) $mask | $bit : (int) $mask & ~$bit;
                $update = $link->prepare('UPDATE score SET `' . $component . '` = ?, unentered_components = ? WHERE ID = ?');
                $update->bind_param('dii', $score, $mask, $id);
                $row['unentered_components'] = $mask;
            } else {
                $update = $link->prepare('UPDATE score SET `' . $component . '` = ? WHERE ID = ?');
                $update->bind_param('di', $score, $id);
            }
            $update->execute();
            $update->close();
            $link->commit();

            $scores = array();
            foreach (self::COMPONENTS as $key) {
                $scores[$key] = self::isUnentered($row, $key) ? null : (float) $row[$key];
            }
            return array('status' => 200, 'scores' => $scores, 'total' => $total);
        } catch (Throwable $error) {
            $link->rollback();
            throw $error;
        }
    }
}
