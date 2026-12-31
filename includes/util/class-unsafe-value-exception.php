<?php
/**
 * Thrown when a value cannot be synchronized safely.
 *
 * @package KianoSiteSyncer
 */

namespace KianoSiteSyncer\Util;

defined( 'ABSPATH' ) || exit;

/**
 * Unsafe value.
 */
class UnsafeValueException extends \RuntimeException {
}
