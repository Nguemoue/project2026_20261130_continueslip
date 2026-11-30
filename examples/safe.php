<?php

declare(strict_types=1);

/** @param list<string> $users @return list<string> */
function broadcast(array $users): array
{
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

    return $sent;
}

/** @param array{mode?: string, rows?: list<string>} $groups @return list<string> */
function inner(array $groups): array
{
    $out = [];
    switch ($groups['mode'] ?? '') {
        case 'all':
            foreach ($groups['rows'] ?? [] as $row) {
                if ($row === 'skip') {
                    continue;
                }
                $out[] = $row;
            }
            break;
    }

    return $out;
}

function commented(): void
{
    foreach ([1, 2] as $n) {
        switch ($n) {
            case 1:
                // continue;
                break;
        }
    }
    $code = 'switch ($n) { case 1: continue; }';
    unset($code);
}

/** @param list<string> $users @return list<string> */
function alt(array $users): array
{
    $sent = [];
    foreach ($users as $user):
        switch ($user):
            case 'banned':
                continue 2;
            default:
                break;
        endswitch;
        $sent[] = $user;
    endforeach;

    return $sent;
}

/** @param list<string> $users @return list<string> */
function paren(array $users): array
{
    $sent = [];
    foreach ($users as $user) {
        switch ($user) {
            case 'banned':
                continue (2);
            default:
                break;
        }
        $sent[] = $user;
    }

    return $sent;
}

/** @return list<string> */
function doFixed(): array
{
    $sent = [];
    $users = ['ok', 'banned'];
    $i = 0;
    do {
        switch ($users[$i]) {
            case 'banned':
                $i++;
                continue 2;
            default:
                break;
        }
        $sent[] = $users[$i];
        $i++;
    } while ($i < count($users));

    return $sent;
}

/** @param list<string> $rows @return list<string> */
function plain(array $rows): array
{
    $out = [];
    foreach ($rows as $row) {
        if ($row === 'skip') {
            continue;
        }
        $out[] = $row;
    }

    return $out;
}
