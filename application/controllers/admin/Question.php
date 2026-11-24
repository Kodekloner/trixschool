<?php

if (!defined('BASEPATH')) {
    exit('No direct script access allowed');
}

class Question extends Admin_Controller
{
    public function __construct()
    {
        parent::__construct();
        $this->load->helper('question_definition');
        $this->load->model('academicaccess_model');
        $this->sch_setting_detail = $this->setting_model->getSetting();

    }
    public function read($id)
    {

        if (!$this->rbac->hasPrivilege('question_bank', 'can_view')) {
            access_denied();
        }

        $id = (int) $id;
        if (!$this->question_model->canAccessQuestion($id)) {
            access_denied();
        }
        $this->session->set_userdata('top_menu', 'Online_Examinations');
        $this->session->set_userdata('sub_menu', 'Online_Examinations/question');
        $question                    = $this->question_model->get($id);
        $data['question']            = $question;
        $data['definition']          = $this->question_model->getDefinition($id);
        $data['question_type']       = question_definition_types();
        $data['question_true_false'] = $this->config->item('question_true_false');
        $questionOpt                 = $this->customlib->getQuesOption();
        $data['questionOpt']         = $questionOpt;
        $this->load->view('layout/header', $data);
        $this->load->view('admin/question/read', $data);
        $this->load->view('layout/footer', $data);
    } 
    public function index($offset = 0)
    { 

        if (!$this->rbac->hasPrivilege('question_bank', 'can_view')) {
            access_denied();
        }      
       
        $this->session->set_userdata('top_menu', 'Online_Examinations');
        $this->session->set_userdata('sub_menu', 'Online_Examinations/question');
        $data                   = array();
        $academic_choices       = $this->question_model->getQuestionBankAcademicChoices(0, 0, null, 'view');
        $data['classlist']      = $academic_choices['classes'];
        $data['subjectlist']    = $academic_choices['subjects'];
        $write_choices          = $this->question_model->getQuestionBankAcademicChoices(0, 0, null, 'content');
        $data['write_classlist'] = $write_choices['classes'];
        $data['question_type']  = question_definition_types();
        $data['current_session_id'] = (int) $this->setting_model->getCurrentSession();
        $data['current_session_name'] = $this->setting_model->getCurrentSessionName();
        $data['current_term'] = $this->currentTerm();
        $data['sessionlist'] = $this->session_model->get();
       
     
        $this->load->view('layout/header', $data);
        $this->load->view('admin/question/question', $data);
        $this->load->view('layout/footer', $data);
    }

    public function getQuestionByID()
    {
        if (!$this->rbac->hasPrivilege('question_bank', 'can_view')) {
            access_denied();
        }

        $id = (int) $this->input->post('recordid');
        if (!$this->question_model->canAccessQuestion($id)) {
            access_denied();
        }

        $question_result = $this->question_model->get($id);

        echo json_encode(array('status' => 1, 'result' => $question_result));
    }
	
	 public function exportformat()
    {
        if (!$this->rbac->hasPrivilege('import_question', 'can_view')) {
            access_denied();
        }

        $this->load->helper('download');
        $filepath = "./backend/import/import_question_sample_file.csv";
        $data     = file_get_contents($filepath);
        $name     = 'import_question_sample_file.csv';
        force_download($name, $data);
    }
	
    public function bulkdelete()
    {
        if (!$this->rbac->hasPrivilege('question_bank', 'can_delete')) {
            access_denied();
        }

        $question_array = array_values(array_unique(array_filter(array_map('intval', (array) $this->input->post('recordid')))));
        if (empty($question_array)) {
            echo json_encode(array('status' => 0, 'message' => $this->lang->line('no_record_selected')));
            return;
        }
        if (!empty($this->question_model->getInaccessibleQuestionIds($question_array, 'content'))) {
            echo json_encode(array('status' => 0, 'message' => 'One or more selected questions are outside your permitted Question Bank scope.'));
            return;
        }

        $deletion = $this->question_model->deleteUnassigned($question_array);
        $deleted_ids = $deletion['deleted_ids'];
        $assigned_ids = $deletion['assigned_ids'];

        $message = count($deleted_ids) . ' question(s) deleted.';
        if (!empty($assigned_ids)) {
            $message .= ' ' . count($assigned_ids) . ' question(s) were kept because they are assigned to an online assessment.';
        }
        echo json_encode(array(
            'status' => !empty($deleted_ids) ? 1 : 0,
            'message' => $message,
            'deleted_count' => count($deleted_ids),
            'skipped_count' => count($assigned_ids),
        ));

    }
	
