<?php
/**
 * PHPUnit bootstrap. The unit suite runs without WordPress: all core logic
 * (validation, rendering, packages, versioning, mapping) is WordPress-free.
 *
 * @package Advercio\StoryStudio
 */

require dirname( __DIR__ ) . '/vendor/autoload.php';

define( 'ASS_TESTS_DIR', __DIR__ );
define( 'ASS_ROOT_DIR', dirname( __DIR__ ) );
