<?php
declare(strict_types=1);
define('UPR_WHM', 1);
define('UPR_BASE', '/uprpanel/');
@session_name('uprpanel_whm');
@session_start();
$acct = preg_replace('/[^A-Za-z0-9_]/', '', (string)($_GET['acct'] ?? ''));
if ($acct !== '' && is_dir('/home/' . $acct . '/radio')) {
    $_SESSION['upr_whm_acct'] = $acct;
} else {
    $acct = (string)($_SESSION['upr_whm_acct'] ?? '');
}
if ($acct === '' || !is_dir('/home/' . $acct . '/radio')) {
    header('Location: /uprpanel/index.php');
    exit;
}
define('UPR_ACCOUNT', $acct);
require_once '/usr/local/upr/lib/config.php';
require_once '/usr/local/upr/lib/layout.php';
