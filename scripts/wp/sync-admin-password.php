<?php
/**
 * Makes the administrator's password match .env, which is the source of truth
 * for this local sandbox. Does nothing when it already matches, so existing
 * browser sessions survive a normal setup run.
 *
 * Run with WP-CLI:  wp eval-file - <admin-user>      (script on stdin)
 * The password is read from the WP_ADMIN_PASSWORD environment variable.
 */

list( $admin_user ) = $args;

$password = (string) getenv( 'WP_ADMIN_PASSWORD' );
$user     = get_user_by( 'login', $admin_user );

if ( ! $user || '' === $password ) {
	echo 'skipped', PHP_EOL;
	return;
}

if ( wp_check_password( $password, $user->user_pass, $user->ID ) ) {
	echo 'unchanged', PHP_EOL;
	return;
}

wp_set_password( $password, $user->ID );
echo 'updated', PHP_EOL;
