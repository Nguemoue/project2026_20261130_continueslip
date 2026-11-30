<?php

declare(strict_types=1);

/** @return list<string> */
function broadcast(array $users): array
{
    $sent = [];
    foreach ($users as $user) {
        switch ($user) {
            case 'banned':
                continue;
            default:
                break;
        }
        $sent[] = $user;
    }

    return $sent;
}

/**
 * @param list<string> $rows
 * @return list<string>
 */
function pull(array $rows): array
{
    $kept = [];
    $i = 0;
    while ($i < count($rows)) {
        switch ($rows[$i]) {
            case 'skip':
                continue;
            default:
                break;
        }
        $kept[] = $rows[$i];
        $i++;
    }

    return $kept;
}

function walk(int $n): int
{
    $hits = 0;
    for ($i = 0; $i < $n; $i++) {
        switch ($i) {
            case 0:
                continue;
            default:
                break;
        }
        $hits++;
    }

    return $hits;
}

/**
 * @param list<string> $users
 * @return list<string>
 */
function alt(array $users): array
{
    $sent = [];
    foreach ($users as $user):
        switch ($user):
            case 'banned':
                continue;
            default:
                break;
        endswitch;
        $sent[] = $user;
    endforeach;

    return $sent;
}

/**
 * @param list<string> $items
 * @return list<string>
 */
function nested(array $items): array
{
    $sent = [];
    foreach ($items as $item) {
        switch ($item) {
            case 'x':
                switch ($item) {
                    case 'x':
                        continue 2;
                    default:
                        break;
                }
                break;
            default:
                break;
        }
        $sent[] = $item;
    }

    return $sent;
}

class Notifier
{
    /** @param list<string> $users @return list<string> */
    public function send(array $users): array
    {
        $sent = [];
        foreach ($users as $user) {
            switch ($user) {
                case 'banned':
                    continue;
                default:
                    break;
            }
            $sent[] = $user;
        }

        return $sent;
    }
}

/**
 * @param list<string> $users
 * @return list<string>
 */
function spin(array $users): array
{
    $sent = [];
    $i = 0;
    do {
        switch ($users[$i]) {
            case 'banned':
                continue;
            default:
                break;
        }
        $sent[] = $users[$i];
        $i++;
    } while ($i < count($users));

    return $sent;
}

/**
 * @param list<string> $users
 * @return list<string>
 */
function ignored(array $users): array
{
    $sent = [];
    foreach ($users as $user) {
        switch ($user) {
            case 'banned':
                continue; // continueslip:ignore
            default:
                break;
        }
        $sent[] = $user;
    }

    return $sent;
}
