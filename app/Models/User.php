<?php

namespace App\Models;

use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable;

    /**
     * The attributes that are mass assignable.
     *
     * @var list<string>
     */
    protected $fillable = [
        'name',
        'email',
        'password',
        'role_id',
        'status',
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

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
        ];
    }

    /**
     * Whether the user's role is assigned any of these modules (by route name).
     */
    public function hasModule(string ...$routes): bool
    {
        return (bool) $this->role?->modules()->whereIn('route', $routes)->exists();
    }

    public function isAdmin(): bool
    {
        return $this->role?->name === 'Admin';
    }

    /**
     * Only admins may change admin accounts.
     */
    public function canManage(User $target): bool
    {
        return $this->isAdmin() || ! $target->isAdmin();
    }

    /**
     * Records that must keep pointing at this user.
     */
    public function hasActivity(): bool
    {
        return $this->shifts()->exists()
            || Order::where('user_id', $this->id)->exists()
            || StockMovement::where('user_id', $this->id)->exists();
    }

    public function role()
    {
        return $this->belongsTo(\App\Models\Role::class);
    }

    public function employee()
    {
        return $this->hasOne(\App\Models\Employee::class);
    }

    public function shifts()
    {
        return $this->hasMany(\App\Models\Shift::class);
    }
}
