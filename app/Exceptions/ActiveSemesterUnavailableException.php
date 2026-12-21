<?php

namespace App\Exceptions;

use RuntimeException;

/**
 * No single active Tahun Ajaran with a valid active semester exists for the
 * active school, so "the schedule of this semester" has no meaning. Callers
 * answer 503 ACTIVE_SEMESTER_UNAVAILABLE instead of an empty list.
 */
class ActiveSemesterUnavailableException extends RuntimeException {}
