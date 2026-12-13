<?php
// ============================================
// DATABASE CONNECTION - SINGLE DATABASE ONLY
// ============================================
// This file ensures ALL pages connect to ONE database: event_management

// Include the main config
include __DIR__ . '/config.php';

// $conn is already created in config.php and connects to 'event_management'
// All queries run against ONE database only

// Verify we're using the correct database
define('CURRENT_DATABASE', 'xrqnafrj_sample-data');

// Helper function to verify database
function get_current_database() {
    global $conn;
    $result = $conn->query("SELECT DATABASE() as current_db");
    $row = $result->fetch_assoc();
    return $row['current_db'];
}

// All database operations in this system use: $conn (global variable)
// All data is stored in: event_management
// ONE DATABASE - ALL TABLES - ALL DATA
?>
