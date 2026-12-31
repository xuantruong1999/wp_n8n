<?php
/**
 * Plugin Name: Company MainWP Companion
 * Description: Applies an allowlisted set of site settings (General, Writing, Reading, Discussion, Media, Permalinks) sent by the Company MainWP Extension through MainWP Child.
 * Version: 2.0.0
 * Requires PHP: 8.1
 *
 * Runs on each child site next to MainWP Child. MainWP Child verifies the
 * Dashboard's signature before it fires `mainwp_child_extra_execution`, so a
 * request that reaches this plugin already comes from the connected Dashboard.
 *
 * Request  (POST fields): action = company_settings, mode = read|preview|apply,
 *                         settings = JSON object {field: value} (not used by read).
 *                         read answers every managed field with its current value
 *                         and its description (section, label, type, choices), plus `sections`.
 * Response (under `company_settings`): contract, mode, ok, fields{field: {...}},
 *                         or contract + error.
 */

defined( 'ABSPATH' ) || exit;

require_once __DIR__ . '/src/class-company-mainwp-settings-schema.php';
require_once __DIR__ . '/src/class-company-mainwp-settings-service.php';

const COMPANY_MAINWP_ACTION   = 'company_settings';
const COMPANY_MAINWP_CONTRACT = 2;

/**
 * Turns one request from the Dashboard into the contract's response.
 */
function company_mainwp_handle_request( array $post ): array {
	$mode     = (string) ( $post['mode'] ?? '' );
	$settings = json_decode( wp_unslash( (string) ( $post['settings'] ?? '' ) ), true );

	if ( 'read' === $mode ) {
		return array(
			'contract' => COMPANY_MAINWP_CONTRACT,
			'mode'     => $mode,
			'ok'       => true,
			'sections' => Company_MainWP_Settings_Schema::SECTIONS,
			'fields'   => ( new Company_MainWP_Settings_Service() )->current(),
		);
	}

	if ( ! in_array( $mode, array( 'preview', 'apply' ), true ) || ! is_array( $settings ) || array() === $settings ) {
		return array(
			'contract' => COMPANY_MAINWP_CONTRACT,
			'error'    => 'invalid_request',
		);
	}

	$service = new Company_MainWP_Settings_Service();
	$result  = 'apply' === $mode ? $service->apply( $settings ) : $service->preview( $settings );

	return array(
		'contract' => COMPANY_MAINWP_CONTRACT,
		'mode'     => $mode,
	) + $result;
}

add_filter(
	'mainwp_child_extra_execution',
	static function ( $information, $post ) {
		if ( is_array( $post ) && ( $post['action'] ?? '' ) === COMPANY_MAINWP_ACTION ) {
			$information['company_settings'] = company_mainwp_handle_request( $post );
		}
		return $information;
	},
	10,
	2
);
