<?php
/**
 * Logout - Employee Management System
 */

require_once __DIR__ . '/../includes/config.php';

logoutUser();
redirect('../index.php', 'You have been logged out successfully', 'success');
