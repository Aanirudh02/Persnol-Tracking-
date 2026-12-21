<?php

namespace App\Services\Maps;

use RuntimeException;

/**
 * The free map servers did not answer: not the same as finding nothing.
 */
class MapsUnavailableException extends RuntimeException {}
