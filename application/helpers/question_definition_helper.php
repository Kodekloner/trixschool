<?php

defined('BASEPATH') or exit('No direct script access allowed');

function question_definition_types()
{
    return array(
        'singlechoice'    => 'MCQ / Single choice',
        'multichoice'     => 'Multiple choice',
        'true_false'      => 'True / False',
        'short_answer'    => 'Short answer',
        'numeric'         => 'Numeric (with tolerance)',
        'matching'        => 'Matching',
        'ordering'        => 'Ordering',
        'grouped_passage' => 'Grouped passage question',
        'long_answer'     => 'Theory / Long answer',
    );
}

function question_definition_passage_types()
{
    return array_diff_key(question_definition_types(), array_flip(array('matching', 'ordering', 'grouped_passage')));
}

function question_definition_parse(array $input)
{
    $value = function ($field) use ($input) {
        return isset($input[$field]) && is_scalar($input[$field]) ? (string) $input[$field] : '';
    };
    $authoring_type = strtolower(trim($value('authored_question_type')));
    $allowed_types = array_keys(question_definition_types());
    $errors = array();
    if (!in_array($authoring_type, $allowed_types, true)) {
        $errors[] = 'Select a supported question type.';
    }

    $question_type = $authoring_type;
    $passage = null;
    if ($authoring_type === 'grouped_passage') {
        $question_type = strtolower(trim((string) $value('passage_response_type')));
        $passage_response_types = array_keys(question_definition_passage_types());
        if (!in_array($question_type, $passage_response_types, true)) {
            $errors[] = 'Select a valid response type for the passage question.';
        }
        $group_key = strtolower(trim((string) $value('passage_group_key')));
        $passage_title = trim(strip_tags((string) $value('passage_title')));
        $passage_text = question_definition_sanitize($value('passage_text'));
        if (!preg_match('/^[a-z0-9][a-z0-9_-]{0,63}$/', $group_key)) {
            $errors[] = 'Passage group must contain only letters, numbers, hyphens, or underscores and be no longer than 64 characters.';
        }
        if ($passage_title === '' || trim(strip_tags($passage_text)) === '') {
            $errors[] = 'A grouped passage needs both a title and passage text.';
        }
        $passage = array(
            'group_key' => $group_key,
            'title' => mb_substr($passage_title, 0, 191),
            'text' => $passage_text,
        );
    }
    $options = array();
    $correct = null;
    $schema = array('version' => 1, 'input' => $question_type);
    $option_types = array('singlechoice', 'multichoice');
    if (in_array($question_type, $option_types, true)) {
        $option_lines = question_definition_lines($value('answer_options'), 20, false);
        if (count($option_lines) < 2) {
            $errors[] = 'Choice questions require at least two options, one option per line.';
        }
        $seen_options = array();
        foreach ($option_lines as $index => $label) {
            $normalized_label = mb_strtolower($label);
            if (isset($seen_options[$normalized_label])) {
                $errors[] = 'Choice option labels must be unique.';
                break;
            }
            $seen_options[$normalized_label] = true;
            $options['opt_' . ($index + 1)] = mb_substr($label, 0, 1000);
        }
        $correct_tokens = preg_split('/[\s,]+/', trim((string) $value('correct_choice')), -1, PREG_SPLIT_NO_EMPTY);
        $correct_choices = array();
        foreach ($correct_tokens as $token) {
            $choice_index = question_definition_choice_index($token);
            if ($choice_index < 1 || $choice_index > count($option_lines)) {
                $errors[] = 'Correct choices must refer to an existing option number.';
                continue;
            }
            $correct_choices[] = 'opt_' . $choice_index;
        }
        $correct_choices = array_values(array_unique($correct_choices));
        if ($question_type === 'singlechoice') {
            if (count($correct_choices) !== 1) {
                $errors[] = 'Single-choice questions require exactly one correct option.';
            }
            $correct = isset($correct_choices[0]) ? $correct_choices[0] : null;
            $schema['selection_limit'] = 1;
        } else {
            if (empty($correct_choices)) {
                $errors[] = 'Multiple-choice questions require at least one correct option.';
            }
            $correct = $correct_choices;
            $schema['selection_limit'] = count($correct_choices);
        }
    } elseif ($question_type === 'true_false') {
        $correct = strtolower(trim((string) $value('true_false_answer')));
        if (!in_array($correct, array('true', 'false'), true)) {
            $errors[] = 'Choose True or False as the correct answer.';
        }
        $options = array('true' => 'True', 'false' => 'False');
    } elseif ($question_type === 'short_answer') {
        $correct = question_definition_lines($value('accepted_answers'), 30);
        if (empty($correct)) {
            $errors[] = 'Provide at least one accepted short answer.';
        }
        $schema['case_sensitive'] = false;
        $schema['accepted_answer_count'] = count($correct);
    } elseif ($question_type === 'numeric') {
        $numeric_value = trim((string) $value('numeric_answer'));
        $numeric_tolerance = trim((string) $value('numeric_tolerance'));
        if (!is_numeric($numeric_value)) {
            $errors[] = 'The numeric answer must be a number.';
        }
        if ($numeric_tolerance === '' || !is_numeric($numeric_tolerance) || (float) $numeric_tolerance < 0) {
            $errors[] = 'Numeric tolerance must be zero or a positive number.';
        }
        $correct = array('value' => (float) $numeric_value, 'tolerance' => max(0, (float) $numeric_tolerance));
        $schema['tolerance'] = $correct['tolerance'];
    } elseif ($question_type === 'matching') {
        $matching_lines = question_definition_lines($value('matching_pairs'), 40, false);
        $left = array();
        $right = array();
        $left_lookup = array();
        $right_lookup = array();
        $correct = array();
        foreach ($matching_lines as $line_number => $line) {
            $parts = preg_split('/\s*(?:=>|->|\|)\s*/u', $line, 2);
            if (count($parts) !== 2 || trim($parts[0]) === '' || trim($parts[1]) === '') {
                $errors[] = 'Matching pair ' . ($line_number + 1) . ' must use “Left => Right”.';
                continue;
            }
            $left_label = mb_substr(trim(strip_tags($parts[0])), 0, 1000);
            $right_label = mb_substr(trim(strip_tags($parts[1])), 0, 1000);
            $left_key = mb_strtolower($left_label);
            if (isset($left_lookup[$left_key])) {
                $errors[] = 'Each left-hand matching item must be unique.';
                continue;
            }
            $left_lookup[$left_key] = true;
            $left_id = 'left_' . (count($left) + 1);
            $right_key = mb_strtolower($right_label);
            if (!isset($right_lookup[$right_key])) {
                $right_id = 'right_' . (count($right) + 1);
                $right_lookup[$right_key] = $right_id;
                $right[] = array('id' => $right_id, 'label' => $right_label);
            }
            $left[] = array('id' => $left_id, 'label' => $left_label);
            $correct[$left_id] = $right_lookup[$right_key];
        }
        if (count($left) < 2) {
            $errors[] = 'Matching questions require at least two valid pairs.';
        }
        $options = array('matching_left' => $left, 'matching_right' => $right);
        $schema['pair_count'] = count($left);
    } elseif ($question_type === 'ordering') {
        $items = question_definition_lines($value('ordering_items'), 40);
        if (count($items) < 2) {
            $errors[] = 'Ordering questions require at least two items in the correct order.';
        }
        $options['dynamic'] = array();
        $correct = array();
        foreach ($items as $index => $item) {
            $item_id = 'item_' . ($index + 1);
            $options['dynamic'][] = array('id' => $item_id, 'option' => mb_substr($item, 0, 1000));
            $correct[] = $item_id;
        }
        $schema['item_count'] = count($items);
    } else {
        $manual_types = array('long_answer');
        if (!in_array($question_type, $manual_types, true)) {
            $errors[] = 'The selected response type is not supported.';
        }
        if ($question_type === 'long_answer') {
            $errors = array_merge($errors, question_definition_set_marking(
                $schema, $correct, $value('long_answer_marking_mode') ?: 'manual',
                isset($input['long_accepted_answers']) ? $input['long_accepted_answers'] : null,
                $value('marking_scheme')
            ));
        }
    }

    $marking_scheme = $question_type === 'long_answer' && question_definition_marking_mode($schema) === 'automatic'
        ? '' : trim(strip_tags($value('marking_scheme')));
    if (mb_strlen($marking_scheme) > 30000) {
        $errors[] = 'The marking scheme is too long.';
    }


    return array(
        'errors' => $errors,
        'definition' => array(
            'version' => 1,
            'presentation_type' => $authoring_type,
            'question_type' => $question_type,
            'options' => $options,
            'correct_answer' => $correct,
            'response_schema' => $schema,
            'passage' => $passage,
            'marking_scheme' => $marking_scheme,
        ),
    );
}

