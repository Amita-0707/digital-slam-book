<?php
// config.php

// Database configuration
$servername = "localhost";
$username = "root"; // Your database username
$password = ""; // Your database password
$dbname = "slambook_db";

// Email configuration (for PHPMailer)
$smtp_host = 'smtp.gmail.com';
$smtp_auth = true;
$smtp_username = 'amitaschavan.07@gmail.com'; // Your SMTP username
$smtp_password = 'kblr wzyp dcuf hzsq'; // Your SMTP password (or App Password for Gmail)
$smtp_secure = PHPMailer::ENCRYPTION_STARTTLS;
$smtp_port = 587;
$from_email = 'amitaschavan.07@gmail.com'; // Sender email for the contact form
$to_email = 'amitaschavan.07@gmail.com'; // Recipient email for the contact form
