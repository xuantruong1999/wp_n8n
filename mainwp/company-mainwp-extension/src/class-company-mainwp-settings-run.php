<?php
/**
 * Runs one settings change across several sites.
 *
 * Rule: a value that any reachable site rejects stops the whole run before
 * anything is written. A site that cannot be reached fails on its own and does
 * not stop the others.
 */

defined( 'ABSPATH' ) || exit;

final class Company_MainWP_Settings_Run {

	private Company_MainWP_Settings_Client $client;

	public function __construct( Company_MainWP_Settings_Client $client ) {
		$this->client = $client;
	}

	/**
	 * Asks every site for its current values and whether it accepts the new ones.
	 *
	 * @param int[] $site_ids
	 * @return array{applied:bool, rejected:bool, sites:array<int, array>}
	 */
	public function preview( array $site_ids, array $settings ): array {
		$sites = array();
		foreach ( $site_ids as $site_id ) {
			$sites[ $site_id ] = $this->client->send( $site_id, 'preview', $settings );
		}

		return array(
			'applied'  => false,
			'rejected' => $this->any_rejected( $sites ),
			'sites'    => $sites,
		);
	}

	/**
	 * @param int[] $site_ids
	 * @return array{applied:bool, rejected:bool, sites:array<int, array>}
	 */
	public function apply( array $site_ids, array $settings ): array {
		$checked = $this->preview( $site_ids, $settings );
		if ( $checked['rejected'] ) {
			return $checked;
		}

		$sites = $checked['sites'];
		foreach ( $sites as $site_id => $result ) {
			if ( null === $result['error'] ) {
				$sites[ $site_id ] = $this->client->send( $site_id, 'apply', $settings );
			}
		}

		return array(
			'applied'  => true,
			'rejected' => false,
			'sites'    => $sites,
		);
	}

	/**
	 * Site ids whose result is not a clean success.
	 *
	 * @return int[]
	 */
	public static function failed_site_ids( array $outcome ): array {
		return array_keys(
			array_filter(
				$outcome['sites'],
				static function ( array $result ) {
					return ! $result['ok'];
				}
			)
		);
	}

	private function any_rejected( array $sites ): bool {
		foreach ( $sites as $result ) {
			if ( null === $result['error'] && ! $result['ok'] ) {
				return true;
			}
		}
		return false;
	}
}
