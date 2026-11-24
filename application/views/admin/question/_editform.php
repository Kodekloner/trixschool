 <input type="hidden" name="structured_fields" value="1">
 <input type="hidden" name="recordid" value="<?php echo $recordid; ?>">
 <div class="row">
     <div class="form-group col-md-6">
         <label for="question-edit-term">Term</label><small class="req"> *</small>
         <select id="question-edit-term" class="form-control" name="term">
             <?php foreach (array('1st', '2nd', '3rd') as $term) { ?>
                 <option value="<?php echo $term; ?>" <?php echo strtolower($question_result->term) === $term ? 'selected' : ''; ?>><?php echo $term; ?> Term</option>
             <?php } ?>
         </select>
         <span class="text text-danger term_error"></span>
     </div>
 </div>
 <div class="row">
                    <div class="form-group col-md-6">
                        <label for="subject_id"><?php echo $this->lang->line('subject') ?></label><small class="req"> *</small>

                        <select class="form-control question-scope-subject" name="subject_id">
                            <option value=""><?php echo $this->lang->line('select'); ?></option>
                            <?php
foreach ($subjectlist as $subject_key => $subject_value) {
    ?>
                                <option value="<?php echo $subject_value['id']; ?>" <?php echo set_select('subject_id', $subject_value['id'], (set_value('subject_id', $subject_value['id']) == $question_result->subject_id) ? true : false); ?>><?php echo $subject_value['name']; ?></option>
                                <?php
}
?>
                        </select>
                        <span class="text text-danger subject_id_error"></span>
                    </div>

                      <div class="form-group col-md-6">
                        <label for="question_type"><?php echo $this->lang->line('question_type');?></label><small class="req"> *</small>

                        <select class="form-control question-definition-type" name="question_type" id="question_type">
                      <option value=""><?php echo $this->lang->line('select'); ?></option>
                            <?php
foreach ($question_type as $question_type_key => $question_type_value) {
    ?>
    <option value="<?php echo $question_type_key; ?>" <?php echo set_select('question_type', $question_type_key, (set_value('question_type', $question_type_key) == $question_result->question_type) ? true : false); ?>><?php echo $question_type_value; ?></option>
                                <?php
}
?>
                        </select>
                        <span class="text text-danger question_type_error"></span>
                    </div>
                    </div>
                   <div class="row">
                          <div class="form-group col-md-6">
                        <label for="class_id"><?php echo $this->lang->line('class') ?></label><small class="req"> *</small>

                        <select class="form-control question-scope-class" name="class_id">
                            <option value=""><?php echo $this->lang->line('select'); ?></option>
                            <?php
foreach ($classList as $class_key => $class_value) {
    ?>
    <option value="<?php echo $class_value['id']; ?>" <?php echo set_select('class_id', $class_value['id'], (set_value('class_id', $class_value['id']) == $question_result->class_id) ? true : false); ?>><?php echo $class_value['class']; ?></option>
                                <?php
}
?>
                        </select>
                        <span class="text text-danger class_id_error"></span>
                    </div>

                 <div class="form-group col-md-6">
                         
                     <label for="section_id"><?php echo $this->lang->line('section'); ?></label><small class="req"> *</small>
                     <select name="section_id" class="form-control question-scope-section" >
                         <option value=""><?php echo $this->lang->line('select'); ?></option>
                         <?php if ((int) $question_result->section_id === 0) { ?><option value="0" selected>All arms (legacy)</option><?php } ?>
                          <?php
foreach ($sectionList as $section_key => $section_value) {
    ?>
    <option value="<?php echo $section_value['section_id']; ?>" <?php echo set_select('section_id', $section_value['id'], (set_value('section_id', $section_value['section_id']) == $question_result->section_id) ? true : false); ?>><?php echo $section_value['section']; ?></option>
                                <?php
}
?>

                    </select>
                    <span class="text text-danger section_id_error"></span>
                </div>
                   </div>


                    <div class="form-group">

                        <label><?php echo $this->lang->line('question') ?></label><small class="req"> *</small>

                    <button class="btn btn-primary pull-right btn-xs" type="button" id="question" data-toggle="modal" data-location="question" data-target="#myimgModal"><i class="fa fa-plus"></i> <?php echo $this->lang->line('add_image'); ?></button>

                        <textarea class="form-control ckeditor" id="question_textbox" name="question"><?php echo html_escape($question_result->question); ?></textarea>
                        <span class="text text-danger question_error"></span>
                    </div>
                    
     <?php