    public function uploadfile()
    {
        if (!$this->rbac->hasPrivilege('import_question', 'can_view')) {
            access_denied();
        }

        $this->form_validation->set_rules('file', $this->lang->line('image'), 'callback_handle_upload');
        $this->form_validation->set_rules('class_id', $this->lang->line('class'), 'trim|required|xss_clean');
        $this->form_validation->set_rules('section_id', $this->lang->line('section'), 'trim|required|integer|greater_than[0]');
        $this->form_validation->set_rules('subject_id', $this->lang->line('subject'), 'trim|required|xss_clean');
        $this->form_validation->set_rules('term', 'Term', 'trim|required|in_list[1st,2nd,3rd]');
        if ($this->form_validation->run() == false) {
            $data = array(
                'subject_id'   => form_error('subject_id'),
                'class_id'   => form_error('class_id'),
                'section_id' => form_error('section_id'),
                'term'       => form_error('term'),
                'file'       => form_error('file'),
            );
            $array = array('status' => 0, 'error' => $data);
            echo json_encode($array);
        } else {
            if (!$this->question_model->canAccessQuestionScope(
                (int) $this->input->post('class_id'),
                (int) $this->input->post('section_id'),
                (int) $this->input->post('subject_id')
            )) {
                echo json_encode(array('status' => 0, 'error' => array(), 'message' => 'You are not assigned to teach this subject for the selected class arm.'));
                return;
            }
            $this->load->helper('question_import');
            $file = fopen($_FILES['file']['tmp_name'], 'r');
            if ($file === false) {
                echo json_encode(array('status' => 0, 'error' => array(), 'message' => 'The CSV could not be read. Please upload it again.'));
                return;
            }
            try {
                $questions = parse_question_import_csv($file);
            } catch (InvalidArgumentException $exception) {
                echo json_encode(array('status' => 0, 'error' => array(), 'message' => $exception->getMessage()));
                return;
            } finally {
                fclose($file);
            }
            $insert_array = array();
            foreach ($questions as $question) {
                $insert_array[] = array_merge($question, array(
                    'staff_id'   => $this->customlib->getStaffID(),
                    'session_id' => (int) $this->setting_model->getCurrentSession(),
                    'term'       => strtolower(trim((string) $this->input->post('term'))),
                    'subject_id' => $this->input->post('subject_id'),
                    'class_id'   => $this->input->post('class_id'),
                    'section_id' => $this->input->post('section_id'),
                ));
            }
            if ($this->question_model->add_question_bulk($insert_array) === false) {
                echo json_encode(array('status' => 0, 'error' => array(), 'message' => 'The questions could not be imported. Please contact your administrator.'));
                return;
            }
            echo json_encode(array('status' => 1, 'error' => '', 'message' => $this->lang->line('success_message')));
        }
    }

    public function handle_upload()
    {

        $image_validate = $this->config->item('csv_validate');

        if (isset($_FILES["file"]) && !empty($_FILES['file']['name']) && $_FILES["file"]["size"] > 0) {

            $file_type         = $_FILES["file"]['type'];
            $file_size         = $_FILES["file"]["size"];
            $file_name         = $_FILES["file"]["name"];
            $allowed_extension = $image_validate['allowed_extension'];
            $ext               = pathinfo($file_name, PATHINFO_EXTENSION);

            $allowed_mime_type = $image_validate['allowed_mime_type'];

            $finfo = finfo_open(FILEINFO_MIME_TYPE);
            $mtype = finfo_file($finfo, $_FILES['file']['tmp_name']);
            finfo_close($finfo);

            if (!in_array($mtype, $allowed_mime_type)) {
                $this->form_validation->set_message('handle_upload', $this->lang->line('file_type_not_allowed'));
                return false;
            }

            if (!in_array($ext, $allowed_extension) || !in_array($file_type, $allowed_mime_type)) {
                $this->form_validation->set_message('handle_upload', $this->lang->line('extension_not_allowed'));
                return false;
            }
            if ($file_size > $image_validate['upload_size']) {
                $this->form_validation->set_message('handle_upload', $this->lang->line('file_size_shoud_be_less_than') . number_format($image_validate['upload_size'] / 1048576, 2) . " MB");
                return false;
            }

            return true;
        } else {
            $this->form_validation->set_message('handle_upload', $this->lang->line('please_choose_a_file_to_upload'));
            return false;
        }
    }

