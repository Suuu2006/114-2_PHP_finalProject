<?php

$conn = new mysqli(
    "localhost",
    "root",
    "",
    "vote_system"
);

$token = $_GET['token'];

$sql =
"SELECT * FROM users
 WHERE verify_token = '$token'
 LIMIT 1";

$result = $conn->query($sql);

if($result->num_rows > 0)
{
    $sql =
    "UPDATE users
     SET is_verified = 1
     WHERE verify_token = '$token'";

    $conn->query($sql);

    echo "驗證成功！";
}
else
{
    echo "驗證連結無效";
}
?>