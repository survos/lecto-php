<?php

declare(strict_types=1);

namespace Survos\Lecto\Model;

/** v2 tone preference, best-effort per target language. */
enum Formality: string
{
    /** Formal / polite. */
    case More = 'prefer_more';
    /** Informal / plain. */
    case Less = 'prefer_less';
}
