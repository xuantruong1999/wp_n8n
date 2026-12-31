<?php
/**
 * Plugin Name: Company MainWP Extension
 * Description: Shows and changes the settings of connected child sites: General, Writing, Reading, Discussion, Media and Permalinks.
 * Version: 2.0.0
 * Requires PHP: 8.1
 *
 * Runs on the MainWP Dashboard. Requests travel over MainWP's own signed
 * channel (`mainwp_fetchurlauthed`, action `extra_execution`) to the Company
 * MainWP Companion plugin on each child site. MainWP Core and Child are not
 * modified and no Pro extension is involved.
 */

defined( 'ABSPATH' ) || exit;

const COMPANY_MAINWP_EXTENSION_FILE = __FILE__;

require_once __DIR__ . '/src/class-company-mainwp-settings-client.php';
require_once __DIR__ . '/src/class-company-mainwp-settings-run.php';
require_once __DIR__ . '/src/class-company-mainwp-settings-page.php';

function company_mainwp_render_settings_page(): void {
	$client = new Company_MainWP_Settings_Client( COMPANY_MAINWP_EXTENSION_FILE );
	( new Company_MainWP_Settings_Page( $client, new Company_MainWP_Settings_Run( $client ) ) )->render();
}

// Adds the page under MainWP's Extensions menu. MainWP stores this array in an
// option, so the callback has to be a function name, not a closure.
add_filter(
	'mainwp_getextensions',
	static function ( $extensions ) {
		$extensions[] = array(
			'plugin'   => COMPANY_MAINWP_EXTENSION_FILE,
			'api'      => 'company-mainwp-extension',
			'mainwp'   => false,
			'callback' => 'company_mainwp_render_settings_page',
		);
		return $extensions;
	}
);
