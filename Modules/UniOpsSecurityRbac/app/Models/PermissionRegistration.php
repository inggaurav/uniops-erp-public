<?php

namespace Modules\UniOpsSecurityRbac\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class PermissionRegistration extends Model
{
    use HasFactory;

    protected $table = 'rbac_permission_registrations';

    protected $fillable = [
        'module',
        'permission_name',
        'display_name',
        'description',
    ];
}
