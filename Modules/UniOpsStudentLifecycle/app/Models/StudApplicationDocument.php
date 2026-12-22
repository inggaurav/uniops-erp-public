<?php

namespace Modules\UniOpsStudentLifecycle\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Modules\UniOpsDocumentManagement\Models\DocsDocument;

class StudApplicationDocument extends Model
{
    protected $table = 'stud_application_documents';

    protected $fillable = [
        'application_id',
        'document_type_key',
        'document_id',
        'verified_status',
        'verified_by',
        'verified_at',
        'rejection_reason',
        'metadata',
    ];

    protected $casts = [
        'verified_at' => 'datetime',
        'metadata' => 'array',
    ];

    public function application(): BelongsTo
    {
        return $this->belongsTo(StudApplication::class, 'application_id');
    }

    public function document(): BelongsTo
    {
        return $this->belongsTo(DocsDocument::class, 'document_id');
    }

    public function verifier(): BelongsTo
    {
        return $this->belongsTo(User::class, 'verified_by');
    }
}
