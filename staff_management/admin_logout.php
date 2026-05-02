<?php
require_once __DIR__ . '/staff_auth.php';

staff_logout();

header('Location: ' . BASE_PATH . 'staff_management/admin_login.php');
exit;
