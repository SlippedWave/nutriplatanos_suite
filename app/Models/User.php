<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Str;

class User extends Authenticatable
{
    /** @use HasFactory<\Database\Factories\UserFactory> */
    use HasFactory, Notifiable, SoftDeletes;

    /**
     * The attributes that are mass assignable.
     *
     * @var list<string>
     */
    protected $fillable = [
        'name',
        'phone',
        'curp',
        'rfc',
        'email',
        'role',
        'monthly_sales_goal',
        'active',
        'password',
        'address',
        'emergency_contact',
        'emergency_contact_phone',
        'emergency_contact_relationship',
        'last_login_at',
        'last_login_ip',
        'last_modified_at',
        'last_modified_by',
    ];

    /**
     * The attributes that should be hidden for serialization.
     *
     * @var list<string>
     */
    protected $hidden = [
        'password',
        'remember_token',
    ];

    const ROLES = [
        'admin' => 'Administrador',
        'carrier' => 'Transportista',
        'coordinator' => 'Coordinador',
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'last_login_at' => 'datetime',
            'last_modified_at' => 'datetime',
            'deleted_at' => 'datetime',
            'active' => 'boolean',
            'monthly_sales_goal' => 'decimal:2',
            'password' => 'hashed',
        ];
    }

    /**
     * Get the routes the user has driven.
     */
    public function routes()
    {
        return $this->hasMany(Route::class, 'carrier_id');
    }

    public function sales()
    {
        return $this->hasMany(Sale::class);
    }

    /**
     * Get the active route for the user.
     */
    public function activeRoute()
    {
        return $this->routes()->where('status', 'active')->first() !== null;
    }

    /**
     * Check if the user is an admin
     */
    public function isAdmin(): bool
    {
        return $this->role === 'admin';
    }

    public function isCarrier(): bool
    {
        return $this->role === 'carrier';
    }

    public function isCoordinator(): bool
    {
        return $this->role === 'coordinator';
    }

    /**
     * Get the user's initials
     */
    public function initials(): string
    {
        return Str::of($this->name)
            ->explode(' ')
            ->take(2)
            ->map(fn($word) => Str::substr($word, 0, 1))
            ->implode('');
    }

    /**
     * Update the user's login tracking information
     */
    public function updateLoginTracking(string $ipAddress): void
    {
        $this->update([
            'last_login_at' => now(),
            'last_login_ip' => $ipAddress,
        ]);
    }
}
