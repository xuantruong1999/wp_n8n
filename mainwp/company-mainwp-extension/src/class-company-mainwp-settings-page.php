<?php
/**
 * The "Site settings" page under MainWP > Extensions: shows what the child
 * sites hold now, reads the form, starts a preview or an apply run, and hands
 * the outcome to the view.
 *
 * It knows no setting by name: the sites describe their settings (section,
 * label, type, choices) and the page builds the form from that.
 */

defined( 'ABSPATH' ) || exit;

final class Company_MainWP_Settings_Page {

	private const NONCE = 'company_mainwp_settings';

	private const MESSAGES = array(
		'site_unreachable'             => 'The site did not respond.',
		'no_response'                  => 'MainWP returned no response for this site.',
		'companion_not_active'         => 'The Company MainWP Companion plugin is not active on this site.',
		'companion_version_mismatch'   => 'The companion plugin on this site is a different version. Deploy the current one.',
		'invalid_request'              => 'The site refused the request. Its companion plugin may be out of date.',
		'field_not_allowed'            => 'This field is not managed centrally.',
		'not_a_string'                 => 'The value must be text.',
		'empty'                        => 'The value cannot be empty.',
		'too_long'                     => 'The value is too long.',
		'not_a_number'                 => 'The value must be a whole number.',
		'out_of_range'                 => 'The number is outside the allowed range.',
		'not_an_option'                => 'Not one of the options this site offers.',
		'invalid_permalink'            => 'Must be empty, or start with / and contain a tag such as %postname%.',
		'unknown_timezone'             => 'Unknown timezone.',
		'invalid_locale'               => 'Not a valid locale code.',
		'language_not_available'       => 'WordPress has no language pack for this locale.',
		'language_pack_install_failed' => 'The language pack could not be installed on this site.',
	);

	private Company_MainWP_Settings_Client $client;
	private Company_MainWP_Settings_Run $run;

	public function __construct( Company_MainWP_Settings_Client $client, Company_MainWP_Settings_Run $run ) {
		$this->client = $client;
		$this->run    = $run;
	}

