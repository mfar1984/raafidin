<?php

namespace App\Files;

use RuntimeException;

/**
 * An uploaded file cannot be used. The message is written for the person who attached it.
 */
class FileRefused extends RuntimeException {}
