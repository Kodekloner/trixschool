<?php

// Run against an empty, disposable database on a local MySQL socket.
$socket = getenv('STAFF_DIRECTORY_TEST_SOCKET');
$database = getenv('STAFF_DIRECTORY_TEST_DATABASE');
if (!$socket || !$database) {
    echo "Staff directory MySQL test skipped. Set STAFF_DIRECTORY_TEST_SOCKET and STAFF_DIRECTORY_TEST_DATABASE.\n";
    exit(0);
}
if ($socket[0] !== '/' || !preg_match('/^codex_staff_directory_test_[a-z0-9_]+$/', $database)) {
    throw new RuntimeException('Use a local socket and a disposable codex_staff_directory_test_ database.');
}

define('BASEPATH', __DIR__ . '/../system/');
define('APPPATH', __DIR__ . '/../application/');
define('ENVIRONMENT', 'testing');
function log_message($level, $message) {}
function is_php($version) { return version_compare(PHP_VERSION, $version, '>='); }
function config_item($key) { return false; }
function show_error($message) { throw new RuntimeException(implode(' ', (array) $message)); }
function directory_check($condition, $message) {
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

// The two real models must share the real CodeIgniter query builder.
class MY_Model {
    public function __construct() {}
    public function __get($name) { return $GLOBALS['directory_services'][$name]; }
}

require_once BASEPATH . 'database/DB.php';
require_once APPPATH . 'models/Customfield_model.php';
require_once APPPATH . 'models/Staff_model.php';

$db = DB([
    'hostname' => $socket, 'username' => 'root', 'password' => '', 'database' => $database,
    'dbdriver' => 'mysqli', 'db_debug' => true, 'char_set' => 'utf8mb4',
], true);
directory_check($db->query('SHOW TABLES')->num_rows() === 0, 'The test database must be empty.');
$GLOBALS['directory_services'] = ['db' => $db, 'customfield_model' => new Customfield_model()];

$db->query('CREATE TABLE staff (
    id INT PRIMARY KEY, name VARCHAR(50), surname VARCHAR(50), employee_id VARCHAR(20), is_active INT,
    department INT, designation INT, local_address VARCHAR(60), contact_no VARCHAR(30), email VARCHAR(100)
)');
$db->query('CREATE TABLE staff_roles (id INT PRIMARY KEY, staff_id INT, role_id INT)');
$db->query('CREATE TABLE roles (id INT PRIMARY KEY, name VARCHAR(40))');
$db->query('CREATE TABLE staff_designation (id INT PRIMARY KEY, designation VARCHAR(40))');
$db->query('CREATE TABLE department (id INT PRIMARY KEY, department_name VARCHAR(40))');
$db->query('CREATE TABLE class_teacher (staff_id INT, class_id INT)');
$db->query('CREATE TABLE custom_fields (id INT PRIMARY KEY, name VARCHAR(40), belong_to VARCHAR(20), visible_on_table INT, weight INT)');
$db->query('CREATE TABLE custom_field_values (id INT PRIMARY KEY, belong_table_id INT, custom_field_id INT, field_value TEXT)');
$db->query("INSERT INTO staff (id,name,surname,employee_id,is_active) VALUES
    (1,'Alex','Jones','T001',1),(2,'Alex','Jones','T002',1),(3,'Riley','Smith','T003',0)");
$db->query("INSERT INTO roles VALUES (1,'Admin'),(2,'Teacher')");
$db->query('INSERT INTO staff_roles VALUES (1,1,1),(2,1,2),(3,1,2),(4,2,2),(5,3,2)');
$db->query('INSERT INTO class_teacher VALUES (1,9),(1,9),(2,8)');
$db->query("INSERT INTO custom_fields VALUES (1,'Teaching note','staff',1,1),(2,'Student field','student',1,1)");
$db->query("INSERT INTO custom_field_values VALUES (1,1,1,'old'),(2,1,1,'current'),(3,2,1,'other')");

$staff = new Staff_model();
$active = $staff->searchFullText('', 1);
directory_check(array_map('intval', array_column($active, 'id')) === [1, 2], 'The staff directory must preserve separate profiles with the same name.');
directory_check($active[0]['user_type'] === 'Admin' && $active[0]['Teaching note'] === 'current', 'The primary role and latest staff field must render together.');
directory_check(!array_key_exists('Student field', $active[0]), 'Student-only custom fields must stay outside the staff directory.');
$teachers = $staff->getEmployee(2);
directory_check(array_map('intval', array_column($teachers, 'id')) === [1, 2], 'Timetable teacher options must show each assigned staff ID once.');
directory_check(array_column($teachers, 'user_type') === ['Teacher', 'Teacher'], 'Role-filtered results must display the selected role.');
directory_check(count($staff->getStaffbyrole(2)) === 2, 'The class timetable and teacher assignment picker must have unique teachers.');
directory_check(count($staff->getEmployee(2, 1, 9)) === 1, 'Repeated class links must not duplicate a class-filtered teacher.');
directory_check(count($staff->searchFullText('Teacher', 1)) === 2, 'Search must still match a secondary role.');
directory_check(count($staff->searchFullText('', 0)) === 1, 'The disabled staff directory must still load.');

$db->query('DELETE FROM custom_fields');
$withoutFields = $staff->searchFullText('', 1);
directory_check(count($withoutFields) === 2 && !array_key_exists('Teaching note', $withoutFields[0]), 'Schools without custom fields must also load the directory.');
echo "Staff directory MySQL tests passed with real staff and custom-field models.\n";
