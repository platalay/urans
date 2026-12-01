<?php
declare(strict_types=1);
require_once dirname(__DIR__) . '/private/config/config.php';
if (PHP_SAPI !== 'cli' || APP_ENV !== 'development' || !in_array(DB_HOST,['localhost','127.0.0.1'],true)) {
    throw new RuntimeException('Local CLI only.');
}
$mode = $argv[1] ?? '';
$directory = $argv[2] ?? '';
$clone = $argv[3] ?? '';
if (!preg_match('/\Aurans_test_v2_[a-f0-9]{12}\z/',$clone) || $clone === DB_NAME
    || !is_dir($directory) || realpath($directory) === realpath(dirname(__DIR__))) {
    throw new RuntimeException('Existing isolated fixture directory and explicit clone name required.');
}
$manifestFile = $directory . DIRECTORY_SEPARATOR . 'fixture.json';
if ($mode === '--prepare' || $mode === '--refresh') {
    $database = new PDO('mysql:host='.DB_HOST.';dbname='.$clone.';charset='.DB_CHARSET,DB_USER,DB_PASS,
        [PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC]);
    if ($database->query('SELECT DATABASE()')->fetchColumn() !== $clone) {
        throw new RuntimeException('Database mismatch.');
    }
    $root = dirname(__DIR__);
    foreach (['private','public'] as $tree) {
        foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root.DIRECTORY_SEPARATOR.$tree,FilesystemIterator::SKIP_DOTS)) as $file) {
            if ($file->isFile() && $file->getExtension() === 'php') {
                $relative = substr($file->getPathname(),strlen($root)+1);
                $target = $directory.DIRECTORY_SEPARATOR.$relative;
                if (!is_dir(dirname($target))) {
                    mkdir(dirname($target),0700,true);
                }
                copy($file->getPathname(),$target);
            }
        }
    }
    if (!is_dir($directory.DIRECTORY_SEPARATOR.'sessions')) {
        mkdir($directory.DIRECTORY_SEPARATOR.'sessions',0700);
    }
    if (is_file($manifestFile)) {
        $manifest = json_decode(file_get_contents($manifestFile),true,512,JSON_THROW_ON_ERROR);
        if ($manifest['database'] !== $clone) {
            throw new RuntimeException('Fixture mismatch.');
        }
    } else {
        $country = $database->query('SELECT MIN(id) FROM ref_countries')->fetchColumn();
        $insert = $database->prepare('INSERT INTO users(id,username,full_name,password_hash,role,country_id,is_active) VALUES (?,?,?,?,?,?,1)');
        $actors = [];
        foreach (['superuser','admin','inspector'] as $index=>$role) {
            $id = 1000101+$index;
            $insert->execute([$id,'v2_fixture_'.$role,'Isolated V2 '.$role,
                password_hash('Isolated-V2-fixture-only-2026!',PASSWORD_DEFAULT),$role,$country]);
            $actors[$role] = $id;
        }
        $manifest = ['database'=>$clone,'port'=>18764,'users'=>$actors,'source_root'=>$root];
        file_put_contents($manifestFile,json_encode($manifest,JSON_PRETTY_PRINT|JSON_THROW_ON_ERROR));
    }
    echo json_encode(['status'=>'READY','database'=>$clone,'directory'=>$directory]),PHP_EOL;
    exit;
}
if ($mode !== '--serve' || !is_file($manifestFile)) {
    throw new RuntimeException('Use --prepare/--refresh/--serve directory clone.');
}
$manifest = json_decode(file_get_contents($manifestFile),true,512,JSON_THROW_ON_ERROR);
if ($manifest['database'] !== $clone) {
    throw new RuntimeException('Fixture mismatch.');
}
$environment = getenv();
$environment['DB_NAME']=$clone;
$environment['DB_HOST']=DB_HOST;
$environment['DB_USER']=DB_USER;
$environment['DB_PASS']=DB_PASS;
$environment['APP_ENV']='development';
$environment['SESSION_NAME']='URANS_V2_ISOLATED';
$environment['URANS_V2_SOURCE']=$manifest['source_root'];
$environment['VESSEL_RISK_PREVIEW_STORAGE']=dirname($directory).DIRECTORY_SEPARATOR.'v2_preview_inputs';
$environment['VESSEL_RISK_PREVIEW_WEB_ROOTS']=$manifest['source_root'].PATH_SEPARATOR.$directory.DIRECTORY_SEPARATOR.'public';
$process = proc_open([PHP_BINARY,'-d','session.save_path='.$directory.DIRECTORY_SEPARATOR.'sessions',
    '-S','127.0.0.1:'.$manifest['port'],'-t',$directory.DIRECTORY_SEPARATOR.'public',
    $directory.DIRECTORY_SEPARATOR.'router.php'],[0=>STDIN,1=>STDOUT,2=>STDERR],$pipes,null,$environment);
if (!is_resource($process)) {
    throw new RuntimeException('Unable to start isolated server.');
}
exit(proc_close($process));
