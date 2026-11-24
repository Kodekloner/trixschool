<div class="question-definition-fields"
    data-legacy-question-type="<?php echo html_escape(isset($legacy_question_type) ? $legacy_question_type : ''); ?>"
    <?php if (!empty($definition)) { ?>data-definition="<?php echo html_escape(json_encode($definition)); ?>"<?php } ?>>
    <div class="workflow-passage-fields well well-sm" hidden>
        <div class="row">
            <div class="col-md-3"><div class="form-group"><label>Passage group key *</label><input type="text" name="passage_group_key" maxlength="64" class="form-control" placeholder="e.g. passage-1"><p class="help-block">Use the same key, title, and text for every question in this passage.</p></div></div>
            <div class="col-md-3"><div class="form-group"><label>Passage title *</label><input type="text" name="passage_title" maxlength="191" class="form-control" placeholder="Read the passage below"></div></div>
            <div class="col-md-3"><div class="form-group"><label>Child response *</label><select name="passage_response_type" aria-label="Child response" class="form-control"><?php foreach (question_definition_passage_types() as $type => $label) { ?><option value="<?php echo html_escape($type); ?>"><?php echo html_escape($label); ?></option><?php } ?></select></div></div>
        </div>
        <div class="form-group"><label>Passage text *</label><textarea name="passage_text" rows="6" class="form-control" placeholder="Enter the shared passage text."></textarea></div>
    </div>

    <div class="workflow-author-fields workflow-choice-fields" hidden>
        <div class="row">
            <div class="col-md-8"><div class="form-group"><label>Options *</label><textarea name="answer_options" rows="6" class="form-control" placeholder="Enter one option per line"></textarea></div></div>
            <div class="col-md-4"><div class="form-group"><label>Correct option number(s) *</label><input type="text" name="correct_choice" class="form-control" placeholder="1 or 1,3"><p class="help-block">For single choice enter one option number. For multiple choice separate all correct option numbers with commas.</p></div></div>
        </div>
    </div>
    <div class="workflow-author-fields workflow-true-false-fields" hidden><div class="form-group"><label>Correct answer *</label><select name="true_false_answer" class="form-control"><option value="">Select</option><option value="true">True</option><option value="false">False</option></select></div></div>
    <div class="workflow-author-fields workflow-short-answer-fields" hidden><div class="form-group"><label>Accepted answers *</label><textarea name="accepted_answers" rows="4" class="form-control" placeholder="Enter one accepted answer per line"></textarea><p class="help-block">Comparison ignores surrounding spaces and letter case.</p></div></div>
    <div class="workflow-author-fields workflow-numeric-fields" hidden><div class="row"><div class="col-md-6"><div class="form-group"><label>Correct numeric value *</label><input type="number" step="any" name="numeric_answer" class="form-control"></div></div><div class="col-md-6"><div class="form-group"><label>Accepted tolerance *</label><input type="number" step="any" min="0" name="numeric_tolerance" value="0" class="form-control"><p class="help-block">Example: answer 12.5 with tolerance 0.1 accepts 12.4 through 12.6.</p></div></div></div></div>
    <div class="workflow-author-fields workflow-matching-fields" hidden><div class="form-group"><label>Matching pairs *</label><textarea name="matching_pairs" rows="6" class="form-control" placeholder="Item A => Match 1&#10;Item B => Match 2"></textarea><p class="help-block">Enter one pair per line using <code>Left =&gt; Right</code>. Candidates receive a dropdown for each left item.</p></div></div>
    <div class="workflow-author-fields workflow-ordering-fields" hidden><div class="form-group"><label>Items in the correct order *</label><textarea name="ordering_items" rows="6" class="form-control" placeholder="First step&#10;Second step&#10;Third step"></textarea><p class="help-block">The candidate sees a shuffled choice list and selects the item for each position.</p></div></div>
    <div class="workflow-author-fields workflow-long-fields" hidden>
        <div class="form-group">
            <label>Marking mode
                <select name="long_answer_marking_mode" class="form-control">
                    <option value="manual">Manual</option>
                    <option value="automatic">Automatic</option>
                </select>
            </label>
        </div>
        <div class="question-definition-auto-settings" hidden>
            <?php $this->load->view('admin/question/_long_accepted_answers'); ?>
        </div>
        <?php if (!empty($bank_form)) { ?>
            <div class="form-group question-definition-rubric" hidden>
                <label class="control-label">Marking scheme / rubric<textarea name="marking_scheme" rows="3" class="form-control"></textarea></label>
            </div>
        <?php } ?>
    </div>
</div>
