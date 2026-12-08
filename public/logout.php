<?php
// logout.php - Sign out
session_start();
session_destroy();
header('Location: index.php');
exit;
?>