<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

class User extends Authenticatable
{
    use HasFactory, Notifiable;

    protected $fillable = [
        'name',
        'phone',
        'email',
        'password',
        'role',
    ];

    protected $hidden = [
        'password',
        'remember_token',
    ];

    protected $casts = [
        'email_verified_at' => 'datetime',
        'password'          => 'hashed',
    ];

    /** Check if the user has admin role */
    public function isAdmin(): bool
    {
        return $this->role === 'admin';
    }

    /** Check if the user is a booking agent */
    public function isBookingAgent(): bool
    {
        return $this->role === 'booking_agent';
    }

    /** Check if user has any of the given roles */
    public function hasRole(string ...$roles): bool
    {
        return in_array($this->role, $roles, true);
    }

    /** Get the display label for this user's role */
    public function getRoleLabelAttribute(): string
    {
        return match ($this->role) {
            'admin'         => 'Administrator',
            'booking_agent' => 'Booking Agent',
            default         => ucfirst($this->role),
        };
    }
}

