<?php
$passage_title = question_definition_passage_title($definition);
$type_label = isset($question_type[$question->question_type]) ? $question_type[$question->question_type]
    : ($question->question_type === 'descriptive' ? 'Descriptive (legacy)' : $question->question_type);
?>
<div class="content-wrapper">
    <section class="content-header">
        <h1><i class="fa fa-bus"></i> <?php echo $this->lang->line('question'); ?></h1>
    </section>
    <section class="content">
        <div class="row">

            <div class="col-md-12">
                <div class="box box-primary" id="route">
                    <div class="box-header ptbnull">
                        <h3 class="box-title titlefix"><?php echo $this->lang->line('question') . " " . $this->lang->line('bank'); ?></h3>


                    </div>
                    <div class="box-body">
                     
                        <div class="mailbox-messages">
                              <div class="row mb10">
                
                           <div class="col-lg-4 col-md-4 col-sm-12">
                             <b> <?php echo $this->lang->line('subject'); ?></b> :<?php echo $question->name; ?>
                           </div>
                           <div class="col-lg-4 col-md-4 col-sm-12">
                             <b> <?php echo $this->lang->line('question_type'); ?> </b>  :<?php if ($passage_title !== '') { ?><span class="label label-info"><?php echo html_escape($passage_title); ?></span> <?php } ?>
                             <?php echo html_escape($type_label); ?>
                           </div>
                           <div class="col-lg-4 col-md-4 col-sm-12">
                            <?php 

$question_class=($question->section_name != "")? $question->class_name."(". $question->section_name.")" : $question->class_name;
                             ?>
                            <b><?php echo $this->lang->line('class'); ?> </b> :<?php echo $question_class; ?>
                           </div>
                           <!--lcol-lg-6-->    
                        </div>
                            <?php if ($passage_title !== '') { ?>
                                <div class="well well-sm"><?php echo $this->security->xss_clean($definition['passage']['text']); ?></div>
                            <?php } ?>
                            <div class="questiondetail"><b><?php echo $this->lang->line('question'); ?>:</b>
                            <?php echo $question->question; ?>
                         </div>

                              <?php
if ($definition) {
    $this->load->view('admin/question/_definition_read', array('definition' => $definition));
} elseif ($question->question_type != "descriptive") {

   if ($question->question_type == "singlechoice") {
    
      foreach ($questionOpt as $question_opt_key => $question_opt_value) {
    $select_opt = "";
    if ($question->correct == $question_opt_key) {
        $select_opt = "active";
    }
  
   if($question->{$question_opt_key} != ""){
    ?>
  <div class="<?php echo $select_opt; ?> quesanslist">
  <?php echo $this->lang->line('option_' . $question_opt_value) . " :&nbsp; " . $question->{$question_opt_key}; ?>
  </div>
   <?php

   }
}
}elseif ($question->question_type == "multichoice") {
    $correct_ans=(array) json_decode($question->correct);
         foreach ($questionOpt as $question_opt_key => $question_opt_value) {
    $select_opt = "";
    if (in_array($question_opt_key,$correct_ans)) {
        $select_opt = "active";
    }
   
    if($question->{$question_opt_key} != ""){
   ?>
  <div class="<?php echo $select_opt; ?> quesanslist">
  <?php echo $this->lang->line('option_' . $question_opt_value) . " :&nbsp; " . $question->{$question_opt_key}; 
  ?>
  </div>
   <?php
    }
 
}
}   elseif ($question->question_type == "true_false") {
    
      foreach ($question_true_false as $question_opt_key => $question_opt_value) {
    $select_opt = "";
    if ($question->correct == $question_opt_key) {
        $select_opt = "active";
    }
    ?>

  <div class="<?php echo $select_opt; ?> quesanslist">
  <?php echo $question_opt_key; ?>
  </div>
                                <?php
}
}
} 
?>
                        </div>
                    </div>
                </div>
            </div>

        </div>

    </section>
</div>
