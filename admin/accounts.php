<?php
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/functions.php';
require_role('admin');

set_flash('info', 'Owner account edits and password resets are now available together from the Owner accounts page.');
redirect('admin/owners/index.php');
