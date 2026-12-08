<?php
require_once __DIR__ . '/../includes/auth.php';
require_role('admin');
redirect('admin/dashboard.php');
