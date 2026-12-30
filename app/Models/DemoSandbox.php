<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** صيدلية وهمية لزائر واحد في النسخة التجريبية */
class DemoSandbox extends Model
{
    protected $fillable = ['organization_id', 'claimed_at', 'expires_at'];

    protected $casts = ['claimed_at' => 'datetime', 'expires_at' => 'datetime'];

    public function user(string $role): ?User
    {
        return User::role($role)->where('organization_id', $this->organization_id)->where('is_active', true)->oldest('id')->first();
    }
}
