<?php
/**
 * Legacy installer entry point.
 *
 * All one-time installation now happens through the shared installer at the
 * application root.
 */
header('Location: ../install.php');
exit;
