<?php

declare(strict_types=1);

namespace Survos\Lecto\Exception;

/** A request refused before it is sent (empty texts, notes not parallel to texts, ...). */
final class InvalidRequestException extends LectoException
{
}
