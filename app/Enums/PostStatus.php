<?php

namespace App\Enums;

enum PostStatus: string
{
    case DRAFT = 'DRAFT';
    case SCHEDULED = 'SCHEDULED';
    case PUBLISHED = 'PUBLISHED';
    case FAILED = 'FAILED';
}
