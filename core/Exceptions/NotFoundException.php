<?php

namespace Enix\Exceptions;

/**
 * Public route was not found. Keep this separate from runtime failures so the
 * front controller never disguises broken modules or missing migrations as 404.
 */
class NotFoundException extends \RuntimeException
{
}
