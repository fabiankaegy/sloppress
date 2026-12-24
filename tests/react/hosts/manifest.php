<?php
/** Prints what a build says about an app. */
echo json_encode( require $argv[1] . '/index.php', JSON_THROW_ON_ERROR );
