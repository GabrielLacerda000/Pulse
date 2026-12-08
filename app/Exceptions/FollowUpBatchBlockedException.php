<?php

namespace App\Exceptions;

use RuntimeException;

/**
 * Thrown when a Follow-up batch cannot be started. The message is meant to be
 * shown to the user as-is.
 */
final class FollowUpBatchBlockedException extends RuntimeException {}
