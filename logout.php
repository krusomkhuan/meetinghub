<?php
require __DIR__ . '/includes/bootstrap.php';
$module = app_module();
if (is_post()) {
    csrf_check();
    if (current_user()) {
        audit('logout');
    }
    $_SESSION = ['module' => $module]; // กลับไปหน้าล็อกอินของระบบเดิม
    session_regenerate_id(true);
}
redirect('login.php');