	public function render(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html( 'You are not allowed to change site settings.' ) );
		}

		$sites   = $this->client->sites();
		$form    = $this->read_form( $sites );
		$outcome = null;
		$notice  = '';

		if ( '' !== $form['action'] ) {
			check_admin_referer( self::NONCE );

			if ( array() === $form['site_ids'] ) {
				$notice = 'Select at least one site.';
			} elseif ( array() === $form['settings'] ) {
				$notice = 'Tick at least one setting to change.';
			} else {
				$outcome = 'apply' === $form['action']
					? $this->run->apply( $form['site_ids'], $form['settings'] )
					: $this->run->preview( $form['site_ids'], $form['settings'] );
			}
		}

		// Read after the run, so the page shows what the sites hold now.
		$current = $this->current_values( $sites );
		foreach ( $current['fields'] as $field => $described ) {
			if ( ! in_array( $field, $form['ticked'], true ) ) {
				$form['values'][ $field ] = $described['common'] ?? '';
			}
		}

		$view = array(
			'sites'       => $sites,
			'form'        => $form,
			'current'     => $current,
			'outcome'     => $outcome,
			'notice'      => $notice,
			'failed_ids'  => null !== $outcome && $outcome['applied'] ? Company_MainWP_Settings_Run::failed_site_ids( $outcome ) : array(),
			'nonce_field' => wp_nonce_field( self::NONCE, '_wpnonce', true, false ),
			'timezones'   => timezone_identifiers_list(),
		);

		do_action( 'mainwp_pageheader_extensions', COMPANY_MAINWP_EXTENSION_FILE );
		require __DIR__ . '/views/settings-page.php';
		do_action( 'mainwp_pagefooter_extensions', COMPANY_MAINWP_EXTENSION_FILE );
	}

	public static function message( string $code ): string {
		return self::MESSAGES[ $code ] ?? $code;
	}

	/**
	 * How a stored value reads to a person: the label of the matching choice
	 * on that site when there is one, otherwise the value itself.
	 */
	public static function display( array $described, int $site_id, string $value ): string {
		return (string) ( $described['site_choices'][ $site_id ][ $value ] ?? $value );
	}

	/**
	 * What every connected site holds now, with each site's description of its settings.
	 *
	 * @return array{errors:array<int,string>, sections:array<string,string>, fields:array<string,array>}
	 *   Per field: section, label, type, hint, suggestions, values (site id => current value),
	 *   site_choices (site id => value => label), and, only when every site that answered
	 *   agrees, common (the shared value) and choices (the shared value => label).
	 */
	private function current_values( array $sites ): array {
		$errors   = array();
		$sections = array();
		$fields   = array();

		foreach ( array_keys( $sites ) as $site_id ) {
			$answer = $this->client->send( $site_id, 'read' );
			if ( null !== $answer['error'] ) {
				$errors[ $site_id ] = $answer['error'];
				continue;
			}

			$sections += $answer['sections'];
			foreach ( $answer['fields'] as $field => $described ) {
				$fields[ $field ] ??= array(
					'section'      => (string) ( $described['section'] ?? '' ),
					'label'        => (string) ( $described['label'] ?? $field ),
					'type'         => (string) ( $described['type'] ?? 'text' ),
					'hint'         => (string) ( $described['hint'] ?? '' ),
					'suggestions'  => (array) ( $described['suggestions'] ?? array() ),
					'values'       => array(),
					'site_choices' => array(),
				);
				$fields[ $field ]['values'][ $site_id ] = (string) ( $described['current'] ?? '' );

				if ( isset( $described['choices'] ) ) {
					$fields[ $field ]['site_choices'][ $site_id ] = array();
					foreach ( (array) $described['choices'] as $pair ) {
						$fields[ $field ]['site_choices'][ $site_id ][ (string) $pair[0] ] = (string) $pair[1];
					}
				}
			}
		}

		foreach ( $fields as $field => $described ) {
			if ( 1 === count( array_unique( $described['values'] ) ) ) {
				$fields[ $field ]['common'] = reset( $described['values'] );
			}
			$choice_sets = array_values( $described['site_choices'] );
			if ( array() !== $choice_sets && array( $choice_sets[0] ) === array_values( array_unique( $choice_sets, SORT_REGULAR ) ) ) {
				$fields[ $field ]['choices'] = $choice_sets[0];
			}
		}

		return array(
			'errors'   => $errors,
			'sections' => $sections,
			'fields'   => $fields,
		);
	}

	/**
	 * @return array{action:string, section:string, site_ids:int[], ticked:string[], values:array<string,string>, settings:array<string,string>}
	 */
	private function read_form( array $sites ): array {
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- verified in render() before any use.
		$action  = isset( $_POST['company_action'] ) ? sanitize_key( wp_unslash( $_POST['company_action'] ) ) : '';
		$section = isset( $_POST['section'] ) ? sanitize_key( wp_unslash( $_POST['section'] ) ) : '';
		$posted  = array(
			'sites'  => isset( $_POST['sites'] ) ? (array) wp_unslash( $_POST['sites'] ) : array(),
			'ticked' => isset( $_POST['change'] ) ? (array) wp_unslash( $_POST['change'] ) : array(),
			'values' => isset( $_POST['value'] ) ? (array) wp_unslash( $_POST['value'] ) : array(),
		);
		// phpcs:enable

		// Only sites MainWP lists for this user, whatever the form sent.
		$site_ids = array_values( array_intersect( array_map( 'intval', $posted['sites'] ), array_keys( $sites ) ) );

		// Which fields exist is the sites' decision: an unknown one is refused there.
		$values = array();
		foreach ( $posted['values'] as $field => $value ) {
			if ( is_string( $value ) ) {
				$values[ sanitize_key( $field ) ] = $value;
			}
		}
		$ticked = array_values( array_intersect( array_map( 'sanitize_key', array_keys( $posted['ticked'] ) ), array_keys( $values ) ) );

		return array(
			'action'   => in_array( $action, array( 'preview', 'apply' ), true ) ? $action : '',
			'section'  => $section,
			'site_ids' => $site_ids,
			'ticked'   => $ticked,
			'values'   => $values,
			'settings' => array_intersect_key( $values, array_flip( $ticked ) ),
		);
	}
}
