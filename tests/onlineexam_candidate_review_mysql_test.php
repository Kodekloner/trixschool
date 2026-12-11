<?php
/** Real-model integration test; requires an EMPTY, isolated local test database. */
$socket = getenv('ONLINEEXAM_REVIEW_TEST_SOCKET');
$database = getenv('ONLINEEXAM_REVIEW_TEST_DATABASE');
if (!$socket || !$database) {
    echo "candidate review MySQL tests skipped; set ONLINEEXAM_REVIEW_TEST_SOCKET and ONLINEEXAM_REVIEW_TEST_DATABASE\n";
    exit(0);
}
if ($socket[0] !== '/' || !preg_match('/^[a-zA-Z0-9_]*test[a-zA-Z0-9_]*$/', $database)) {
    throw new RuntimeException('Use a local socket and a dedicated database name containing test.');
}
define('BASEPATH', __DIR__ . '/../system/');
define('APPPATH', __DIR__ . '/../application/');
define('ENVIRONMENT', 'testing');
define('INSERT_RECORD_CONSTANT', 'Insert');
define('UPDATE_RECORD_CONSTANT', 'Update');
function log_message($level, $message) {}
function is_php($version) { return version_compare(PHP_VERSION, $version, '>='); }
function show_error($message) { throw new RuntimeException(is_array($message) ? implode('; ', $message) : $message); }
function review_assert($condition, $message) { if (!$condition) { throw new RuntimeException($message); } }
function config_item($key) { return $key === 'subclass_prefix' ? 'MY_' : false; }

class CI_Model {
    public function __construct() {}
    public function __get($name) { return isset($GLOBALS['review_services'][$name]) ? $GLOBALS['review_services'][$name] : null; }
    public function __isset($name) { return isset($GLOBALS['review_services'][$name]); }
}
class CI_Migration extends CI_Model {}
class MY_model extends CI_Model { public function log($message, $record_id = null, $action = null) {} }
class ReviewTestSettings {
    public function getCurrentSession() { return 1; }
    public function getSetting() { return (object) array('class_teacher'=>'yes','my_question'=>'1'); }
}
class ReviewTestCustomlib {
    public $staff_id = 10;
    public function getUserData() { return array('role_id'=>2); }
    public function getStaffID() { return $this->staff_id; }
}
class ReviewTestSession {
    public function userdata($key) {
        return $key === 'admin' ? array('roles'=>array('Teacher'=>2)) : null;
    }
}
class ReviewTestInput { public function ip_address() { return '127.0.0.1'; } }
class ReviewTestLoader {
    public function helper($name) { require_once APPPATH . 'helpers/' . $name . '_helper.php'; }
    public function library($name) {
        if (!isset($GLOBALS['review_services'][$name])) {
            require_once APPPATH . 'libraries/' . ucfirst($name) . '.php';
            $GLOBALS['review_services'][$name] = new $name();
        }
    }
    public function model($name) {
        if (is_array($name)) { foreach ($name as $item) { $this->model($item); } return; }
        if (!isset($GLOBALS['review_services'][$name])) {
            require_once APPPATH . 'models/' . ucfirst($name) . '.php';
            $GLOBALS['review_services'][$name] = new $name();
        }
    }
}
require_once BASEPATH . 'database/DB.php';
$db = DB(array('hostname' => $socket, 'username' => 'root', 'password' => '', 'database' => $database,
    'dbdriver' => 'mysqli', 'db_debug' => true, 'char_set' => 'utf8mb4', 'dbcollat' => 'utf8mb4_unicode_ci'), true);
review_assert($db->query('SHOW TABLES')->num_rows() === 0, 'The test database must be empty; existing tables will not be changed.');
$GLOBALS['review_services'] = array('db' => $db, 'load' => new ReviewTestLoader(), 'setting_model' => new ReviewTestSettings(),
    'customlib' => new ReviewTestCustomlib(), 'input' => new ReviewTestInput(), 'session' => new ReviewTestSession());
require_once BASEPATH . 'database/DB_forge.php';
require_once BASEPATH . 'database/drivers/mysqli/mysqli_forge.php';
$GLOBALS['review_services']['dbforge'] = new CI_DB_mysqli_forge($db);