    public function add()
    {
        $record_id = (int) $this->input->post('recordid');
        $existing_question = null;
        $required_action = $record_id > 0 ? 'can_edit' : 'can_add';
        if (!$this->rbac->hasPrivilege('question_bank', $required_action)) {
            access_denied();
        }
        if ($record_id > 0 && !$this->question_model->canAccessQuestion($record_id, null, 'content')) {
            access_denied();
        }
        if ($record_id > 0) {
            $existing_question = $this->question_model->get($record_id);
            if (!$existing_question) {
                show_404();
            }
        }
        $requested_type = $this->input->post('question_type');
        $presentation_type = is_string($requested_type) ? trim($requested_type) : '';
        $shared_fields = (bool) $this->input->post('structured_fields');
        $existing_definition = $existing_question ? $this->question_model->getDefinition($record_id) : array();
        $legacy_edit = $existing_question && !$existing_definition
            && $existing_question->question_type === $presentation_type
            && isset($this->config->item('question_type')[$presentation_type]);
        $structured = $shared_fields && !$legacy_edit;
        if (!$structured && ($existing_definition || !isset($this->config->item('question_type')[$presentation_type]))) {
            echo json_encode(array('status' => 0, 'error' => array(), 'message' => 'Select a supported question type.'));
            return;
        }
        $this->form_validation->set_rules('subject_id', $this->lang->line('subject'), 'trim|required|xss_clean');
        $this->form_validation->set_rules('question', $this->lang->line('question'), 'trim|required');
        $this->form_validation->set_rules('question_type', $this->lang->line('question_type'), 'trim|required|xss_clean');
        $this->form_validation->set_rules('class_id', $this->lang->line('class'), 'trim|required|xss_clean');
        $section_rules = $existing_question && (int) $existing_question->section_id === 0
            ? 'trim|required|integer|greater_than_equal_to[0]'
            : 'trim|required|integer|greater_than[0]';
        $this->form_validation->set_rules('section_id', $this->lang->line('section'), $section_rules);
        $this->form_validation->set_rules('term', 'Term', 'trim|required|in_list[1st,2nd,3rd]');
        if (!$structured) {
            if ($this->input->post('question_type') == "singlechoice") {
                $this->form_validation->set_rules('opt_a', $this->lang->line('option_A'), 'trim|required');
                $this->form_validation->set_rules('opt_b', $this->lang->line('option_B'), 'trim|required');
                $this->form_validation->set_rules('correct', $this->lang->line('answer'), 'trim|required');
            } elseif ($this->input->post('question_type') == "true_false") {
                $this->form_validation->set_rules('correct_true_false', $this->lang->line('answer'), 'trim|required|xss_clean');
            } elseif ($this->input->post('question_type') == "multichoice") {
                $this->form_validation->set_rules('opt_a', $this->lang->line('option_A'), 'trim|required');
                $this->form_validation->set_rules('opt_b', $this->lang->line('option_B'), 'trim|required');
                $this->form_validation->set_rules('ans[]', $this->lang->line('answer'), 'trim|required|xss_clean');
            }
        }

        if ($this->form_validation->run() == false) {

            $msg = array(
                'subject_id'     => form_error('subject_id'),
                'question'       => form_error('question'),
                'question_type'  => form_error('question_type'),
                'class_id'       => form_error('class_id'),
                'section_id'     => form_error('section_id'),
                'term'           => form_error('term'),

            );
            if (!$structured) {
                if ($this->input->post('question_type') == "singlechoice") {
                    $msg['opt_a']   = form_error('opt_a');
                    $msg['opt_b']   = form_error('opt_b');
                    $msg['correct'] = form_error('correct');
                } elseif ($this->input->post('question_type') == "true_false") {
                    $msg['correct_true_false'] = form_error('correct_true_false');
                } elseif ($this->input->post('question_type') == "multichoice") {
                    $msg['opt_a'] = form_error('opt_a');
                    $msg['opt_b'] = form_error('opt_b');
                    $msg['ans']   = form_error('ans[]');
                }
            }

            $array = array('status' => 0, 'error' => $msg, 'message' => '');

        } else {
            $session_id = (int) $this->setting_model->getCurrentSession();
            $term = strtolower(trim((string) $this->input->post('term')));
            if (!$this->question_model->canAccessQuestionScope(
                (int) $this->input->post('class_id'),
                (int) $this->input->post('section_id'),
                (int) $this->input->post('subject_id'),
                $session_id,
                'content'
            )) {
                echo json_encode(array('status' => 0, 'error' => array(), 'message' => 'You are not assigned to teach this subject for the selected class arm.'));
                return;
            }

            $insert_data = array(
                'subject_id'    => $this->input->post('subject_id'),
                'session_id'    => $session_id,
                'term'          => $term,
                'question'      => $this->input->post('question'),
                'question_type' => $this->input->post('question_type'),
                'class_id'      => $this->input->post('class_id'),
                'staff_id'      => $this->customlib->getStaffID(),

            );
            $insert_data['section_id'] = (int) $this->input->post('section_id');

            if ($record_id > 0 && $this->question_model->isAssignedToOnlineExam($record_id)) {
                foreach (array('session_id', 'term', 'class_id', 'section_id', 'subject_id') as $context_field) {
                    if ((string) $existing_question->$context_field !== (string) $insert_data[$context_field]) {
                        echo json_encode(array('status' => 0, 'error' => array(), 'message' => 'An assigned question cannot be moved to another academic context. Copy it instead.'));
                        return;
                    }
                }
            }

            $definition_json = null;
            if ($structured) {
                $input = $this->input->post();
                $input['authored_question_type'] = $presentation_type;
                $parsed = question_definition_parse($input);
                $definition = $parsed['definition'];
                $insert_data['question'] = $this->security->xss_clean($insert_data['question']);
                $definition['question_text'] = $insert_data['question'];
                $definition_json = json_encode($definition, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
                if ($definition_json === false) {
                    $parsed['errors'][] = 'The question text could not be encoded.';
                }
                if (!empty($parsed['errors'])) {
                    echo json_encode(array('status' => 0, 'error' => array(), 'message' => implode(' ', array_unique($parsed['errors']))));
                    return;
                }
                $insert_data = array_replace($insert_data, question_definition_legacy_columns($definition));
            } elseif ($this->input->post('question_type') == "singlechoice") {
                $insert_data['opt_a']   = $this->input->post('opt_a');
                $insert_data['opt_b']   = $this->input->post('opt_b');
                $insert_data['opt_c']   = $this->input->post('opt_c');
                $insert_data['opt_d']   = $this->input->post('opt_d');
                $insert_data['opt_e']   = $this->input->post('opt_e');
                $insert_data['correct'] = $this->input->post('correct');
            } elseif ($this->input->post('question_type') == "true_false") {
                $insert_data['opt_a']   = "";
                $insert_data['opt_b']   = "";
                $insert_data['opt_c']   = "";
                $insert_data['opt_d']   = "";
                $insert_data['opt_e']   = "";
                $insert_data['correct'] = $this->input->post('correct_true_false');
            } elseif ($this->input->post('question_type') == "multichoice") {
                $insert_data['opt_a']   = $this->input->post('opt_a');
                $insert_data['opt_b']   = $this->input->post('opt_b');
                $insert_data['opt_c']   = $this->input->post('opt_c');
                $insert_data['opt_d']   = $this->input->post('opt_d');
                $insert_data['opt_e']   = $this->input->post('opt_e');
                $insert_data['correct'] = json_encode($this->input->post('ans'));
            } elseif ($this->input->post('question_type') == "descriptive") {
                $insert_data['opt_a']   = "";
                $insert_data['opt_b']   = "";
                $insert_data['opt_c']   = "";
                $insert_data['opt_d']   = "";
                $insert_data['opt_e']   = "";
                $insert_data['correct'] = "";
            }

            $id = $record_id;
            if ($id != 0) {
                $insert_data['id'] = $id;
            }

            if ($this->question_model->add($insert_data, $definition_json) === false) {
                echo json_encode(array('status' => 0, 'error' => array(), 'message' => 'The question could not be saved. Please contact your administrator.'));
                return;
            }

            $array = array('status' => 1, 'error' => '', 'message' => $this->lang->line('success_message'));

        }

        echo json_encode($array);
    }

    public function getRecord($id)
    {
        if (!$this->rbac->hasPrivilege('question_bank', 'can_view')) {
            access_denied();
        }

        $id = (int) $id;
        if (!$this->question_model->canAccessQuestion($id)) {
            access_denied();
        }
        $result            = $this->question_model->get_result($id);
        $result['options'] = $this->question_model->get_option($id);
        $result['ans']     = $this->question_model->get_answer($id);
        echo json_encode($result);

    }

    public function addform()
    {
        if (!$this->rbac->hasPrivilege('question_bank', 'can_add')) {
            access_denied();
        }

        $data                        = array();
        $academic_choices            = $this->question_model->getQuestionBankAcademicChoices(0, 0, null, 'content');
        $data['classList']           = $academic_choices['classes'];
        $data['subjectlist']         = $academic_choices['subjects'];
        $data['question_true_false'] = $this->config->item('question_true_false');
        $data['question_type']       = question_definition_types();
        $questionOpt                 = $this->customlib->getQuesOption();
        $data['questionOpt']         = $questionOpt;
        $data['recordid']            = $this->input->post('recordid');
        $data['current_term']        = $this->currentTerm();
        $page                        = $this->load->view('admin/question/_addform', $data, true);
        echo json_encode(array('status' => 1, 'page' => $page));
    }

    public function editform()
    {
        if (!$this->rbac->hasPrivilege('question_bank', 'can_edit')) {
            access_denied();
        }

        $data                        = array();
        $data['recordid']            = (int) $this->input->post('recordid');
        if (!$this->question_model->canAccessQuestion($data['recordid'], null, 'content')) {
            access_denied();
        }
        $question_result             = $this->question_model->get($data['recordid']);
        $data['question_result']     = $question_result;
        $data['definition']          = $this->question_model->getDefinition($data['recordid']);
        $academic_choices            = $this->question_model->getQuestionBankAcademicChoices(
            $question_result->class_id,
            $question_result->section_id,
            $question_result->session_id,
            'content'
        );
        $data['classList']           = $academic_choices['classes'];
        $data['sectionList']         = $academic_choices['sections'];
        $data['subjectlist']         = $academic_choices['subjects'];
        $data['question_true_false'] = $this->config->item('question_true_false');
        $data['question_type']       = question_definition_types();
        if (!$data['definition'] && $question_result->question_type === 'descriptive') {
            $data['question_type']['descriptive'] = 'Descriptive (legacy)';
        }
        $questionOpt                 = $this->customlib->getQuesOption();
        $data['questionOpt']         = $questionOpt;
        $page                        = $this->load->view('admin/question/_editform', $data, true);
        echo json_encode(array('status' => 1, 'page' => $page));
    }

    /** Exact class-arm subjects for Question Bank authoring and imports. */
    public function academicchoices()
    {
        if (!$this->rbac->hasPrivilege('question_bank', 'can_view')
            && !$this->rbac->hasPrivilege('question_bank', 'can_add')
            && !$this->rbac->hasPrivilege('question_bank', 'can_edit')
            && !$this->rbac->hasPrivilege('import_question', 'can_view')) {
            access_denied();
        }
        $mode = strtolower(trim((string) $this->input->get('mode'))) === 'content' ? 'content' : 'view';
        $class_id = (int) $this->input->get('class_id');
        $section_id = (int) $this->input->get('section_id');
        $choices = $this->question_model->getQuestionBankAcademicChoices($class_id, $section_id, null, $mode);
        if ($class_id > 0 && !in_array($class_id, array_map('intval', array_column($choices['classes'], 'id')), true)) {
            return $this->output->set_status_header(403)->set_content_type('application/json')->set_output(json_encode(array(
                'status' => 0,
                'message' => 'This class is outside your teaching assignment.',
            )));
        }
        return $this->output->set_content_type('application/json')->set_output(json_encode(array(
            'status' => 1,
            'sections' => $choices['sections'],
            'subjects' => $choices['subjects'],
        )));
    }

    /** Academic dropdowns used by the explicit previous-session copy dialog. */
    public function copychoices()
    {
        if (!$this->rbac->hasPrivilege('question_bank', 'can_view')
            || !$this->rbac->hasPrivilege('question_bank', 'can_add')) {
            access_denied();
        }
        $session_id = (int) $this->input->get('session_id');
        if (!$this->sessionExists($session_id)) {
            return $this->output->set_status_header(422)->set_content_type('application/json')
                ->set_output(json_encode(array('status' => 0, 'message' => 'Select a valid source session.')));
        }
        $choices = $this->question_model->getQuestionBankAcademicChoices(
            (int) $this->input->get('class_id'),
            (int) $this->input->get('section_id'),
            $session_id,
            'view'
        );
        return $this->output->set_content_type('application/json')->set_output(json_encode(array(
            'status' => 1,
            'classes' => $choices['classes'],
            'sections' => $choices['sections'],
            'subjects' => $choices['subjects'],
        )));
    }

    public function copysearch()
    {
        if (!$this->rbac->hasPrivilege('question_bank', 'can_view')
            || !$this->rbac->hasPrivilege('question_bank', 'can_add')) {
            access_denied();
        }
        $session_id = (int) $this->input->get('session_id');
        if (!$this->sessionExists($session_id)) {
            return $this->output->set_status_header(422)->set_content_type('application/json')
                ->set_output(json_encode(array('status' => 0, 'message' => 'Select a valid source session.')));
        }
        $rows = $this->question_model->getCopyCandidates($session_id, array(
            'term' => $this->validTermOrEmpty($this->input->get('term')),
            'class_id' => (int) $this->input->get('class_id'),
            'section_id' => (int) $this->input->get('section_id'),
            'subject_id' => (int) $this->input->get('subject_id'),
            'question_type' => trim((string) $this->input->get('question_type')),
            'keyword' => trim((string) $this->input->get('keyword')),
        ));
        $types = question_definition_types() + $this->config->item('question_type');
        foreach ($rows as &$row) {
            $row['question_label'] = trim(preg_replace('/\s+/', ' ', strip_tags((string) $row['question'])));
            $row['type_label'] = isset($types[$row['question_type']]) ? $types[$row['question_type']] : $row['question_type'];
            $row['section_name'] = (int) $row['section_id'] === 0 ? 'All arms (legacy)' : $row['section_name'];
            $row['passage_title'] = question_definition_passage_title(question_definition_decode($row['definition_json']));
            unset($row['question'], $row['definition_json']);
        }
        unset($row);
        return $this->output->set_content_type('application/json')->set_output(json_encode(array(
            'status' => 1, 'rows' => $rows,
        )));
    }

    public function copyquestions()
    {
        if (!$this->rbac->hasPrivilege('question_bank', 'can_add')) {
            access_denied();
        }
        $this->form_validation->set_rules('question_ids[]', 'Questions', 'required');
        $this->form_validation->set_rules('target_term', 'Target term', 'trim|required|in_list[1st,2nd,3rd]');
        $this->form_validation->set_rules('target_class_id', 'Target class', 'trim|required|integer|greater_than[0]');
        $this->form_validation->set_rules('target_section_id', 'Target arm', 'trim|required|integer|greater_than[0]');
        $this->form_validation->set_rules('target_subject_id', 'Target subject', 'trim|required|integer|greater_than[0]');
        if ($this->form_validation->run() === false) {
            return $this->output->set_status_header(422)->set_content_type('application/json')
                ->set_output(json_encode(array('status' => 0, 'message' => strip_tags(validation_errors(' ', ' ')))));
        }
        $result = $this->question_model->copyToContext((array) $this->input->post('question_ids'), array(
            'session_id' => (int) $this->setting_model->getCurrentSession(),
            'term' => $this->input->post('target_term'),
            'class_id' => (int) $this->input->post('target_class_id'),
            'section_id' => (int) $this->input->post('target_section_id'),
            'subject_id' => (int) $this->input->post('target_subject_id'),
        ));
        return $this->output->set_status_header($result['success'] ? 200 : 403)
            ->set_content_type('application/json')->set_output(json_encode(array(
                'status' => $result['success'] ? 1 : 0,
                'message' => $result['message'],
                'copied' => $result['copied'],
            )));
    }

    public function delete($id)
    {
        if (!$this->rbac->hasPrivilege('question_bank', 'can_delete')) {
            access_denied();
        }
        $id = (int) $id;
        if (!$this->question_model->canAccessQuestion($id, null, 'content')) {
            access_denied();
        }
        $deletion = $this->question_model->deleteUnassigned(array($id));
        if (empty($deletion['deleted_ids'])) {
            $this->session->set_flashdata('msg', '<div class="alert alert-danger">This question is assigned to an online assessment and cannot be deleted.</div>');
            redirect('admin/question', 'refresh');
            return;
        }
        redirect('admin/question', 'refresh');
    }

    public function getimages()
    {
        if (!$this->rbac->hasPrivilege('question_bank', 'can_view')) {
            access_denied();
        }

        $keyword         = "";
        $page            = $this->input->post('page');
        $keyword         = $this->input->post('query');
        $per_page_record = 12;

        if ($page > 1) {
            $start = (($page - 1) * $per_page_record);
            $page  = $page;
        } else {
            $start = 0;
        }

        $file_type = "Image";

        $result       = $this->cms_media_model->fetch_details($per_page_record, $start, $keyword, $file_type);
        $result_count = $this->cms_media_model->count_all($keyword, $file_type);

        $data['result']       = $result;
        $data['result_count'] = $result_count;
        $data['pagination']   = $this->getpagination($result_count, $per_page_record, $page);

        $page = $this->load->view('admin/question/_getimages', $data, true);
        echo json_encode(array('page' => $page, 'count' => $data['result_count'], 'pagination' => $data['pagination']));
    }

    public function getpagination($total_data, $limit, $page)
    {
        $output = "";
        $output .= '<ul class="pagination">';

        $total_links   = ceil($total_data / $limit);
        $previous_link = '';
        $next_link     = '';
        $page_link     = '';
 
        $page_array = array();
        if ($total_links > 4) {
            if ($page < 5) {
                for ($count = 1; $count <= 5; $count++) {
                    $page_array[] = $count;
                }
                $page_array[] = '...';
                $page_array[] = $total_links;
            } else {
                $end_limit = $total_links - 5;
                if ($page > $end_limit) {
                    $page_array[] = 1;
                    $page_array[] = '...';
                    for ($count = $end_limit; $count <= $total_links; $count++) {
                        $page_array[] = $count;
                    }
                } else {
                    $page_array[] = 1;
                    $page_array[] = '...';
                    for ($count = $page - 1; $count <= $page + 1; $count++) {
                        $page_array[] = $count;
                    }
                    $page_array[] = '...';
                    $page_array[] = $total_links;
                }
            }
        } else {

            for ($count = 1; $count <= $total_links; $count++) {
                $page_array[] = $count;
            }
        }

        for ($count = 0; $count < count($page_array); $count++) {
            if ($page == $page_array[$count]) {
                $page_link .= '
    <li class="page-item active">
      <a class="page-link" href="#">' . $page_array[$count] . ' <span class="sr-only">(current)</span></a>
    </li>
    ';

                $previous_id = $page_array[$count] - 1;
                if ($previous_id > 0) {
                    $previous_link = '<li class="page-item"><a class="page-link" href="javascript:void(0)" data-page_number="' . $previous_id . '">Previous</a></li>';
                } else {
                    $previous_link = '
      <li class="page-item disabled">
        <a class="page-link" href="#">Previous</a>
      </li>
      ';
                }
                $next_id = $page_array[$count] + 1;
                if ($next_id >= $total_links) {
                    $next_link = '
      <li class="page-item disabled">
        <a class="page-link" href="#">Next</a>
      </li>
        ';
                } else {
                    $next_link = '<li class="page-item"><a class="page-link" href="javascript:void(0)" data-page_number="' . $next_id . '">Next</a></li>';
                }
            } else {
                if ($page_array[$count] == '...') {
                    $page_link .= '
      <li class="page-item disabled">
          <a class="page-link" href="#">...</a>
      </li>
      ';
                } else {
                    $page_link .= '
      <li class="page-item"><a class="page-link" href="javascript:void(0)" data-page_number="' . $page_array[$count] . '">' . $page_array[$count] . '</a></li>
      ';
                }
            }
        }

        $output .= $previous_link . $page_link . $next_link;
        $output .= '</ul>';

        return $output;
    }

 
    public function getDatatable(){
        if (!$this->rbac->hasPrivilege('question_bank', 'can_view')) {
            access_denied();
        }
        $question_type      = question_definition_types();
        $legacy_types       = $this->config->item('question_type');
        $filters = array(
            'term' => $this->validTermOrEmpty($this->input->post('term')),
            'class_id' => (int) $this->input->post('class_id') ?: null,
            'section_id' => (int) $this->input->post('section_id') ?: null,
            'subject_id' => (int) $this->input->post('subject_id') ?: null,
            'question_type' => trim((string) $this->input->post('question_type')),
            'keyword' => trim((string) $this->input->post('keyword')),
        );
        $question_dt = $this->question_model->getAllRecord($filters);

        $question_dt = json_decode($question_dt);
        $dt_data = array();

        if (!empty($question_dt->data)) {
            foreach ($question_dt->data as $key => $value) {

                $delete="'".$this->lang->line("delete_confirm")."'";
                $delete_title="'".$this->lang->line("delete")."'";
                $row = array();
          
                $can_modify = $this->question_model->canAccessQuestion((int) $value->id, null, 'content');
                $row[] = $can_modify && $this->rbac->hasPrivilege('question_bank', 'can_delete')
                    ? "<input type='checkbox' name='question_".$value->id."' data-question-id='".$value->id."' value='".$value->id."'>"
                    : '';
                $row[] = $value->id;
                $row[] = html_escape(strtoupper($value->term)) . ' Term';
                $row[] = html_escape($value->class_name);
                $row[] = (int) $value->section_id === 0
                    ? '<span class="label label-default">All arms (legacy)</span>'
                    : html_escape($value->section_name);
                $row[] = html_escape($value->name);
                $passage_title = question_definition_passage_title(question_definition_decode($value->definition_json));
                $type_label = isset($question_type[$value->question_type]) ? $question_type[$value->question_type]
                    : (isset($legacy_types[$value->question_type]) ? $legacy_types[$value->question_type] : $value->question_type);
                $row[] = ($passage_title !== '' ? '<span class="label label-info question-passage-tag">' . html_escape($passage_title) . '</span> ' : '')
                    . html_escape($type_label);
                $row[] = readmorelink($value->question,site_url('admin/question/read/'.$value->id));
                $actions = array();
                $actions[] = '<a target="_blank" href="' . site_url('admin/question/read/' . $value->id) . '" class="btn btn-default btn-xs" data-toggle="tooltip" title="' . html_escape($this->lang->line('view')) . '"><i class="fa fa-eye"></i></a>';
                if ($can_modify && $this->rbac->hasPrivilege('question_bank', 'can_edit')) {
                    $actions[] = '<button type="button" data-placement="left" class="btn btn-default btn-xs question-btn-edit" data-toggle="tooltip" data-recordid="' . (int) $value->id . '" title="' . html_escape($this->lang->line('edit')) . '"><i class="fa fa-pencil"></i></button>';
                }
                if ($can_modify && $this->rbac->hasPrivilege('question_bank', 'can_delete')) {
                    $actions[] = '<a data-placement="left" href="' . base_url() . 'admin/question/delete/' . (int) $value->id . '" class="btn btn-default btn-xs" data-toggle="tooltip" title=' . $delete_title . ' onclick="return confirm(' . $delete . ')"><i class="fa fa-remove"></i></a>';
                }
                $row[] = '<span class="question-bank-row-actions">' . implode(' ', $actions) . '</span>';
                // The model query already applies exact teacher/session/class-arm/subject
                // scope, so pagination totals and visible rows stay consistent.
                $dt_data[] = $row;
            } 
        }

        $json_data = array(
            "draw" => intval($question_dt->draw),
            "recordsTotal" => intval($question_dt->recordsTotal),
            "recordsFiltered" => intval($question_dt->recordsFiltered),
            "data" => $dt_data,
        );
        echo json_encode($json_data);
    }

    private function currentTerm()
    {
        $term = strtolower(trim((string) $this->setting_model->getCurrentTerm()));
        return in_array($term, array('1st', '2nd', '3rd'), true) ? $term : '1st';
    }

    private function validTermOrEmpty($term)
    {
        $term = strtolower(trim((string) $term));
        return in_array($term, array('1st', '2nd', '3rd'), true) ? $term : '';
    }

    private function sessionExists($session_id)
    {
        return (int) $session_id > 0
            && $this->db->where('id', (int) $session_id)->count_all_results('sessions') === 1;
    }

  

}
