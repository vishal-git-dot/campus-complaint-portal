<?php
require_once 'includes/auth.php';
if (!empty($_SESSION['user'])) {
    redirect_by_role();
}
header('Location: login.php');
exit;
