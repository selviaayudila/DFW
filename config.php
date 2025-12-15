<?php
require 'vendor/autoload.php';

$servername = "localhost";
$username = "root";
$password = "";
$database = "sanwa_intec";


$conn = new mysqli($servername, $username, $password);
if ($conn->connect_error) {
    die("Koneksi gagal: " . $conn->connect_error);
}


$conn->select_db($database);
?>