// Reuse actual published v128 table definitions rather than approximating them.
$migration = file_get_contents(APPPATH . 'migrations/128_localize_online_examination.php');
preg_match_all('/CREATE TABLE `([^`]+)` \((.*?)\) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4/s', $migration, $matches);
foreach ($matches[0] as $statement) { $db->query($statement); }
// Migration 135 adds the origin metadata used by score reversal.
$db->query("ALTER TABLE onlineexam_result_sync
    ADD previous_metadata_json LONGTEXT NULL, ADD applied_metadata_json LONGTEXT NULL");
$db->query("CREATE TABLE onlineexam (id INT AUTO_INCREMENT PRIMARY KEY, workflow_version INT, revision INT, session_id INT, class_id INT, subject_id INT,
    term VARCHAR(20), purpose VARCHAR(24), result_adapter VARCHAR(32), target_component VARCHAR(20), target_max_score DECIMAL(10,2),
    lifecycle_status VARCHAR(24), frozen_at DATETIME, exam_from DATETIME, exam_to DATETIME, is_active INT, is_random_question INT DEFAULT 0,
    is_neg_marking INT DEFAULT 0, lifecycle_checked_at DATETIME NULL, exam VARCHAR(100) DEFAULT 'Test assessment', duration TIME DEFAULT '00:30:00',
    attempt INT NOT NULL DEFAULT 1, result_config_snapshot LONGTEXT NULL, published_at DATETIME NULL)");
$db->query("CREATE TABLE onlineexam_students (id INT AUTO_INCREMENT PRIMARY KEY, onlineexam_id INT, student_session_id INT,
    candidate_status VARCHAR(24) DEFAULT 'assigned', is_attempted INT DEFAULT 0, UNIQUE KEY candidate (onlineexam_id,student_session_id))");
$db->query("CREATE TABLE students (id INT PRIMARY KEY, is_active VARCHAR(10), firstname VARCHAR(30) DEFAULT 'Test', middlename VARCHAR(30) DEFAULT '', lastname VARCHAR(30) DEFAULT 'Student', admission_no VARCHAR(30) DEFAULT '')");
$db->query("CREATE TABLE student_session (id INT PRIMARY KEY, student_id INT, session_id INT, class_id INT, section_id INT)");
$db->query("CREATE TABLE onlineexam_questions (id INT AUTO_INCREMENT PRIMARY KEY, onlineexam_id INT NULL, paper_id INT NULL, question_id INT NULL,
    paper_section_id INT NULL, display_order INT DEFAULT 0, is_compulsory TINYINT DEFAULT 0, authoring_json LONGTEXT NULL,
    marking_scheme LONGTEXT NULL, marks DECIMAL(10,2) DEFAULT 1, neg_marks DECIMAL(10,2) DEFAULT 0)");
require_once __DIR__ . '/../helper/standard_score_helper.php';
$component_columns = implode(', ', array_map(function ($component) {
    return $component . ' FLOAT NOT NULL DEFAULT 0';
}, Standard_score::COMPONENTS));
$db->query("CREATE TABLE score (ID INT AUTO_INCREMENT PRIMARY KEY, StudentID INT, ClassID INT, SectionID INT, SubjectID INT,
    Session VARCHAR(20), Term VARCHAR(20), " . $component_columns . ')');
$all_school_sql = file_get_contents(__DIR__ . '/../docs/all_school_database_migrations.sql');
$migration_146_start = strpos($all_school_sql, '-- Migration 146: distinguish unentered Compute Result components from grades.');
review_assert($migration_146_start !== false, 'The all-school SQL must include migration 146.');
$next_migration = preg_match('/^-- Migration [0-9]+:/m', $all_school_sql, $match, PREG_OFFSET_CAPTURE, $migration_146_start + 1)
    ? $match[0][1] : strlen($all_school_sql);
$migration_146_sql = substr($all_school_sql, $migration_146_start, $next_migration - $migration_146_start);
foreach (array(1, 2) as $run) {
    $db->conn_id->multi_query($migration_146_sql);
    do { if ($result = $db->conn_id->store_result()) { $result->free(); } } while ($db->conn_id->more_results() && $db->conn_id->next_result());
}
review_assert(Standard_score::hasUnenteredComponents($db->conn_id), 'The score provenance migration must be rerunnable.');
$db->query("CREATE TABLE subjects (id INT PRIMARY KEY, name VARCHAR(100), code VARCHAR(10))");
$db->query("CREATE TABLE classes (id INT PRIMARY KEY, class VARCHAR(100))");
$db->query("CREATE TABLE sections (id INT PRIMARY KEY, section VARCHAR(30))");
$db->query("CREATE TABLE class_sections (id INT PRIMARY KEY, class_id INT, section_id INT)");
$db->query("CREATE TABLE class_teacher (id INT AUTO_INCREMENT PRIMARY KEY, class_id INT, staff_id INT, section_id INT, session_id INT)");
$db->query("CREATE TABLE teacher_subjects (id INT AUTO_INCREMENT PRIMARY KEY, teacher_id INT, subject_id INT, session_id INT, class_section_id INT)");
$db->query("CREATE TABLE subjecttables (id INT AUTO_INCREMENT PRIMARY KEY, day VARCHAR(20), class_id INT, section_id INT,
    subject_group_id INT, subject_group_subject_id INT, staff_id INT, session_id INT)");
$db->query("CREATE TABLE subject_timetable (id INT AUTO_INCREMENT PRIMARY KEY, day VARCHAR(20), class_id INT, section_id INT,
    subject_group_id INT, subject_group_subject_id INT, staff_id INT, session_id INT)");
$db->query("CREATE TABLE subject_group_class_sections (id INT AUTO_INCREMENT PRIMARY KEY, subject_group_id INT, class_section_id INT, session_id INT)");
$db->query("CREATE TABLE subject_group_subjects (id INT AUTO_INCREMENT PRIMARY KEY, subject_group_id INT, subject_id INT, session_id INT)");
$db->query("CREATE TABLE subject_groups (id INT PRIMARY KEY, session_id INT)");
$db->query("CREATE TABLE sessions (id INT PRIMARY KEY, session VARCHAR(30))");
$db->query("CREATE TABLE sch_settings (id INT PRIMARY KEY, session_id INT, term VARCHAR(10))");
$db->query("CREATE TABLE roles (id INT PRIMARY KEY, name VARCHAR(100))");
$db->query("CREATE TABLE permission_category (id INT PRIMARY KEY, short_code VARCHAR(100))");
$db->query("CREATE TABLE roles_permissions (id INT AUTO_INCREMENT PRIMARY KEY, role_id INT, perm_cat_id INT, can_view INT, can_add INT, can_edit INT, can_delete INT, created_at DATETIME)");
$db->query("CREATE TABLE questions (id INT AUTO_INCREMENT PRIMARY KEY, staff_id INT NULL, subject_id INT NULL,
    question_type VARCHAR(100) NOT NULL, class_id INT NOT NULL, section_id INT NOT NULL, class_section_id INT NULL,
    question TEXT NULL, opt_a TEXT NULL, opt_b TEXT NULL, opt_c TEXT NULL, opt_d TEXT NULL, opt_e TEXT NULL,
    correct TEXT NULL, created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP, updated_at DATE NULL)");
$db->query("CREATE TABLE question_options (id INT AUTO_INCREMENT PRIMARY KEY, question_id INT NOT NULL, `option` TEXT NOT NULL, created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP)");
$db->query("CREATE TABLE question_answers (id INT AUTO_INCREMENT PRIMARY KEY, question_id INT NOT NULL, option_id INT NOT NULL, created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP)");
$db->query("INSERT INTO sessions VALUES (1,'2025/2026'),(2,'2024/2025')");
$db->query("INSERT INTO sch_settings VALUES (1,1,'1st')");
$db->query("INSERT INTO roles VALUES (1,'Admin'),(2,'Teacher'),(8,'Head Teacher'),(9,'Principal')");
$db->query("INSERT INTO permission_category VALUES (1,'question_bank'),(2,'import_question'),(3,'online_examination'),(4,'add_questions_in_exam'),(5,'online_assign_view_student')");
$db->query("INSERT INTO onlineexam_questions (id,is_compulsory) VALUES (1,0)");
$fixture_time = date('Y-m-d H:i:s');
$db->insert('onlineexam', array('id'=>98,'workflow_version'=>2,'revision'=>1,'target_max_score'=>20,
    'lifecycle_status'=>'published','frozen_at'=>$fixture_time));
$db->insert('onlineexam', array('id'=>99,'workflow_version'=>2,'revision'=>1,'target_max_score'=>20,
    'lifecycle_status'=>'draft','frozen_at'=>null));
foreach (array(98, 99) as $fixture_exam_id) {
    $db->insert('onlineexam_papers', array('onlineexam_id'=>$fixture_exam_id,'title'=>'Migration fixture',
        'paper_type'=>'objective','delivery_mode'=>'cbt','duration_minutes'=>30,'raw_max_score'=>50,
        'contribution_score'=>100,'created_at'=>$fixture_time,'updated_at'=>$fixture_time));
}
require_once APPPATH . 'migrations/137_onlineexam_candidate_paper_review.php';
$upgrade = new Migration_Onlineexam_candidate_paper_review();
$upgrade->up();
$upgrade->up();
review_assert((int) $db->get('onlineexam_questions')->row()->is_compulsory === 0, 'Migration must preserve existing optional assignment rules.');
$db->insert('onlineexam_questions', array('id'=>2));
review_assert((int) $db->where('id',2)->get('onlineexam_questions')->row()->is_compulsory === 1, 'New assignments must default to compulsory after migration.');
review_assert((float) $db->where('onlineexam_id',99)->get('onlineexam_papers')->row()->raw_max_score === 20.0, 'An editable draft paper must inherit the selected component maximum.');
review_assert((float) $db->where('onlineexam_id',98)->get('onlineexam_papers')->row()->raw_max_score === 50.0, 'Migration must not rewrite a published paper maximum.');
$db->where_in('onlineexam_id', array(98, 99))->delete('onlineexam_papers');
$db->where_in('id', array(98, 99))->delete('onlineexam');
// Run the isolated phpMyAdmin bundle section twice as well as the framework migration.
$migration_137_start = strpos($all_school_sql, '-- SchoolLift Online Examination: candidate paper review (migration 137).');
$migration_138_start = strpos($all_school_sql, '-- SchoolLift Online Examination: one subject-paper academic slot (migration 138).');
$migration_139_start = strpos($all_school_sql, '-- SchoolLift Question Bank: session/term scope and assignment authorization');
review_assert($migration_137_start !== false && $migration_138_start > $migration_137_start && $migration_139_start > $migration_138_start, 'The all-school SQL must contain ordered migration 137, 138 and 139 sections.');
$migration_137_sql = substr($all_school_sql, $migration_137_start, $migration_138_start - $migration_137_start);
foreach (array(1, 2) as $run) {
    $db->conn_id->multi_query($migration_137_sql);
    do { if ($result = $db->conn_id->store_result()) { $result->free(); } } while ($db->conn_id->more_results() && $db->conn_id->next_result());
}
require_once APPPATH . 'migrations/138_onlineexam_single_subject_slots.php';
$slot_upgrade = new Migration_Onlineexam_single_subject_slots();
$slot_upgrade->up();
$slot_upgrade->up();
review_assert($db->table_exists('onlineexam_academic_slots'), 'Migration 138 must install the academic-slot table.');
$migration_138_sql = substr($all_school_sql, $migration_138_start, $migration_139_start - $migration_138_start);
foreach (array(1, 2) as $run) {
    $db->conn_id->multi_query($migration_138_sql);
    do { if ($result = $db->conn_id->store_result()) { $result->free(); } } while ($db->conn_id->more_results() && $db->conn_id->next_result());
}
$GLOBALS['review_services']['load']->model('onlineexamoperations_model');
$GLOBALS['review_services']['load']->model('onlineexamattempt_model');
$GLOBALS['review_services']['load']->model('onlineexamworkflow_model');
$GLOBALS['review_services']['load']->model('onlineexamresultsync_model');
$GLOBALS['review_services']['load']->model('onlineexamreview_model');
$operations = $GLOBALS['review_services']['onlineexamoperations_model'];
$attempts = $GLOBALS['review_services']['onlineexamattempt_model'];
$workflow = $GLOBALS['review_services']['onlineexamworkflow_model'];
$sync = $GLOBALS['review_services']['onlineexamresultsync_model'];
$review = $GLOBALS['review_services']['onlineexamreview_model'];
$legacy = $GLOBALS['review_services']['onlineexam_model'];
$recovery_rule = new ReflectionMethod(Onlineexamoperations_model::class, 'candidatePaperRecoveryError');
$recovery_rule->setAccessible(true);
$answer_any_context = array(
    'attempt_paper' => array('status'=>'submitted','completion_source'=>'timed_out','deadline_at'=>'2026-09-07 10:00:00','submitted_at'=>'2026-09-07 10:00:01'),
    'paper' => array('sections'=>array(array('id'=>7,'answer_rule'=>'answer_any','answer_count'=>1))),
    'answers' => array(
        array('paper_section_id'=>7,'is_compulsory'=>0,'is_answered'=>1),
        array('paper_section_id'=>7,'is_compulsory'=>0,'is_answered'=>0),
    ),
    'question_count' => 2,
);
review_assert($recovery_rule->invoke($operations,$answer_any_context) !== null, 'A satisfied answer-any timeout must not be reopened as incomplete.');
$answer_any_context['answers'][0]['is_answered'] = 0;
review_assert($recovery_rule->invoke($operations,$answer_any_context) === null, 'An unfinished answer-any timeout remains recoverable.');
$now = date('Y-m-d H:i:s');
$past = date('Y-m-d H:i:s', time() - 7200);
$close = date('Y-m-d H:i:s', time() - 3600);
$db->insert('onlineexam', array('id'=>1,'workflow_version'=>2,'revision'=>1,'session_id'=>1,'class_id'=>1,'subject_id'=>1,'term'=>'1st',
    'purpose'=>'ca','result_adapter'=>'standard_component','target_component'=>'ca1','target_max_score'=>20,'lifecycle_status'=>'marking',
    'frozen_at'=>$past,'exam_from'=>$past,'exam_to'=>$close,'is_active'=>1));
$db->insert('onlineexam_class_sections', array('onlineexam_id'=>1,'section_id'=>1,'created_at'=>$past));
$slot_upgrade->up();
review_assert($db->where('onlineexam_id',1)->where('section_id',1)->count_all_results('onlineexam_academic_slots') === 1, 'Migration 138 must backfill a published assessment slot idempotently.');
$db->query("INSERT INTO subjects VALUES (1,'Science','SCI'),(2,'English','ENG'),(3,'Previous session','OLD')");
$db->query("INSERT INTO classes VALUES (1,'Primary 1'),(2,'Primary 2')");
$db->query("INSERT INTO sections VALUES (1,'A'),(2,'B')");
$db->query("INSERT INTO class_sections VALUES (1,1,1),(2,1,2)");
$db->query("INSERT INTO subject_group_class_sections(subject_group_id,class_section_id,session_id) VALUES (1,1,1),(2,2,1),(3,1,2)");
$db->query("INSERT INTO subject_groups(id,session_id) VALUES (1,1),(2,1),(3,2)");
$db->query("INSERT INTO subject_group_subjects(subject_group_id,subject_id,session_id) VALUES (1,1,1),(2,2,1),(3,3,2),(1,3,2)");
$db->query("INSERT INTO teacher_subjects(teacher_id,subject_id,session_id,class_section_id) VALUES (10,1,1,1),(10,2,2,2),(11,2,1,2)");
$db->query("INSERT INTO subjecttables(day,class_id,section_id,subject_group_id,subject_group_subject_id,staff_id,session_id)
    VALUES ('Monday',1,2,2,2,10,1)");
$db->query("INSERT INTO subject_timetable(day,class_id,section_id,subject_group_id,subject_group_subject_id,staff_id,session_id)
    VALUES ('Tuesday',1,1,1,1,10,1)");
$academic_access = $GLOBALS['review_services']['academicaccess_model'];
$partial_scope = $academic_access->assessmentCapabilities(array(
    'session_id'=>1, 'class_id'=>1, 'subject_id'=>1,
), array(1,2));
review_assert($partial_scope['view_sections'] === array(1)
    && $partial_scope['content_sections'] === array(1)
    && $partial_scope['can_view'] && !$partial_scope['can_manage_content'],
    'A subject teacher must be able to view their arm of a multi-arm assessment without gaining assessment-wide mutation rights.');
$choices = $legacy->getWorkflowAcademicChoices(1,1,'1st',1);
review_assert(array_column($choices['subjects'],'id') === array(2,1), 'Subjects must be filtered by both curriculum session records.');
review_assert(array_column($choices['sections'],'id') === array(1), 'Class arms must be filtered by the chosen subject.');
$db->query("INSERT INTO subject_group_class_sections(subject_group_id,class_section_id,session_id) VALUES (99,1,1)");
$db->query("INSERT INTO subject_group_subjects(subject_group_id,subject_id,session_id) VALUES (99,1,1),(99,3,1)");
review_assert(array_column($legacy->getWorkflowAcademicChoices(1,1,'1st',1)['subjects'],'id') === array(2,1),
    'An orphaned group must not add a subject or repeat an active subject.');
review_assert(!$legacy->subjectIsAssignedToAcademicScope(1, array(1), 3, 1), 'A deleted group must not qualify as a result destination.');
$db->where('subject_group_id', 99)->delete('subject_group_subjects');
$db->where('subject_group_id', 99)->delete('subject_group_class_sections');
$choices = $legacy->getWorkflowAcademicChoices(1,1,'2nd',1,10);
review_assert(array_column($choices['subjects'],'id') === array(2,1), 'Direct and timetable assignments in the selected session must both grant exact subject access.');
review_assert(array_column($legacy->getWorkflowAcademicChoices(1,1,'2nd',2,10)['sections'],'id') === array(2), 'A timetable assignment must expose only its exact class arm.');
review_assert(array_column($legacy->getWorkflowClassChoices(1,10),'id') === array(1), 'Teachers must see only classes with an assignment in the selected session.');
review_assert($legacy->getWorkflowAcademicChoices(1,1,'4th',1)['subjects'] === array(), 'Invalid terms must be rejected.');

// Migration 139 derives legacy contexts, clones dynamic answers correctly and
// remains rerunnable through both deployment paths.
$db->query("INSERT INTO questions (id,staff_id,subject_id,question_type,class_id,section_id,class_section_id,question,correct)
    VALUES (1,10,1,'singlechoice',1,1,1,'Science one','opt_a'),
           (2,10,2,'singlechoice',1,2,2,'English previous','opt_a'),
           (3,10,1,'singlechoice',1,2,2,'Science class-teacher view','opt_a'),
           (4,11,1,'singlechoice',1,0,NULL,'Legacy all arms','opt_a'),
           (5,10,1,'multichoice',1,1,1,'Shared across sessions',''),
           (6,10,2,'singlechoice',1,2,2,'English timetable assignment','opt_a')");
$db->query("INSERT INTO question_options (id,question_id,`option`) VALUES (51,5,'Alpha'),(52,5,'Beta')");
$db->query("INSERT INTO question_answers (question_id,option_id) VALUES (5,52)");
$db->insert('onlineexam_question_definitions', array('question_id'=>5,'definition_version'=>1,
    'definition_json'=>'{"question_type":"multichoice"}','created_by'=>10,'created_at'=>$now,'updated_at'=>$now));
foreach (array(
    array('id'=>95,'session_id'=>2,'term'=>'2nd','subject_id'=>2),
    array('id'=>96,'session_id'=>1,'term'=>'1st','subject_id'=>1),
    array('id'=>97,'session_id'=>2,'term'=>'2nd','subject_id'=>1),
) as $legacy_exam) {
    $db->insert('onlineexam', array_merge($legacy_exam, array('workflow_version'=>2,'revision'=>1,'class_id'=>1,
        'purpose'=>'ca','result_adapter'=>'standard_component','target_component'=>'ca1','target_max_score'=>20,
        'lifecycle_status'=>'draft','is_active'=>0)));
}
$db->query("INSERT INTO onlineexam_questions (id,onlineexam_id,question_id) VALUES (9,95,2),(10,96,5),(11,97,5)");
require_once APPPATH . 'migrations/139_session_scope_question_bank.php';
$question_upgrade = new Migration_Session_scope_question_bank();
$question_upgrade->up();
$question_upgrade->up();
review_assert($db->where('context_root_id',5)->count_all_results('questions') === 2, 'A multi-session legacy question must have one source per session/term context.');
$shared_sources = $db->where('context_root_id',5)->order_by('session_id')->get('questions')->result_array();
foreach ($shared_sources as $shared_source) {
    $options = $db->where('question_id',(int)$shared_source['id'])->order_by('id')->get('question_options')->result_array();
    $answer = $db->where('question_id',(int)$shared_source['id'])->get('question_answers')->row_array();
    review_assert(count($options) === 2 && (int)$answer['option_id'] === (int)$options[1]['id'], 'Copied dynamic answers must reference the copied option IDs.');
}
$next_migration = preg_match('/^-- Migration [0-9]+:/m', $all_school_sql, $match, PREG_OFFSET_CAPTURE, $migration_139_start)
    ? $match[0][1] : strlen($all_school_sql);
$migration_139_sql = substr($all_school_sql, $migration_139_start, $next_migration - $migration_139_start);
foreach (array(1, 2) as $run) {
    review_assert($db->conn_id->multi_query($migration_139_sql), 'The all-school migration 139 SQL must start successfully.');
    do { if ($result = $db->conn_id->store_result()) { $result->free(); } } while ($db->conn_id->more_results() && $db->conn_id->next_result());
    review_assert(!$db->conn_id->errno, 'The all-school migration 139 SQL must be rerunnable: ' . $db->conn_id->error);
}
review_assert($db->where('context_root_id',5)->count_all_results('questions') === 2, 'Rerunning migration 139 must not duplicate contextual source rows.');
review_assert($db->where('role_id',2)->count_all_results('roles_permissions') === 5, 'Migration 139 must seed the Teacher RBAC gates exactly once.');
$db->where_in('id', array(9,10,11))->delete('onlineexam_questions');
$db->where_in('id', array(95,96,97))->delete('onlineexam');

// The shared policy gives class teachers view/candidate scope across their arm,
// while content and marks still require an exact recognized subject assignment.
$db->query("INSERT INTO class_teacher(class_id,staff_id,section_id,session_id) VALUES (1,10,2,1)");
$class_teacher_scope = $academic_access->assessmentCapabilities(array(
    'session_id'=>1, 'class_id'=>1, 'subject_id'=>1,
), array(1,2));
review_assert($class_teacher_scope['view_sections'] === array(1,2)
    && $class_teacher_scope['content_sections'] === array(1)
    && !$class_teacher_scope['can_manage_content'],
    'Class-teacher visibility in another arm must remain read-only without the exact subject assignment.');
require_once APPPATH . 'models/Question_model.php';
$question_bank = new Question_model();
review_assert($question_bank->canAccessQuestionScope(1,1,1), 'A teacher must access their assigned subject and arm.');
review_assert(!$question_bank->canAccessQuestionScope(1,2,1), 'An assignment in another arm must not grant access here.');
review_assert($question_bank->canAccessQuestionScope(1,2,2), 'A subjecttables timetable assignment must grant its exact subject and arm.');
review_assert(!$question_bank->canAccessQuestionScope(1,1,2), 'A timetable assignment in another arm must not grant access here.');
review_assert($question_bank->canAccessQuestion(1) && !$question_bank->canAccessQuestion(2) && $question_bank->canAccessQuestion(3), 'Question reads must combine subject-teacher scope with class-teacher arm viewing.');
review_assert(!$question_bank->canAccessQuestion(3,null,'content'), 'Class-teacher visibility must not grant question editing without the subject assignment.');
review_assert($question_bank->canAccessQuestion(2,2), 'Assessment authoring must evaluate the teaching assignment in that assessment\'s session.');
review_assert($question_bank->canAccessQuestion(4), 'A class-wide question remains reusable only when the teacher has that subject in the class.');
review_assert($question_bank->canAccessQuestion(6,null,'content'), 'A timetable-assigned current-session question must be editable by its subject teacher.');
review_assert(!$question_bank->canAccessQuestion(4,null,'content'), 'A legacy all-arm question must still require the subject assignment in every arm.');
$question_choices = $question_bank->getQuestionBankAcademicChoices(1,1);
review_assert(array_map('intval', array_column($question_choices['subjects'],'id')) === array(1)
    && array_map('intval', array_column($question_choices['sections'],'id')) === array(1,2),
    'Question Bank viewing choices must include both subject-teacher and class-teacher arms: '
        . json_encode($question_choices));
$question_write_choices = $question_bank->getQuestionBankAcademicChoices(1,1,null,'content');
review_assert(array_map('intval', array_column($question_write_choices['subjects'],'id')) === array(1)
    && array_map('intval', array_column($question_write_choices['sections'],'id')) === array(1,2),
    'Question Bank authoring choices must remain limited to exact subject assignments.');
$question_timetable_choices = $question_bank->getQuestionBankAcademicChoices(1,2,null,'content');
review_assert(array_map('intval', array_column($question_timetable_choices['subjects'],'id')) === array(2),
    'Question Bank authoring must expose the subject assigned through subjecttables.');

$future_start = date('Y-m-d H:i:s', time()+3600);
$future_end = date('Y-m-d H:i:s', time()+7200);
$draft_record = array('workflow_version'=>2,'revision'=>1,'session_id'=>1,'class_id'=>1,'subject_id'=>1,
    'term'=>'1st','purpose'=>'ca','result_adapter'=>'standard_component','target_component'=>'ca1','target_max_score'=>20,
    'lifecycle_status'=>'draft','frozen_at'=>null,'exam_from'=>$future_start,'exam_to'=>$future_end,'duration'=>'00:30:00',
    'is_active'=>0,'exam'=>'Duplicate Science CA1');
review_assert($legacy->saveWorkflow($draft_record,array(1)) === false, 'A duplicate subject/arm/component assessment must be rejected.');
review_assert(strpos($legacy->getWorkflowSaveError(),'already has an online examination') !== false, 'Duplicate slots need a useful validation message.');
$draft_record['subject_id'] = 2;
$draft_record['exam'] = 'English CA1';
$english_ca1 = $legacy->saveWorkflow($draft_record,array(1));
review_assert($english_ca1 > 0, 'A different subject may use the same class-arm component.');
$paper_data = array('onlineexam_id'=>$english_ca1,'title'=>'English','paper_type'=>'objective','delivery_mode'=>'cbt',
    'instructions'=>'','starts_at'=>$future_start,'ends_at'=>$future_end,'duration_minutes'=>30,'raw_max_score'=>999,
    'contribution_score'=>5,'display_order'=>0,'is_active'=>1);
$first_paper = $legacy->saveWorkflowPaper($paper_data);
review_assert($first_paper > 0, 'The first subject paper must be accepted.');
review_assert((float)$db->where('id',$first_paper)->get('onlineexam_papers')->row()->raw_max_score === 20.0
    && (float)$db->where('id',$first_paper)->get('onlineexam_papers')->row()->contribution_score === 100.0,
    'The one paper must inherit the component maximum and contribute 100 percent.');
review_assert($legacy->saveWorkflowPaper($paper_data) === false, 'A second paper for the same subject assessment must be rejected.');
review_assert($legacy->getWorkflowPaperSaveError() === 'Only one paper is allowed for each subject assessment.', 'The second-paper rejection needs a useful message.');
$draft_record['target_component'] = 'ca2';
$draft_record['exam'] = 'English CA2';
$english_ca2 = $legacy->saveWorkflow($draft_record,array(1));
review_assert($english_ca2 > 0, 'A different CA component for the same subject and arm must remain valid.');
$draft_record['purpose'] = 'exam';
$draft_record['target_component'] = 'exam';
$draft_record['target_max_score'] = 60;
$draft_record['exam'] = 'English Terminal Examination';
$english_exam = $legacy->saveWorkflow($draft_record,array(1));
review_assert($english_exam > 0, 'A Terminal Examination must reserve its own Exam component slot under the Term assessment type.');
review_assert($legacy->saveWorkflow($draft_record,array(1)) === false, 'A duplicate Terminal Examination for the same subject and arm must be rejected.');
review_assert(
    $legacy->removeWorkflowDraft($english_ca1)
    && $legacy->removeWorkflowDraft($english_ca2)
    && $legacy->removeWorkflowDraft($english_exam),
    'Draft cleanup must release CA and Exam academic slots.'
);

for ($id = 1; $id <= 4; $id++) {
    $db->insert('students', array('id'=>$id,'is_active'=>'yes'));
    $db->insert('student_session', array('id'=>$id,'student_id'=>$id,'session_id'=>1,'class_id'=>1,'section_id'=>$id === 4 ? 2 : 1));
}
review_assert(array_map('intval', array_column($review->sections(1,1,10),'id')) === array(1,2),
    'Online Examination Review must recognize direct and timetable subject assignments.');
$papers = array();
for ($id = 1; $id <= 2; $id++) {
    $papers[] = array('id'=>$id,'paper_type'=>'objective','delivery_mode'=>'cbt','duration_minutes'=>30,
        'raw_max_score'=>20,'contribution_score'=>50,'starts_at'=>$past,'ends_at'=>$close,'is_active'=>1,'display_order'=>$id,'title'=>'Paper '.$id,'sections'=>array());
}
$configuration = array('academic_context'=>array('session_id'=>1,'class_id'=>1,'subject_id'=>1,'term'=>'1st','section_ids'=>array(1)),
    'result'=>array('adapter'=>'standard_component','target_component'=>'ca1','target_maximum'=>20),'papers'=>$papers);
$db->insert('onlineexam_revision_snapshots', array('onlineexam_id'=>1,'revision'=>1,'configuration_json'=>json_encode($configuration),
    'checksum'=>str_repeat('a',64),'frozen_at'=>$past));
for ($id = 1; $id <= 4; $id++) {
    $db->insert('onlineexam_question_snapshots', array('id'=>$id,'onlineexam_id'=>1,'paper_id'=>$id <= 2 ? 1 : 2,'revision'=>1,
        'question_type'=>'singlechoice','question_text'=>'Choose A','options_json'=>json_encode(array('a'=>'A','b'=>'B')),
        'correct_answer_json'=>'"a"','marks'=>10,'is_compulsory'=>1,'checksum'=>str_repeat('b',64),'created_at'=>$past));
}
$scope = array('section_ids'=>array(1),'allow_assign_candidate'=>true);
$future_start = date('Y-m-d H:i:s', time()+3600);
$future_end = date('Y-m-d H:i:s', time()+7200);
$denied = $operations->rescheduleCandidatePaper(1,1,2,$future_start,$future_end,'Network disruption',10,array('section_ids'=>array(1)));
review_assert(empty($denied['success']) && $denied['code'] === 'assignment_permission_required', 'Assignment permission must be enforced in the model: ' . json_encode($denied));
review_assert($db->count_all('onlineexam_students') === 0, 'A denied action must not create an assignment.');
$wrong_arm = $operations->rescheduleCandidatePaper(1,4,2,$future_start,$future_end,'Network disruption',10,$scope);
review_assert(empty($wrong_arm['success']), 'Other class arms cannot be assigned by crafted identifiers.');
$too_short = $operations->rescheduleCandidatePaper(1,1,2,$future_start,date('Y-m-d H:i:s',strtotime($future_start)+60),'Too short',10,$scope);
review_assert(empty($too_short['success']), 'A recovery window shorter than duration must fail.');
review_assert($db->count_all('onlineexam_students') === 0 && $db->count_all('onlineexam_candidate_attempts') === 0, 'Validation rollback must include nested official attempt creation.');

$db->insert('onlineexam_students', array('onlineexam_id'=>1,'student_session_id'=>1));
$candidate_id = (int) $db->insert_id();
$prepared = $operations->ensureOfficialAttempt(1,$candidate_id,10,$scope);
review_assert(!empty($prepared['success']), 'The real model should prepare a frozen candidate attempt.');
$attempt_id = (int) $prepared['attempt']['id'];
foreach (array(1,2) as $id) {
    $db->insert('onlineexam_attempt_answers', array('attempt_id'=>$attempt_id,'question_snapshot_id'=>$id,'response_json'=>'"a"',
        'is_answered'=>1,'auto_mark'=>10,'final_mark'=>10,'marking_status'=>'auto_marked','saved_at'=>$past,'created_at'=>$past,'updated_at'=>$past));
}
$db->where('attempt_id',$attempt_id)->update('onlineexam_attempt_papers', array('status'=>'submitted','started_at'=>$past,'deadline_at'=>$close,'submitted_at'=>$now,'completion_source'=>'timed_out'));
$db->where('attempt_id',$attempt_id)->where('paper_id',1)->update('onlineexam_attempt_papers', array('submitted_at'=>$past,'completion_source'=>'submitted'));
$db->where('id',$attempt_id)->update('onlineexam_candidate_attempts',array('status'=>'submitted','submitted_at'=>$now));
review_assert(!empty($workflow->finalizeAttempt($attempt_id,10)['success']), 'Initial two-paper calculation should finalize.');
review_assert(!empty($sync->syncCompletedAttempt($attempt_id,10)['success']), 'The real result adapter should post the initial score.');
review_assert((float)$db->get('score')->row()->ca1 === 10.0, 'One full paper plus one missed paper should initially post 10/20.');
$criteria = array('session_id'=>1,'term'=>'1st','assessment_type'=>'term','class_id'=>1,'section_id'=>1,'component'=>'ca1');
$component_rows = $review->components($criteria,$scope);
review_assert(count($component_rows) === 1 && $component_rows[0]['value'] === 'ca1' && $component_rows[0]['label'] === 'CA1', 'Review components must be limited to the selected published academic context.');
$matrix = $review->overview($criteria,$scope);
review_assert(count($matrix['students']) === 3 && count($matrix['columns']) === 2, 'Review matrix should include every active enrolled student and both frozen papers.');
review_assert($matrix['cells'][1]['1_2']['key'] === 'missed' && $matrix['cells'][2]['1_1']['key'] === 'unassigned', 'Review matrix must distinguish missed papers from unassigned students.');
review_assert($review->cell(1,4,1,$scope) === false, 'Review cells must enforce candidate class-arm scope.');
review_assert(empty($review->archiveCompleted(1,10)['success']), 'An automatically finalized missed paper must block completed-assessment deletion.');
$first_before = $db->where('attempt_id',$attempt_id)->where('paper_id',1)->get('onlineexam_attempt_papers')->row_array();
$retry = $operations->rescheduleCandidatePaper(1,1,2,$future_start,$future_end,'Network disruption',10,$scope);
review_assert(!empty($retry['success']) && $retry['attempt_id'] === $attempt_id, 'Rescheduling must reuse the official attempt.');
review_assert($first_before === $db->where('attempt_id',$attempt_id)->where('paper_id',1)->get('onlineexam_attempt_papers')->row_array(), 'Rescheduling must not change completed sibling paper data.');
review_assert((float)$db->get('score')->row()->ca1 === 10.0, 'Reopening must preserve the previously owned result until correction is ready.');
$attempts->processExpiredPapers();
review_assert($db->where('attempt_id',$attempt_id)->where('paper_id',2)->get('onlineexam_attempt_papers')->row()->status === 'pending', 'Cron must not expire a future individual window.');
review_assert(empty($attempts->startPaper(1,1,2)['status']), 'A future individual window cannot start early.');
$start_now = date('Y-m-d H:i:s',time()-60);
$end_later = date('Y-m-d H:i:s',time()+3600);
review_assert(!empty($operations->rescheduleCandidatePaper(1,1,2,$start_now,$end_later,'Now invigilated',10,$scope)['success']), 'Staff may move an unstarted recovery window.');
$start = $attempts->startPaper(1,1,2);
review_assert(!empty($start['status']), 'A candidate can start their individually rescheduled paper after the original assessment closes.');
review_assert(strtotime($start['attempt_paper']->deadline_at) >= time()+1795, 'A rescheduled timer must allow the full duration.');
$expire = new ReflectionMethod(Onlineexamattempt_model::class, 'submitExpiredPaper');
$expire->setAccessible(true);
$stale_cron = $expire->invoke($attempts,1,$attempt_id,2,$start['attempt']->submission_key);
review_assert(!empty($stale_cron['skipped']), 'A cron worker holding an old selection must recheck the new deadline and skip submission.');
$saved = $attempts->saveAnswer(1,$attempt_id,3,'a',100);
review_assert(!empty($saved['status']), 'Autosave must work under the rescheduled deadline.');
$submitted = $attempts->submitPaper(1,$attempt_id,2,$start['attempt']->submission_key,array(array('question_snapshot_id'=>4,'response'=>'a','client_sequence'=>101)));
review_assert(!empty($submitted['status']) && $submitted['attempt_status']==='submitted', 'Submission must count the already-completed sibling paper as done.');
review_assert(!empty($workflow->finalizeAttempt($attempt_id,10)['success']), 'Corrected calculation should finalize.');
review_assert(!empty($sync->syncCompletedAttempt($attempt_id,10)['success']), 'Correction must post through the original adapter.');
review_assert((float)$db->get('score')->row()->ca1 === 20.0 && $db->count_all('score') === 1, 'Correction must update the same owned result row to 20/20.');
review_assert(empty($operations->rescheduleCandidatePaper(1,1,2,$start_now,$end_later,'Retry completed',10,$scope)['success']), 'A valid completed submission must not be reopened.');

// A second student has a missed assessment conducted on paper. Whole-paper
// scores must combine normally and retain the exact versioned marking source.
$manual1 = $operations->recordCandidatePaperScore(1,2,1,12,'Paper script invigilated',10,$scope);
review_assert(!empty($manual1['success']) && empty($manual1['attempt_finalized']), 'The first manual paper must wait for remaining papers.');
$manual2 = $operations->recordCandidatePaperScore(1,2,2,16,'Paper script invigilated',10,$scope);
review_assert(!empty($manual2['success']) && !empty($manual2['attempt_finalized']), 'The last manual paper should finalize automatically.');
review_assert((float)$db->where('StudentID',2)->get('score')->row()->ca1 === 14.0, 'Manual scores 12 and 16 out of 20 should post 14/20.');
$history_count = $db->count_all('onlineexam_candidate_paper_history');
$same = $operations->recordCandidatePaperScore(1,2,2,16,'Paper script invigilated',10,$scope);
review_assert(!empty($same['success']) && !empty($same['idempotent']), 'Duplicate manual entry must be idempotent.');
review_assert($db->count_all('onlineexam_candidate_paper_history') === $history_count, 'Duplicate entry must not create a second recovery history event.');
review_assert(empty($operations->recordCandidatePaperScore(1,2,2,17,'Changed completed',10,$scope)['success']), 'Completed manual paper scores cannot be silently changed.');
$db->insert('score',array('StudentID'=>3,'ClassID'=>1,'SectionID'=>1,'SubjectID'=>1,'Session'=>'1','Term'=>'1st','ca1'=>9));
$operations->recordCandidatePaperScore(1,3,1,20,'Paper script invigilated',10,$scope);
$conflict = $operations->recordCandidatePaperScore(1,3,2,20,'Paper script invigilated',10,$scope);
review_assert(!empty($conflict['requires_conflict_resolution']), 'An unrelated manual result must be held as a conflict.');
review_assert((float)$db->where('StudentID',3)->get('score')->row()->ca1 === 9.0, 'A manual result conflict must never be overwritten.');
review_assert(empty($review->archiveCompleted(1,10)['success']), 'Unrelated manual score conflicts must block completed-assessment deletion.');
$ledger = $db->where('student_session_id',3)->where('status','conflict')->order_by('id','DESC')->get('onlineexam_result_sync')->row_array();
$permission = $sync->authorizeConflictReplacement(1,$ledger['id'],10,'School confirms supervised paper replaces old manual score');
review_assert(!empty($permission['success']), 'An explicit authorized conflict resolution should be accepted.');
review_assert(!empty($sync->syncCompletedAttempt($permission['attempt_id'],10)['success']), 'Explicitly resolved manual conflicts can post through the normal adapter.');
// A fourth completed candidate models interruption after calculation commits
// but before the result adapter runs. Archiving must reconcile this safely.
$db->insert('students',array('id'=>5,'is_active'=>'yes'));
$db->insert('student_session',array('id'=>5,'student_id'=>5,'session_id'=>1,'class_id'=>1,'section_id'=>1));
$db->insert('onlineexam_students',array('onlineexam_id'=>1,'student_session_id'=>5));
$late_candidate = (int)$db->insert_id();
$late = $operations->ensureOfficialAttempt(1,$late_candidate,10,$scope);
$late_id = (int)$late['attempt']['id'];
foreach (array(1,2,3,4) as $question_id) {
    $db->insert('onlineexam_attempt_answers',array('attempt_id'=>$late_id,'question_snapshot_id'=>$question_id,'response_json'=>'"a"','is_answered'=>1,
        'auto_mark'=>10,'final_mark'=>10,'marking_status'=>'auto_marked','saved_at'=>$past,'created_at'=>$past,'updated_at'=>$past));
}
$db->where('attempt_id',$late_id)->update('onlineexam_attempt_papers',array('status'=>'submitted','submitted_at'=>$now,'completion_source'=>'submitted'));
$db->where('id',$late_id)->update('onlineexam_candidate_attempts',array('status'=>'submitted','submitted_at'=>$now));
review_assert(!empty($workflow->finalizeAttempt($late_id,10)['success']), 'Interrupted sync fixture must be fully calculated.');
review_assert($db->where('attempt_id',$late_id)->count_all_results('onlineexam_result_sync') === 0, 'Interrupted sync fixture has no posting ledger.');
$score_before_archive = $db->order_by('ID')->get('score')->result_array();
$answers_before_archive = $db->count_all('onlineexam_attempt_answers');
review_assert(!empty($review->archiveCompleted(1,10)['success']), 'After all assigned students complete and results post, assessment removal should succeed.');
review_assert($db->where('onlineexam_id',1)->count_all_results('onlineexam_academic_slots') === 0, 'Archiving a completed assessment must release its academic slot.');
review_assert($score_before_archive === $db->where('StudentID !=',5)->order_by('ID')->get('score')->result_array() && $answers_before_archive === $db->count_all('onlineexam_attempt_answers'), 'Removal must preserve posted results and answer history.');
review_assert((float)$db->where('StudentID',5)->get('score')->row()->ca1 === 20.0, 'Removal must reconcile a completed result interrupted before first sync.');
review_assert($review->overview($criteria,$scope)['columns'] === array(), 'Removed assessments must disappear from the working review matrix.');
review_assert($attempts->getCandidateContext(1,1) === null, 'Archived assessments must be hidden from candidate context.');
review_assert(empty($operations->rescheduleCandidatePaper(1,1,2,$start_now,$end_later,'Archived',10,$scope)['success']), 'Archived assessments cannot be rescheduled.');
review_assert($db->count_all('onlineexam_candidate_paper_history') >= 5, 'Recovery must retain immutable history.');
// Reuse bank questions in a grouped Theory paper, then exercise the frozen marking modes.
$db->query("CREATE TABLE assigncatoclass (ClassID INT PRIMARY KEY, ResultType VARCHAR(30), ResultSettingID INT)");
$db->query("CREATE TABLE resultsetting (ResultSettingID INT PRIMARY KEY, NumberOfCA INT, CA1Score DECIMAL(5,2), CA1Title VARCHAR(30), MidTermCaToUse VARCHAR(30))");
$db->query("INSERT INTO assigncatoclass VALUES (1,'standard',1)");
$db->query("INSERT INTO resultsetting VALUES (1,1,20,'First Test','')");
$theory_id = $legacy->saveWorkflow(array_replace($draft_record, array(
    'subject_id'=>2, 'purpose'=>'ca', 'target_component'=>'ca1', 'target_max_score'=>20,
    'exam_from'=>$start_now, 'exam_to'=>$end_later, 'exam'=>'English grouped Theory',
)), array(2));
review_assert($theory_id > 0, 'The Theory fixture must reserve its result slot.');
$theory_paper = $legacy->saveWorkflowPaper(array_replace($paper_data, array(
    'onlineexam_id'=>$theory_id, 'title'=>'Grouped Theory', 'starts_at'=>$start_now, 'ends_at'=>$end_later,
)));
review_assert($theory_paper > 0, 'The Theory fixture needs a paper.');
$passage_definition = array('version'=>1, 'presentation_type'=>'grouped_passage', 'question_type'=>'long_answer',
    'options'=>array(), 'correct_answer'=>null, 'marking_scheme'=>'Award marks for clear reasoning.',
    'response_schema'=>array('version'=>1, 'input'=>'long_answer', 'marking_mode'=>'manual'),
    'passage'=>array('group_key'=>'garden-1', 'title'=>'The School Garden', 'text'=>'Amina planted beans.'));
$source = question_definition_legacy_columns($passage_definition) + array(
    'staff_id'=>10, 'session_id'=>1, 'term'=>'1st', 'class_id'=>1, 'section_id'=>2, 'subject_id'=>2, 'question'=>'What was planted?');
$auto_question_id = $question_bank->add($source, json_encode($passage_definition));
$manual_question_id = $question_bank->add(array_replace($source, array('question'=>'Explain how you know.')), json_encode($passage_definition));
review_assert($auto_question_id > 0 && $manual_question_id > 0, 'Bank rows and their structured definitions must save together.');
require_once APPPATH . 'models/Onlineexamquestion_model.php';
$picker = new Onlineexamquestion_model();
$picker_filters = array('question_type'=>'grouped_passage','question_session_id'=>1,'question_term'=>'1st',
    'class_id'=>1,'subject'=>2,'allowed_section_ids'=>array(2),'allowed_question_types'=>array('long_answer'));
$picker_rows = $picker->getByExamID($theory_id, 1, 0, $picker_filters);
review_assert(count($picker_rows) === 1 && $picker->getCountByExamID($theory_id, $picker_filters) === 2
    && question_definition_passage_title(question_definition_decode($picker_rows[0]->definition_json)) === 'The School Garden',
    'The grouped filter and pagination must retain the passage title and academic scope.');
$copied_passage = $question_bank->copyToContext(array($auto_question_id), array(
    'session_id'=>1,'term'=>'2nd','class_id'=>1,'section_id'=>2,'subject_id'=>2,
));
$copies = $question_bank->getCopyCandidates(1, array('term'=>'2nd','question_type'=>'grouped_passage'));
review_assert(!empty($copied_passage['success']) && count($copies) === 1
    && question_definition_passage_title(question_definition_decode($copies[0]['definition_json'])) === 'The School Garden',
    'Copying a grouped question must preserve the passage metadata and honor the context filters.');
$assignment = array('onlineexam_id'=>$theory_id,'paper_id'=>$theory_paper,'marks'=>10,'neg_marks'=>0,
    'marking_scheme'=>$passage_definition['marking_scheme']);
review_assert($legacy->assignWorkflowQuestion($assignment + array('question_id'=>$manual_question_id)) > 0,
    'A bank assignment must copy the original rubric and definition.');
$override = $passage_definition;
$override['marking_override'] = 'automatic';
$override['marking_scheme'] = '';
$override['question_text'] = $source['question'];
$marking_errors = question_definition_set_marking($override['response_schema'], $override['correct_answer'],
    'automatic', array('Beans', 'Bean seeds'), '');
review_assert(!$marking_errors, 'The draft override must accept multiple complete responses.');
$conflict_override = $override;
$conflict_override['passage']['title'] = 'Conflicting title';
review_assert($legacy->assignWorkflowQuestion(array_replace($assignment, array('question_id'=>$auto_question_id,
    'authoring_json'=>json_encode($conflict_override)))) === false, 'Assigning a conflicting passage must fail.');
review_assert($legacy->assignWorkflowQuestion(array_replace($assignment, array('question_id'=>$auto_question_id,
    'authoring_json'=>json_encode($override),'marking_scheme'=>''))) > 0
    && question_definition_marking_mode($question_bank->getDefinition($auto_question_id)['response_schema']) === 'manual',
    'The draft override must leave the bank default intact.');
review_assert(!$workflow->validateAssessment($theory_id)['valid'], 'Objective papers must reject both Long answer modes.');
$db->where('id', $theory_paper)->update('onlineexam_papers', array('paper_type'=>'theory'));
$published_theory = $workflow->publishAssessment($theory_id, 10);
review_assert(!empty($published_theory['success']), 'The grouped Theory paper must publish. ' . json_encode($published_theory));
$question_bank->add(array_replace($source, array('id'=>$auto_question_id,'question'=>'A revised reusable prompt.')), json_encode($passage_definition));
// Seed the same row Compute Result prepares when opened before the CBT.
$compute_filters = array('StudentID'=>4,'ClassID'=>1,'SectionID'=>2,'SubjectID'=>2,'Session'=>'1','Term'=>'1st');
Standard_score::ensureRow($db->conn_id, 4, 1, 2, 2, 1, '1st', true);
Standard_score::ensureRow($db->conn_id, 4, 1, 2, 2, 1, '1st', true);
$compute_row = $db->where($compute_filters)->get('score')->row_array();
review_assert(Standard_score::isUnentered($compute_row, 'ca1') && $db->where($compute_filters)->count_all_results('score') === 1,
    'Repeated Compute Result loads must create one unentered result row.');
$manual_exam = Standard_score::saveComponent($db->conn_id, (int)$compute_row['ID'], 1, '1st', 'exam', '2.50');
review_assert($manual_exam['status'] === 200 && $manual_exam['scores']['ca1'] === null,
    'Saving a manual Exam grade must leave CA1 open for the CBT.');
$db->insert('onlineexam_students', array('onlineexam_id'=>$theory_id,'student_session_id'=>4));
foreach (array(6,7,8,9) as $student_id) {
    $db->insert('students', array('id'=>$student_id,'is_active'=>'yes'));
    $db->insert('student_session', array('id'=>$student_id,'student_id'=>$student_id,'session_id'=>1,'class_id'=>1,'section_id'=>2));
    $db->insert('onlineexam_students', array('onlineexam_id'=>$theory_id,'student_session_id'=>$student_id));
}
$started_theory = $attempts->startPaper(4, $theory_id, $theory_paper);
review_assert(!empty($started_theory['status']), 'The candidate must be able to open the mixed Theory paper. ' . json_encode($started_theory));
$theory_attempt = (int) $started_theory['attempt']->id;
$theory_questions = $attempts->getPaperQuestions($theory_attempt, $theory_id, $theory_paper, 1);
$by_source = array_column($theory_questions, null, 'source_question_id');
review_assert($by_source[$auto_question_id]->question_text === 'What was planted?'
    && $by_source[$auto_question_id]->passage_group_key === $by_source[$manual_question_id]->passage_group_key
    && !isset($by_source[$auto_question_id]->correct_answer_json),
    'Both questions must retain one frozen passage and the candidate query must omit answer keys.');
$theory_submitted = $attempts->submitPaper(4, $theory_attempt, $theory_paper, $started_theory['attempt']->submission_key, array(
    array('question_snapshot_id'=>(int)$by_source[$auto_question_id]->id,'response'=>'  BEAN SEEDS ','client_sequence'=>100),
    array('question_snapshot_id'=>(int)$by_source[$manual_question_id]->id,'response'=>'The passage says Amina planted beans.','client_sequence'=>101),
));
review_assert(!empty($theory_submitted['status']), 'The complete Theory paper must submit. ' . json_encode($theory_submitted));
$marking_scope = array('section_ids'=>array(2));
$detail = $operations->attemptMarkingDetail($theory_id, $theory_attempt, $marking_scope);
$pending = $detail['answers'];
review_assert(count($pending) === 1 && $pending[0]['question_text'] === 'Explain how you know.',
    'The teacher must see the one submitted manual answer.');
$saved_marks = $db->where('attempt_id', $theory_attempt)->get('onlineexam_attempt_answers')->result_array();
$answer_by_question = array_column($saved_marks, null, 'question_snapshot_id');
review_assert((float) $answer_by_question[$by_source[$auto_question_id]->id]['auto_mark'] === 10.0,
    'The frozen automatic alternative must receive full marks.');
$before_review = $workflow->finalizeAttempt($theory_attempt, 10);
review_assert(!empty($before_review['pending_marking']), 'An answered manual item must hold finalization.');
$wrong_marking_scope = $operations->saveManualMark($theory_id, $pending[0]['id'], 7, array(), '', 'finalized', 10, array('section_ids'=>array(1)));
review_assert(empty($wrong_marking_scope['success']), 'A marker from another arm must not change the answer mark.');
$automatic_mark_change = $operations->saveManualMark($theory_id, $answer_by_question[$by_source[$auto_question_id]->id]['id'],
    7, array(), '', 'finalized', 10, $marking_scope);
review_assert(empty($automatic_mark_change['success']), 'A marker must not overwrite an automatic score.');
$marked = $operations->saveManualMark($theory_id, $pending[0]['id'], 7, array(), '', 'finalized', 10, $marking_scope);
review_assert(!empty($marked['success']), 'The authorized marker can give partial credit. ' . json_encode($marked));
$final_theory = $operations->finalizeManualMarking($theory_id, $theory_attempt, 10, $marking_scope);
review_assert(!empty($final_theory['success']) && (float) $db->where('id', $theory_attempt)->get('onlineexam_candidate_attempts')->row()->final_score === 17.0,
    'Finalizing the manual answer must combine it with the automatic ten marks and update the existing Compute Result row. ' . json_encode($final_theory));
$posted_row = $db->where($compute_filters)->get('score')->row_array();
review_assert($posted_row['ID'] === $compute_row['ID'] && (float)$posted_row['ca1'] === 17.0
    && !Standard_score::isUnentered($posted_row, 'ca1') && (float)$posted_row['exam'] === 2.5,
    'The online grade must populate the original Compute Result row and preserve its other components.');
$after_post = Standard_score::saveComponent($db->conn_id, (int)$posted_row['ID'], 1, '1st', 'ca2', '0');
review_assert($after_post['status'] === 200 && $after_post['scores']['ca1'] === 17.0
    && $after_post['scores']['ca2'] === 0.0 && $after_post['scores']['ca3'] === null,
    'A manual zero must remain a grade and a later edit must preserve the posted CBT component.');

$bulk_attempts = array();
foreach (array(6 => 'manual', 7 => 'legacy', 8 => 'manual', 9 => 'manual') as $student_id => $source) {
    $filters = array_replace($compute_filters, array('StudentID'=>$student_id));
    if ($source === 'manual') {
        Standard_score::ensureRow($db->conn_id, $student_id, 1, 2, 2, 1, '1st', true);
        $row = $db->where($filters)->get('score')->row_array();
        Standard_score::saveComponent($db->conn_id, (int)$row['ID'], 1, '1st', 'ca1', '0');
    } else {
        $db->insert('score', $filters);
    }
    $started = $attempts->startPaper($student_id, $theory_id, $theory_paper);
    review_assert(!empty($started['status']), 'Each zero-conflict candidate must start their paper.');
    $id = (int)$started['attempt']->id;
    $bulk_attempts[$student_id] = $id;
    $submission = $attempts->submitPaper($student_id, $id, $theory_paper, $started['attempt']->submission_key, array(
        array('question_snapshot_id'=>(int)$by_source[$auto_question_id]->id,'response'=>'Beans','client_sequence'=>100),
    ));
    review_assert(!empty($submission['status']) && !empty($workflow->finalizeAttempt($id, 10)['success']),
        'A blank manual response must allow the automatic grade to finalize.');
    $blocked = $sync->syncCompletedAttempt($id, 10);
    $row = $db->where($filters)->get('score')->row_array();
    review_assert($blocked['status'] === 'conflict' && (float)$row['ca1'] === 0.0,
        'The destination must preserve a ' . $source . ' zero unless staff take an explicit action.');
    if ($source === 'legacy') {
        $cleared = Standard_score::saveComponent($db->conn_id, (int)$row['ID'], 1, '1st', 'ca1', '');
        review_assert($cleared['status'] === 200 && $cleared['scores']['ca1'] === null
            && !empty($sync->syncCompletedAttempt($id, 10)['success'])
            && (float)$db->where($filters)->get('score')->row()->ca1 === 10.0,
            'An explicit clear and retry must recover a held existing CBT score without a new sitting.');
    }
}
$bulk_criteria = array('session_id'=>1,'term'=>'1st','assessment_type'=>'term','class_id'=>1,'section_id'=>2,'component'=>'ca1');
$bulk_scope = array('section_ids'=>array(2),'staff_id'=>10);
$preview = $review->replaceableConflicts($bulk_criteria, $bulk_scope);
$reviewed = array_column($preview, 'review_key', 'id');
review_assert(array_map('intval', array_column($preview, 'student_session_id')) === array(6,8,9),
    'The bulk preview must include only the eligible held results in the selected class arm.');
$GLOBALS['review_services']['customlib']->staff_id = 999;
review_assert($review->replaceableConflicts($bulk_criteria, array_replace($bulk_scope, array('staff_id'=>999))) === array(),
    'A staff member without subject marking access must never preview bulk replacements.');
$GLOBALS['review_services']['customlib']->staff_id = 10;
review_assert($review->replaceableConflicts(array_replace($bulk_criteria, array('component'=>'exam')), $bulk_scope) === array(),
    'The selected result component must restrict the bulk preview.');
$out_of_scope = $review->replaceReviewedConflicts(array_replace($bulk_criteria, array('section_id'=>1)), $bulk_scope, $reviewed, 10, 'Reviewed scores');
review_assert($out_of_scope === array('posted'=>0,'skipped'=>3), 'Submitting reviewed IDs in a different class arm must leave all scores ineligible.');
$db->where(array_replace($compute_filters, array('StudentID'=>9)))->update('score', array('ca1'=>3));
$sync->syncCompletedAttempt($bulk_attempts[9], 10);
$bulk_result = $review->replaceReviewedConflicts($bulk_criteria, $bulk_scope, $reviewed, 10, 'Verified results for this class arm');
review_assert($bulk_result === array('posted'=>2,'skipped'=>1), 'Bulk replacement must post both reviewed scores and skip a changed conflict.');
$bulk_retry = $review->replaceReviewedConflicts($bulk_criteria, $bulk_scope, $reviewed, 10, 'Verified results for this class arm');
review_assert($bulk_retry === array('posted'=>0,'skipped'=>3), 'Retrying a batch must not post the same scores again.');
$scores = $db->select('StudentID, ca1')->where('SubjectID',2)->where_in('StudentID',array(6,8,9))->order_by('StudentID')->get('score')->result_array();
review_assert(array_map('floatval', array_column($scores, 'ca1')) === array(10.0,10.0,3.0),
    'Bulk posting must preserve the destination changed after the preview.');
$bulk_audit = $db->where('onlineexam_id',$theory_id)->where('action','authorize_result_conflict_replacement')->get('onlineexam_audit_log')->result_array();
review_assert(count($bulk_audit) === 2 && json_decode($bulk_audit[0]['after_json'], true)['override_reason'] === 'Verified results for this class arm',
    'A bulk action must audit the provided reason separately for every replaced result.');
$voided = $sync->reverseAndVoidAttempt($theory_id, $theory_attempt, 'Authorized resit', 10);
$reversed_row = $db->where($compute_filters)->get('score')->row_array();
review_assert(!empty($voided['success']) && Standard_score::isUnentered($reversed_row, 'ca1')
    && !Standard_score::isUnentered($reversed_row, 'ca2') && (float)$reversed_row['exam'] === 2.5,
    'An approved resit should reopen only the component previously claimed by this exam.');
echo "candidate review real-model MySQL tests passed\n";
