<?php
/**
 * Talks to MainWP: lists the connected sites and sends one settings request
 * to one child site over MainWP's signed channel.
 */

defined( 'ABSPATH' ) || exit;

final class Company_MainWP_Settings_Client {

	private const ACTION   = 'company_settings';
	private const CONTRACT = 2;

	private string $extension_file;

	public function __construct( string $extension_file ) {
		$this->extension_file = $extension_file;
	}

	/**
	 * @return array<int, array{id:int, name:string, url:string}> Connected sites by id.
	 */
	public function sites(): array {
		$rows = apply_filters( 'mainwp_getsites', $this->extension_file, $this->child_key() );

		$sites = array();
		foreach ( is_array( $rows ) ? $rows : array() as $row ) {
			$id           = (int) $row['id'];
			$sites[ $id ] = array(
				'id'   => $id,
				'name' => (string) $row['name'],
				'url'  => (string) $row['url'],
			);
		}
		return $sites;
	}

	/**
	 * @param string $mode     read|preview|apply.
	 * @param array  $settings Contract field => new value; empty for read.
	 * @return array{error:?string, ok:bool, fields:array, sections:array} `error` is set when the
	 *               site or its companion plugin did not answer the request.
	 */
	public function send( int $site_id, string $mode, array $settings = array() ): array {
		$response = apply_filters(
			'mainwp_fetchurlauthed',
			$this->extension_file,
			$this->child_key(),
			$site_id,
			'extra_execution',
			array(
				'action'   => self::ACTION,
				'mode'     => $mode,
				// One JSON string keeps values intact across the form-encoded request.
				'settings' => wp_json_encode( $settings ),
			)
		);

		$answer = is_array( $response ) ? ( $response['company_settings'] ?? null ) : null;

		if ( ! is_array( $response ) ) {
			$error = 'no_response';
		} elseif ( isset( $response['error'] ) ) {
			$error = 'site_unreachable';
		} elseif ( ! is_array( $answer ) ) {
			// MainWP Child answered, but the companion plugin is missing or inactive.
			$error = 'companion_not_active';
		} elseif ( self::CONTRACT !== (int) ( $answer['contract'] ?? 0 ) ) {
			$error = 'companion_version_mismatch';
		} elseif ( isset( $answer['error'] ) ) {
			$error = (string) $answer['error'];
		} else {
			$error = null;
		}

		return array(
			'error'    => $error,
			'ok'       => null === $error && ! empty( $answer['ok'] ),
			'fields'   => null === $error && is_array( $answer['fields'] ?? null ) ? $answer['fields'] : array(),
			// Only a read answer carries the section titles.
			'sections' => null === $error && is_array( $answer['sections'] ?? null ) ? $answer['sections'] : array(),
		);
	}

	private function child_key(): string {
		$enabled = apply_filters( 'mainwp_extension_enabled_check', $this->extension_file );
		return is_array( $enabled ) ? (string) ( $enabled['key'] ?? '' ) : '';
	}
}
