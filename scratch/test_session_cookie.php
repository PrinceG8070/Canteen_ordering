<?php
require_once __DIR__ . '/../config/config.php';
echo "=== SESSION PARAMETERS CHECK ===\n";
echo "Session ID: " . session_id() . "\n";
echo "Session Save Path: " . session_save_path() . "\n";
echo "Session Status: " . session_status() . "\n";
print_r(session_get_cookie_params());
