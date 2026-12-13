<?php
$queryString = $_SERVER['QUERY_STRING'] ?? '';
$target = 'events-v2.php' . ($queryString !== '' ? '?' . $queryString : '');
header('Location: ' . $target);
exit();
