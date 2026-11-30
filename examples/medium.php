<?php

declare(strict_types=1);

function nameOf(int $code): string
{
    switch ($code) {
        case 0:
            continue;
        default:
            return 'other';
    }
}

function later(array $rows): void
{
    foreach ($rows as $row) {
        $handler = function () use ($row): void {
            switch ($row) {
                case 'skip':
                    continue;
                default:
                    break;
            }
        };
        $handler();
    }
}
