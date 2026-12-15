<?php
header('Content-Type: text/plain');
echo "STATUS: PHP AKTIF\n";
echo "PHP VERSION: " . phpversion() . "\n";
echo "MYSQLI EXTENSION: " . (extension_loaded('mysqli') ? "AKTIF" : "TIDAK AKTIF") . "\n";
echo "MYSQLND EXTENSION: " . (extension_loaded('mysqlnd') ? "AKTIF" : "TIDAK AKTIF") . "\n";
echo "METHOD get_result: " . (method_exists('mysqli_stmt', 'get_result') ? "TERSEDIA" : "TIDAK TERSEDIA") . "\n";
echo "DOCUMENT_ROOT: " . ($_SERVER['DOCUMENT_ROOT'] ?? '') . "\n";
echo "SCRIPT_FILENAME: " . ($_SERVER['SCRIPT_FILENAME'] ?? '') . "\n";