function question_definition_set_marking(array &$schema, &$correct, $mode, $answers, $rubric)
{
    if (!in_array($mode, array('automatic', 'manual'), true)) {
        return array('Select a valid Long answer marking mode.');
    }
    $schema['marking_mode'] = $mode;
    $schema['manual_marking'] = $mode === 'manual';
    $correct = null;
    if ($mode === 'manual') {
        return trim(strip_tags((string) $rubric)) === ''
            ? array('Manual questions require a marking scheme or rubric.')
            : array();
    }

    $accepted = array();
    foreach ((array) $answers as $answer) {
        if (!is_string($answer) || mb_strlen($answer) > 100000) {
            return array('Each accepted answer must be text and cannot exceed 100,000 characters.');
        }
        $answer = trim(str_replace(array("\r\n", "\r"), "\n", $answer));
        if ($answer !== '') {
            $accepted[] = $answer;
        }
    }
    $correct = array_values(array_unique($accepted));
    if (empty($correct) || count($correct) > 30) {
        return array('Automatic Long answers require between one and 30 accepted answers.');
    }
    return array();
}

function question_definition_marking_mode(array $schema)
{
    return isset($schema['marking_mode']) && $schema['marking_mode'] === 'automatic' ? 'automatic' : 'manual';
}

function question_definition_passages_match(array $left, array $right)
{
    return trim((string) $left['title']) === trim((string) $right['title'])
        && trim((string) $left['text']) === trim((string) $right['text']);
}

