 <input type="hidden" name="structured_fields" value="1">
 <input type="hidden" name="recordid" value="<?php echo $recordid; ?>">
 <div class="row">
     <div class="form-group col-md-6">
         <label for="question-term">Term</label><small class="req"> *</small>
         <select id="question-term" class="form-control" name="term">
             <?php foreach (array('1st', '2nd', '3rd') as $term) { ?>
                 <option value="<?php echo $term; ?>" <?php echo $current_term === $term ? 'selected' : ''; ?>><?php echo $term; ?> Term</option>
             <?php } ?>
         </select>
         <span class="text text-danger term_error"></span>
     </div>
 </div>
 <div class="row">
                    <div class="form-group col-md-6">
                        <label for="subject_id"><?php echo $this->lang->line('subject') ?></label><small class="req"> *</small>

                        <select class="form-control question-scope-subject" name="subject_id">
                            <option value=""><?php echo $this->lang->line('select'); ?> class first</option>
                            <?php
foreach ($subjectlist as $subject_key => $subject_value) {
    ?>
                                <option value="<?php echo $subject_value['id']; ?>"><?php echo $subject_value['name']; ?></option>
                                <?php
}
?>
                        </select>
                        <span class="text text-danger subject_id_error"></span>
                    </div>
                        
                      <div class="form-group col-md-6">
                        <label for="question_type"><?php echo $this->lang->line('question_type'); ?></label><small class="req"> *</small>

                        <select class="form-control question-definition-type" name="question_type" id="question_type">
                      <option value=""><?php echo $this->lang->line('select'); ?></option>
                            <?php
foreach ($question_type as $question_type_key => $question_type_value) {
    ?>
    <option value="<?php echo $question_type_key; ?>"><?php echo $question_type_value; ?></option>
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
    <option value="<?php echo $class_value['id']; ?>"><?php echo $class_value['class']; ?></option>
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
                    </select>
                    <span class="text text-danger section_id_error"></span>
                </div>
                   </div>

                   
                    <div class="form-group">

                        <label><?php echo $this->lang->line('question') ?></label><small class="req"> *</small>

                    <button class="btn btn-primary pull-right btn-xs" type="button" id="question" data-toggle="modal" data-location="question" data-target="#myimgModal"><i class="fa fa-plus"></i> <?php echo $this->lang->line('add_image'); ?></button>

                        <textarea class="form-control ckeditor" id="question_textbox" name="question"></textarea>
                        <span class="text text-danger question_error"></span>
                    </div>
                    <?php $this->load->view('admin/question/_definition_fields', array('bank_form' => true)); ?>
