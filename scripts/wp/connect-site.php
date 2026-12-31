<?php
/**
 * Connects a child site to the MainWP Dashboard through MainWP's own
 * `mainwp_addsite` hook. Idempotent: an already connected site is reported, not re-added.
 *
 * Run on the Dashboard with WP-CLI:
 *   wp eval-file - <url> <name> <admin-user>      (script on stdin)
 * The child administrator password is read from the CHILD_ADMIN_PASSWORD
 * environment variable so it never appears in a command line.
 */

list( $url, $name, $admin_user ) = $args;

// MainWP checks the current user's rights before it adds or edits a site.
$admins = get_users( array( 'role' => 'administrator', 'number' => 1 ) );
wp_set_current_user( $admins[0]->ID );

$result = apply_filters(
	'mainwp_addsite',
	array(
		'url'        => $url,
		'name'       => $name,
		'wpadmin'    => $admin_user,
		'adminpwd'   => (string) getenv( 'CHILD_ADMIN_PASSWORD' ),
		'unique_id'  => '',
		'ssl_verify' => 0,
	)
);

echo wp_json_encode(
	array(
		'siteid'   => isset( $result['siteid'] ) ? (int) $result['siteid'] : 0,
		'response' => isset( $result['response'] ) ? wp_strip_all_tags( $result['response'] ) : '',
		'error'    => isset( $result['error'] ) ? wp_strip_all_tags( $result['error'] ) : '',
	)
), PHP_EOL;
