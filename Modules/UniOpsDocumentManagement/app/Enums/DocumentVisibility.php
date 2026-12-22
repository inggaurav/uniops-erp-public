<?php

namespace Modules\UniOpsDocumentManagement\Enums;

enum DocumentVisibility: string
{
    case PRIVATE = 'private';
    case INTERNAL = 'internal';
    case PUBLIC = 'public';
}
