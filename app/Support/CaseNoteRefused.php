<?php

namespace App\Support;

use RuntimeException;

/**
 * A change to a case's notes that cannot be made. The message says why, for the person or the assistant to read.
 */
class CaseNoteRefused extends RuntimeException {}
