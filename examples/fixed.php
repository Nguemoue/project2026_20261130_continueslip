<?php

declare(strict_types=1);

$users = ['ok', 'banned', 'ok2'];
$sent = [];
foreach ($users as $user) {
    switch ($user) {
        case 'banned':
            continue 2;
        default:
            break;
    }
    $sent[] = $user;
}

echo json_encode($sent), PHP_EOL;
