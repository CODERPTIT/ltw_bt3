<?php
// admin/access_denied.php
require '../db.php';
require 'auth_check.php';
$page_title = 'Truy Cập Bị Từ Chối';

ob_start();
?>
<div class="access-denied-container">
    <div style="font-size:5rem">🔒</div>
    <h1 class="mt-3">Truy Cập Bị Từ Chối</h1>
    <p class="">Bạn không có quyền truy cập trang này.</p>
    <a href="/admin/dashboard.php" class="btn btn-primary mt-3">
        <i class="bi bi-arrow-left me-2"></i>Về Dashboard
    </a>
</div>
<?php
$content = ob_get_clean();
require 'layout.php';
