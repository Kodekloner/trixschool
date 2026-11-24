<?php $values = !empty($accepted_long_answers) ? $accepted_long_answers : array(''); ?>
<div class="question-long-answers">
    <label class="control-label">Accepted answers</label>
    <p class="help-block">Use one box for each accepted answer. An answer can span several lines.</p>
    <div class="question-long-answer-list">
        <?php foreach ($values as $value) { ?>
            <textarea class="form-control" name="long_accepted_answers[]" rows="3" aria-label="Accepted Long answer"><?php echo html_escape($value); ?></textarea>
        <?php } ?>
    </div>
    <button type="button" class="btn btn-default btn-xs question-long-answer-add">Add accepted answer</button>
</div>