function question_definition_passage_title(array $definition)
{
    return isset($definition['presentation_type'], $definition['passage']['title'])
        && $definition['presentation_type'] === 'grouped_passage' ? $definition['passage']['title'] : '';
}

function question_definition_group_filter($column)
{
    return question_definition_json_field($column, '$.presentation_type') . " = 'grouped_passage'";
}

function question_definition_decode($json)
{
    $definition = json_decode((string) $json, true);
    return is_array($definition) ? $definition : array();
}

function question_definition_json_field($column, $path)
{
    return "JSON_UNQUOTE(JSON_EXTRACT(CASE WHEN JSON_VALID(" . $column . ") THEN " . $column . " ELSE NULL END, '" . $path . "'))";
}

function question_definition_legacy_columns(array $definition)
{
    $type = $definition['question_type'];
    $choices = in_array($type, array('singlechoice', 'multichoice'), true)
        ? array_values($definition['options']) : array();
    $columns = array('question_type' => $type);
    foreach (array('a', 'b', 'c', 'd', 'e') as $index => $letter) {
        $columns['opt_' . $letter] = isset($choices[$index]) ? $choices[$index] : '';
    }
    $correct = $definition['correct_answer'];
    $columns['correct'] = in_array($type, array('singlechoice', 'multichoice', 'true_false'), true)
        ? (is_array($correct) ? json_encode($correct) : (string) $correct) : '';
    return $columns;
}

function question_definition_sanitize($value)
{
    $value = get_instance()->security->xss_clean((string) $value);
    return trim(strip_tags($value, '<p><br><strong><b><em><i><u><ol><ul><li><sub><sup>'));
}

function question_definition_lines($value, $limit, $unique = true)
{
    $lines = preg_split('/\r\n|\r|\n/', (string) $value);
    $result = array();
    $seen = array();
    foreach ($lines as $line) {
        $line = trim(strip_tags(get_instance()->security->xss_clean($line)));
        if ($line === '') {
            continue;
        }
        $line = mb_substr($line, 0, 2000);
        $key = mb_strtolower($line);
        if ($unique && isset($seen[$key])) {
            continue;
        }
        $seen[$key] = true;
        $result[] = $line;
        if (count($result) >= (int) $limit) {
            break;
        }
    }
    return $result;
}

function question_definition_choice_index($token)
{
    $token = strtolower(trim((string) $token));
    if (preg_match('/^opt_(\d+)$/', $token, $match) || preg_match('/^(\d+)$/', $token, $match)) {
        return (int) $match[1];
    }
    if (preg_match('/^[a-z]$/', $token)) {
        return ord($token) - ord('a') + 1;
    }
    return 0;
}
