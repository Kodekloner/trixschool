<?php

define('BASEPATH', __DIR__);

class CI_Model
{
}

function get_instance()
{
    return (object) array('security' => new class {
        public function xss_clean($text) { return $text; }
    });
}

require_once __DIR__ . '/../application/helpers/question_definition_helper.php';
require_once __DIR__ . '/../application/models/Onlineexamattempt_model.php';

class TestableOnlineexamAttemptModel extends Onlineexamattempt_model
{
    public function equalResponse($response, $correct, $type)
    {
        return $this->responsesEqual($response, $correct, $type);
    }

    public function mark($question, $response)
    {
        $response = $this->normalizeResponse($response, $question->question_type);
        return $this->autoMark($question, $response, $this->isAnswered($response));
    }

}

function response_assert($condition, $message)
{
    if (!$condition) {
        fwrite(STDERR, $message . PHP_EOL);
        exit(1);
    }
}

$model = new TestableOnlineexamAttemptModel();

response_assert($model->equalResponse(
    array('left_1' => 'right_2', 'left_2' => 'right_1'),
    array('left_2' => 'right_1', 'left_1' => 'right_2'),
    'matching'
), 'Matching maps should compare by their stable left/right identifiers.');
response_assert(!$model->equalResponse(
    array('left_1' => 'right_1', 'left_2' => 'right_2'),
    array('left_1' => 'right_2', 'left_2' => 'right_1'),
    'matching'
), 'An incorrect matching map must not pass.');

response_assert($model->equalResponse(array('item_2', 'item_1'), array('item_2', 'item_1'), 'ordering'), 'Ordering must preserve position.');
response_assert(!$model->equalResponse(array('item_1', 'item_2'), array('item_2', 'item_1'), 'ordering'), 'A different order must fail.');

response_assert($model->equalResponse('12.59', array('value' => 12.5, 'tolerance' => 0.1), 'numeric'), 'A numeric response inside tolerance should pass.');
response_assert(!$model->equalResponse('12.61', array('value' => 12.5, 'tolerance' => 0.1), 'numeric'), 'A numeric response outside tolerance should fail.');

response_assert($model->equalResponse('  FCT ', array('Abuja', 'fct'), 'short_answer'), 'Short-answer alternatives should ignore case and surrounding spaces.');
response_assert(!$model->equalResponse('Lagos', array('Abuja', 'fct'), 'short_answer'), 'An unlisted short answer must fail.');

$examples = array(
    'singlechoice' => array('answer_options' => "One\nTwo", 'correct_choice' => '2'),
    'multichoice' => array('answer_options' => "One\nTwo\nThree", 'correct_choice' => '1,3'),
    'true_false' => array('true_false_answer' => 'false'),
    'short_answer' => array('accepted_answers' => "Abuja\nFCT"),
    'numeric' => array('numeric_answer' => '12.5', 'numeric_tolerance' => '0.1'),
    'matching' => array('matching_pairs' => "Nigeria => Abuja\nGhana => Accra"),
    'ordering' => array('ordering_items' => "First\nSecond"),
    'long_answer' => array('marking_scheme' => 'One mark for each reason.'),
);
foreach ($examples as $type => $example) {
    $parsed = question_definition_parse(array('authored_question_type' => $type) + $example);
    response_assert(!$parsed['errors'] && $parsed['definition']['question_type'] === $type, 'Shared fields must author ' . $type . '.');
}
$passage = array('authored_question_type' => 'grouped_passage', 'passage_response_type' => 'long_answer',
    'passage_group_key' => 'garden-1', 'passage_title' => 'School Garden', 'passage_text' => 'Read this.');
$parsed = question_definition_parse($passage + array(
    'long_answer_marking_mode' => 'automatic', 'long_accepted_answers' => array(" First Line\r\nSecond line ", '"Exact phrase"', ''),
));
$def = $parsed['definition'];
response_assert(!$parsed['errors'] && question_definition_passage_title($def) === 'School Garden'
    && $def['question_type'] === 'long_answer', 'A grouped child must retain both its passage title and answer type.');
response_assert($def['correct_answer'] === array("First Line\nSecond line", '"Exact phrase"'), 'One accepted answer can contain multiple lines.');
response_assert((bool) question_definition_parse($passage + array('long_answer_marking_mode' => 'automatic'))['errors'],
    'Automatic Long answers need an answer key.');
response_assert((bool) question_definition_parse($passage)['errors'], 'Manual Long answers still need a rubric.');
$question = (object) array('question_type' => 'long_answer', 'marks' => 5, 'is_neg_marking' => 1, 'neg_marks' => 2,
    'correct_answer_json' => json_encode($def['correct_answer']), 'response_schema_json' => json_encode($def['response_schema']));
response_assert($model->mark($question, "  first line\r\nSECOND LINE \n")['final_mark'] === 5.0, 'A full accepted answer must receive full marks.');
response_assert($model->mark($question, '"Exact phrase"')['final_mark'] === 5.0, 'A quoted alternative must be scored as literal text.');
response_assert($model->mark($question, 'First Line')['final_mark'] === 0.0, 'A partial answer must score zero on a Theory paper.');
response_assert($model->mark($question, ' ')['marking_status'] === 'auto_marked', 'A blank automatic answer must not need a marker.');
unset($question->response_schema_json);
response_assert($model->mark($question, 'Written answer')['marking_status'] === 'awaiting_manual', 'Old Long answers must remain manual.');
response_assert($model->mark($question, ' ')['marking_status'] === 'not_required', 'A blank manual answer must not need a marker.');

echo "onlineexam response type tests passed" . PHP_EOL;
