<?php

$adminLogin = 'admin';
$adminPassHash = '';

$dbAdminHost = '127.0.0.1';
$dbAdminPort = 3306;
$dbAdminName = 'moja_strona';
$dbAdminUser = '';
$dbAdminPass = '';

$dsnAdmin = "mysql:host={$dbAdminHost};port={$dbAdminPort};dbname={$dbAdminName};charset=utf8mb4";

$pdoAdmin = new PDO($dsnAdmin, $dbAdminUser, $dbAdminPass, [
    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
    PDO::ATTR_EMULATE_PREPARES => false,
]);