<?php
require __DIR__ . '/includes/bootstrap.php';
if (is_post()) {
    csrf_check();
    if (current_user()) {
        audit('logout');
    }
    $_SESSION = [];
    session_regenerate_id(true);
}
redirect('login.php');
