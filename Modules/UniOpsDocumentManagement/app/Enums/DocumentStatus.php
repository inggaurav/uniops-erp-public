<?php

namespace Modules\UniOpsDocumentManagement\Enums;

enum DocumentStatus: string
{
    case DRAFT = 'draft';
    case ACTIVE = 'active';
    case ARCHIVED = 'archived';
    case DELETED = 'deleted';
}
