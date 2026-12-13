<?php
declare(strict_types=1);
define('UPR_WHM', 1);
define('UPR_BASE', '/dprpanel/');
@session_name('dprpanel_whm');
@session_start();
$acct = preg_replace('/[^A-Za-z0-9_]/', '', (string)($_GET['acct'] ?? ''));
if ($acct !== '' && is_dir('/home/' . $acct . '/radio')) {
    $_SESSION['upr_whm_acct'] = $acct;
} else {
    $acct = (string)($_SESSION['upr_whm_acct'] ?? '');
}
if ($acct === '' || !is_dir('/home/' . $acct . '/radio')) {
    header('Location: /dprpanel/index.php');
    exit;
}
define('UPR_ACCOUNT', $acct);
require_once '/usr/local/dpr/lib/config.php';
require_once '/usr/local/dpr/lib/layout.php';
