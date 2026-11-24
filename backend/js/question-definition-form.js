(function ($) {
    'use strict';

    var fieldsByType = {
        singlechoice: 'choice',
        multichoice: 'choice',
        true_false: 'true-false',
        short_answer: 'short-answer',
        numeric: 'numeric',
        matching: 'matching',
        ordering: 'ordering',
        long_answer: 'long'
    };

    function answerBox(value) {
        return $('<textarea>', {
            'class': 'form-control',
            name: 'long_accepted_answers[]',
            rows: 3,
            'aria-label': 'Accepted Long answer'
        }).val(value);
    }

    function setAnswers($answers, values) {
        var $list = $answers.find('.question-long-answer-list').empty();
        $.each(values.length ? values : [''], function (_, value) {
            $list.append(answerBox(value));
        });
    }

    function update($form) {
        var $fields = $form.find('.question-definition-fields');
        var selected = $form.find('.question-definition-type').val();
        var legacy = selected && selected === $fields.attr('data-legacy-question-type');
        var grouped = selected === 'grouped_passage';
        var response = grouped ? $fields.find('[name="passage_response_type"]').val() : selected;
        $fields.find('.workflow-passage-fields').prop('hidden', !grouped)
            .find('input, textarea, select').prop('required', grouped);
        $fields.find('.workflow-author-fields').prop('hidden', true)
            .find('input, textarea, select').prop('required', false);
        if (!legacy && fieldsByType[response]) {
            $fields.find('.workflow-' + fieldsByType[response] + '-fields').prop('hidden', false);
        }

        var choices = response === 'singlechoice' || response === 'multichoice';
        $fields.find('[name="correct_choice"]').attr('placeholder', response === 'singlechoice' ? 'e.g. 2' : 'e.g. 1,3');
        $form.find('.option_list').toggle(Boolean(legacy && choices));
        $form.find('.ans').toggle(Boolean(legacy && response === 'singlechoice'));
        $form.find('.ans_checkbox').toggle(Boolean(legacy && response === 'multichoice'));
        $form.find('.ans_true_false').toggle(Boolean(legacy && response === 'true_false'));

        var longAnswer = response === 'long_answer';
        var automatic = longAnswer && $fields.find('[name="long_answer_marking_mode"]').val() === 'automatic';
        var manual = longAnswer && !automatic;
        $fields.find('.question-definition-auto-settings').prop('hidden', !automatic)
            .find('textarea').prop('disabled', !automatic);
        $fields.find('.question-definition-rubric').prop('hidden', !manual);
        $form.find('.question-definition-scheme').prop('hidden', automatic);
        $form.find('textarea[name="marking_scheme"]').prop('required', manual);
    }

    function fill($form, definition) {
        var options = definition.options || {};
        var correct = definition.correct_answer;
        var type = definition.question_type;
        var fields = {
            passage_response_type: type,
            long_answer_marking_mode: definition.response_schema && definition.response_schema.marking_mode === 'automatic'
                ? 'automatic' : 'manual'
        };
        $form.find('.question-definition-type').val(definition.presentation_type || type);
        if (definition.passage) {
            fields.passage_group_key = definition.passage.group_key;
            fields.passage_title = definition.passage.title;
            fields.passage_text = definition.passage.text;
        }
        if (type === 'singlechoice' || type === 'multichoice') {
            var keys = Object.keys(options);
            fields.answer_options = keys.map(function (key) { return options[key]; }).join('\n');
            fields.correct_choice = [].concat(correct).map(function (key) {
                return keys.indexOf(key) + 1;
            }).filter(Boolean).join(',');
        } else if (type === 'true_false') {
            fields.true_false_answer = correct;
        } else if (type === 'short_answer') {
            fields.accepted_answers = [].concat(correct).join('\n');
        } else if (type === 'numeric') {
            fields.numeric_answer = correct && correct.value !== undefined ? correct.value : '';
            fields.numeric_tolerance = correct && correct.tolerance !== undefined ? correct.tolerance : 0;
        } else if (type === 'matching') {
            var labels = {};
            $.each(options.matching_right || [], function (_, item) { labels[item.id] = item.label; });
            fields.matching_pairs = (options.matching_left || []).map(function (item) {
                return item.label + ' => ' + ((correct && labels[correct[item.id]]) || '');
            }).join('\n');
        } else if (type === 'ordering') {
            var items = {};
            $.each(options.dynamic || [], function (_, item) { items[item.id] = item.option; });
            fields.ordering_items = (correct || []).map(function (key) { return items[key] || ''; }).join('\n');
        } else if (type === 'long_answer') {
            fields.marking_scheme = definition.marking_scheme || '';
            setAnswers($form.find('.question-long-answers'), Array.isArray(correct) ? correct : []);
        }
        $.each(fields, function (name, value) { $form.find('[name="' + name + '"]').val(value); });
        update($form);
    }

    function initialize($form) {
        var definition = $form.find('.question-definition-fields').data('definition');
        if (definition) {
            fill($form, definition);
        } else {
            update($form);
        }
    }

    function updateAssignment($mode) {
        var $row = $mode.closest('tr');
        var mode = $mode.val();
        var automatic = mode === 'automatic';
        $row.find('.question-assignment-automatic').prop('hidden', !automatic)
            .find('textarea').prop('disabled', !automatic);
        var manual = mode === 'manual' || (mode === 'bank' && $mode.attr('data-needs-rubric') === '1');
        $row.find('.question-assignment-manual').prop('hidden', !manual);
    }

    $(document).on('change', '.question-definition-type, .question-definition-fields select[name="passage_response_type"], select[name="long_answer_marking_mode"]', function () {
        update($(this).closest('form'));
    }).on('change', '.question-marking-override', function () {
        updateAssignment($(this));
    }).on('click', '.question-long-answer-add', function () {
        var $list = $(this).closest('.question-long-answers').find('.question-long-answer-list');
        if ($list.children().length < 30) {
            answerBox('').appendTo($list).trigger('focus');
        }
    });

    window.QuestionDefinitionForm = {
        update: update,
        fill: fill,
        initialize: initialize,
        setAnswers: setAnswers,
        updateAssignment: updateAssignment
    };
}(jQuery));
