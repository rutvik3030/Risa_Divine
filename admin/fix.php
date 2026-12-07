<?php
$password = 'Admin@123';
$hash = password_hash($password, PASSWORD_DEFAULT);
echo "<h3>Your new Hash is:</h3>";
echo "<textarea style='width:100%; height:100px;'>$hash</textarea>";
?>