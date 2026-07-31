<?php
ob_start();

date_default_timezone_set('Asia/Bangkok');

/*
|--------------------------------------------------------------------------
| Path Constants
|--------------------------------------------------------------------------
*/

define("PRIVATE_PATH", dirname(__FILE__));
define("PROJECT_PATH", dirname(PRIVATE_PATH));
define("PUBLIC_PATH", PROJECT_PATH . '/public');
define("SHARED_PATH", PRIVATE_PATH . '/shared');

define("CONTROLLER_PATH", PRIVATE_PATH . '/controllers');
define("MODEL_PATH", PRIVATE_PATH . '/models');
define("HELPER_PATH", PRIVATE_PATH . '/helpers');
define("CONFIG_PATH", PRIVATE_PATH . '/config');
define("DATABASE_PATH", PRIVATE_PATH . '/database');
define("STORAGE_PATH", PROJECT_PATH . '/storage');
define("PYTHON_PATH", PRIVATE_PATH . '/python');
define("CLASS_PATH", PRIVATE_PATH . '/classes');
/*
|--------------------------------------------------------------------------
| Web Root
|--------------------------------------------------------------------------
*/

$script_name = $_SERVER['SCRIPT_NAME'] ?? '';

$public_end = strpos($script_name, '/public');

if($public_end !== false) {
    $doc_root = substr($script_name, 0, $public_end);
    define("WWW_ROOT", $doc_root);
} else {
    define("WWW_ROOT", "/URANS");
}

/*
|--------------------------------------------------------------------------
| Core Includes
|--------------------------------------------------------------------------
*/

require_once(CONFIG_PATH . '/config.php');
require_once(DATABASE_PATH . '/Database.php');
require_once(DATABASE_PATH . '/ActiveRecord.php');
require_once(HELPER_PATH . '/functions.php');
require_once(HELPER_PATH . '/csrf.php');
require_once(HELPER_PATH . '/validation.php');
require_once(HELPER_PATH . '/role_theme_helper.php');
require_once(HELPER_PATH . '/language.php');
require_once(HELPER_PATH . '/auth.php');
require_once(PRIVATE_PATH . '/helpers/audit_helper.php');

/*
|--------------------------------------------------------------------------
| Autoload Models and Controllers
|--------------------------------------------------------------------------
*/

function my_autoload($class) {
    if (preg_match('/\A\w+\Z/', $class)) {

        $model_file = MODEL_PATH . '/' . $class . '.php';
        if (file_exists($model_file)) {
            require_once($model_file);
            return;
        }

        $class_file = CLASS_PATH . '/' . $class . '.php';
        if (file_exists($class_file)) {
            require_once($class_file);
            return;
        }

        $controller_file = CONTROLLER_PATH . '/' . $class . '.php';
        if (file_exists($controller_file)) {
            require_once($controller_file);
            return;
        }  
    }
}

spl_autoload_register('my_autoload');

/*
|--------------------------------------------------------------------------
| Database Connection
|--------------------------------------------------------------------------
*/

$database = Database::connect();
ActiveRecord::set_database($database);
require_once(MODEL_PATH . '/User.php');
$session = new Session();
if (!defined('SKIP_INACTIVE_TIMEOUT_ENFORCEMENT') || SKIP_INACTIVE_TIMEOUT_ENFORCEMENT !== true) {
    $session->enforce_inactive_timeout(1800); // enforce 30-minute inactivity timeout
}
$current_lang = $_SESSION['lang'] ?? 'th';
?>