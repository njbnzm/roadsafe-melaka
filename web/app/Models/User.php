<?php

namespace App\Models;

use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Foundation\Auth\User as Authenticatable;

/**
 * A row in USERS on the User Management database (MySQL, Exabytes).
 * Public accounts confirm their email before they can report; staff accounts are confirmed by the IT officer.
 */
class User extends Authenticatable implements MustVerifyEmail
{
    public const ROLE_PUBLIC = 'ROL0001';
    public const ROLE_POLICE = 'ROL0002';
    public const ROLE_INSPECTOR = 'ROL0003';
    public const ROLE_IT = 'ROL0004';

    /** Short names used in routes and the role middleware. */
    public const ROLE_KEYS = [
        self::ROLE_PUBLIC => 'public',
        self::ROLE_POLICE => 'police',
        self::ROLE_INSPECTOR => 'inspector',
        self::ROLE_IT => 'it',
    ];

    public const ROLE_LABELS = [
        self::ROLE_PUBLIC => 'Public',
        self::ROLE_POLICE => 'Traffic Police',
        self::ROLE_INSPECTOR => 'Road Inspector',
        self::ROLE_IT => 'IT Officer',
    ];

    protected $connection = 'users';
    protected $table = 'USERS';
    protected $primaryKey = 'user_id';
    protected $keyType = 'string';
    public $incrementing = false;
    public $timestamps = false;

    protected $fillable = [
        'user_id', 'full_name', 'email', 'password', 'phone_number', 'account_status', 'created_at', 'role_id',
        'ic_number', 'email_verified_at',
    ];

    protected $hidden = ['password', 'remember_token'];

    protected function casts(): array
    {
        return [
            'created_at' => 'datetime',
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
        ];
    }

    public function roleKey(): string
    {
        return self::ROLE_KEYS[$this->role_id] ?? 'public';
    }

    public function roleLabel(): string
    {
        return self::ROLE_LABELS[$this->role_id] ?? 'Unknown role';
    }

    public function initials(): string
    {
        $words = preg_split('/\s+/', trim($this->full_name));

        return strtoupper(substr($words[0] ?? '', 0, 1).substr($words[1] ?? '', 0, 1));
    }

    /** Where this user lands after signing in. */
    public function homeRoute(): string
    {
        return match ($this->roleKey()) {
            'police' => 'police.dashboard',
            'inspector' => 'inspector.dashboard',
            'it' => 'it.overview',
            default => 'reports.mine',
        };
    }
}
