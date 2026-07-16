<?php
$conn = new mysqli("localhost", "root", "", "hospital_ussd");

if ($conn->connect_error) {
    die("DB error: " . $conn->connect_error);
}