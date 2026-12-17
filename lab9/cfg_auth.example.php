<?php

$dbAuthHost = '127.0.0.1';
$dbAuthPort = 3306;
$dbAuthName = 'moja_strona_lab9';
$dbAuthUser = '';
$dbAuthPass = '';

$dsnAuth = "mysql:host={$dbAuthHost};port={$dbAuthPort};dbname={$dbAuthName};charset=utf8mb4";

$pdoAuth = new PDO($dsnAuth, $dbAuthUser, $dbAuthPass, [
    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
    PDO::ATTR_EMULATE_PREPARES => false,
]);