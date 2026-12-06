<?php
/**
 * Salin file ini menjadi "config.php" di folder yang sama dengan api.php
 * (misalnya: C:\xampp\htdocs\metamorfosis\config.php).
 *
 * Untuk XAMPP default:
 *   DB_HOST = 'localhost'
 *   DB_NAME = 'db_metamorfosis'
 *   DB_USER = 'root'
 *   DB_PASS = '' (kosong)
 *
 * Untuk Hosting (cPanel / Hostinger / dll):
 *   Sesuaikan dengan nama database, username, dan password MySQL dari panel hosting.
 */
return [
    'db_host' => 'localhost',
    'db_name' => 'db_metamorfosis',
    'db_user' => 'root',
    'db_pass' => '',
];
