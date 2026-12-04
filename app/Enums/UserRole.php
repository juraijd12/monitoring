<?php

namespace App\Enums;

enum UserRole: string
{
    /** Manages everything: locations, users, displays, and all content. */
    case Admin = 'admin';

    /** Manages schedules and announcements for assigned locations only. */
    case Editor = 'editor';

    public function label(): string
    {
        return match ($this) {
            self::Admin => 'Administrator',
            self::Editor => 'Editor',
        };
    }
}