$legacy_question_type = empty($definition) ? $question_result->question_type : '';
$this->load->view('admin/question/_definition_fields', array(
    'bank_form' => true, 'definition' => $definition, 'legacy_question_type' => $legacy_question_type,
));
if ($legacy_question_type !== '') {
?>
<div class="option_list" <?php echo ($question_result->question_type == "multichoice" || $question_result->question_type == "singlechoice"|| $question_result->question_type == "" )? "style='display: block;'":"" ?> >


                    <?php
foreach ($questionOpt as $question_opt_key => $question_opt_value) {
    ?>
                        <div class="form-group">
                            <label for="<?php echo $question_opt_key; ?>"><?php echo $this->lang->line('option_' . $question_opt_value); ?><?php if ($question_opt_value != 'E') {?><small class="req"> *</small><?php }?></label>

   <button class="btn btn-primary pull-right btn-xs" type="button" data-location="<?php echo $question_opt_key; ?>" id="<?php echo $question_opt_key; ?>" data-toggle="modal" data-target="#myimgModal"><i class="fa fa-plus"></i>  <?php echo $this->lang->line('add_image'); ?></button>

                            <textarea class="form-control ckeditor" name="<?php echo $question_opt_key; ?>" id="<?php echo $question_opt_key . "_textbox"; ?>"><?php echo $question_result->{$question_opt_key} ?></textarea>
                            <span class="text text-danger <?php echo $question_opt_key; ?>_error"></span>
                        </div>
                        <?php
}
?>
   </div>
  
               
                    <div class="form-group ans" <?php echo ($question_result->question_type == "singlechoice" || $question_result->question_type == "") ? "style='display: block;'":"" ?> >
                        <label><?php echo $this->lang->line('answer') ?></label><small class="req"> *</small>

                        <select class="form-control" name="correct">
                            <option value=""><?php echo $this->lang->line('select'); ?></option>
                            <?php
foreach ($questionOpt as $question_opt_key => $question_opt_value) {
    ?>
                                <option value="<?php echo $question_opt_key; ?>" <?php echo set_select('correct', $question_opt_key, (set_value('correct', $question_result->correct) == $question_opt_key ) ? TRUE : FALSE ); ?> ><?php echo $question_opt_value; ?></option>
                                <?php
}
?>
                        </select>
                        <span class="text text-danger correct_error"></span>
                    </div>

                          <div class="form-group ans_true_false" <?php echo ($question_result->question_type == "true_false") ? "style='display: block;'":"" ?> >
                        <label><?php echo $this->lang->line('answer') ?></label><small class="req"> *</small>

                        <select class="form-control" name="correct_true_false">
                            <option value=""><?php echo $this->lang->line('select'); ?></option>
                            <?php
foreach ($question_true_false as $question_true_false_key => $question_true_false_value) {
    ?>
                                <option value="<?php echo $question_true_false_key; ?>" <?php echo set_select('correct', $question_true_false_key, (set_value('correct', $question_result->correct) == $question_true_false_key ) ? TRUE : FALSE ); ?> ><?php echo $question_true_false_value; ?></option>
                                <?php
}
?>
                        </select>
                        <span class="text text-danger correct_error"></span>
                    </div>


  
  <div class="form-group ans_checkbox" <?php echo ($question_result->question_type == "multichoice") ? "style='display: block;'":"" ?>>
                        <label for="subject_id"><?php echo $this->lang->line('answer') ?></label><small class="req"> *</small>

                        <div>
                                                   <?php
foreach ($questionOpt as $question_opt_key => $question_opt_value) {
        ?>
     <label class="checkbox-inline">
      <input type="checkbox" name="ans[]" value="<?php echo $question_opt_key; ?>" <?php echo isJSON($question_result->correct)?(findarray(json_decode($question_result->correct),$question_opt_key) ? 'checked' : ''):""; ?>><?php echo $question_opt_value; ?>
    </label>
                                <?php
}
    ?>


                        </div>
                        <span class="text text-danger ans_error"></span>
                    </div>
   


<?php 

function findarray($array, $find){

   if (!empty($array)) {
            foreach ($array as $array_key => $array_value) {
         
           
                 if ($array_value == $find) {
                     return TRUE;
                 }
            }
             return FALSE;
        }
 

}
 ?>
<?php } ?>
