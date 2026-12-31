<?php

namespace App\Support;

use RuntimeException;

/**
 * A change to a workflow that was not made, with the reason in plain words.
 * The reason goes back to the assistant that asked for the change.
 */
class WorkflowRefused extends RuntimeException {}
