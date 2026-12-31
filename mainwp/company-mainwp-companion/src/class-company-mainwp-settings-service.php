<?php
/**
 * Owns every rule about the centrally managed settings: what a valid value is
 * and how a value is read and stored. Which settings exist is declared in
 * Company_MainWP_Settings_Schema. The Dashboard extension asks this class
 * instead of repeating the rules.
 *
 * Every value crosses the contract as a string: bool is '1' or '0', a number
 * is its digits, a textarea is lines joined by "\n".
 */

defined( 'ABSPATH' ) || exit;

final class Company_MainWP_Settings_Service {

	// WordPress stores the default language as an empty WPLANG.
	private const DEFAULT_LOCALE = 'en_US';

	private const BOOL_CHOICES = array(
		'1' => 'On',
		'0' => 'Off',
	);

	/**
	 * Every managed field with its current value and what the Dashboard needs
	 * to offer it: section, label, type, hint and, where they exist, the values
	 * this site accepts. Changes nothing.
	 */
	public function current(): array {
		$fields = array();
		foreach ( Company_MainWP_Settings_Schema::FIELDS as $field => $definition ) {
			$described = array(
				'current' => $this->read( $field ),
				'section' => $definition['section'],
				'label'   => $definition['label'],
				'type'    => $definition['type'],
				'hint'    => $definition['hint'] ?? '',
			);

			$choices = $this->choices( $definition );
			if ( null !== $choices ) {
				// A list of pairs keeps the order and the keys intact through JSON.
				$described['choices'] = array();
				foreach ( $choices as $value => $label ) {
					$described['choices'][] = array( (string) $value, $label );
				}
			}
			if ( isset( $definition['suggestions'] ) ) {
				$described['suggestions'] = $definition['suggestions'];
			}

			$fields[ $field ] = $described;
		}
		return $fields;
	}

	/**
	 * Reports, per requested field, the current value and whether the new value
	 * would be accepted. Changes nothing.
	 */
	public function preview( array $requested ): array {
		$fields = array();
		foreach ( $requested as $field => $value ) {
			$fields[ $field ] = $this->check_field( (string) $field, $value );
		}

		return array(
			'ok'     => $this->all_valid( $fields ),
			'fields' => $fields,
		);
	}

	/**
	 * Applies the requested fields. All or nothing for this site: when one value
	 * is invalid, or a language pack cannot be installed, no option is written.
	 * `new` is read back from the database after the write.
	 */
	public function apply( array $requested ): array {
		$checked = $this->preview( $requested );
		$fields  = $checked['fields'];

		if ( $checked['ok'] && isset( $fields['language'] ) && ! $this->ensure_language_installed( $fields['language']['value'] ) ) {
			$fields['language']['valid'] = false;
			$fields['language']['error'] = 'language_pack_install_failed';
		}

		if ( ! $this->all_valid( $fields ) ) {
			return array(
				'ok'     => false,
				'fields' => $fields,
			);
		}

		foreach ( $fields as $field => $result ) {
			$this->write( $field, $result['value'] );
			$new                       = $this->read( $field );
			$fields[ $field ]['new']    = $new;
			$fields[ $field ]['status'] = $new === $result['current'] ? 'unchanged' : 'updated';

			if ( $new !== $result['value'] ) {
				// WordPress, another plugin or a filter stored something else.
				$fields[ $field ]['status'] = 'mismatch';
			}
		}

		return array(
			'ok'     => ! in_array( 'mismatch', array_column( $fields, 'status' ), true ),
			'fields' => $fields,
		);
	}

	private function check_field( string $field, $value ): array {
		$definition = Company_MainWP_Settings_Schema::FIELDS[ $field ] ?? null;
		if ( null === $definition ) {
			return array(
				'valid' => false,
				'error' => 'field_not_allowed',
			);
		}

		$result = array(
			'current' => $this->read( $field ),
			'valid'   => false,
		);

		if ( ! is_string( $value ) ) {
			$result['error'] = 'not_a_string';
			return $result;
		}

		$value = $this->normalise( $definition, $value );
		$error = $this->validate( $definition, $value );

		$result['value'] = $value;
		$result['valid'] = null === $error;
		if ( null !== $error ) {
			$result['error'] = $error;
		}

		return $result;
	}

	/** Brings a submitted value to the form it is stored and compared in. */
	private function normalise( array $definition, string $value ): string {
		switch ( $definition['type'] ) {
			case 'text':
				return sanitize_text_field( $value );

			case 'textarea':
				$lines = array_map( 'sanitize_text_field', preg_split( '/\r\n|\r|\n/', $value ) );
				return implode( "\n", array_values( array_unique( array_filter( $lines, 'strlen' ) ) ) );

			case 'int':
				$value = trim( $value );
				return ctype_digit( $value ) ? (string) (int) $value : $value;

			case 'permalink':
				$value = trim( $value );
				return '' === $value ? '' : preg_replace( '#/+#', '/', str_replace( '#', '', $value ) );

			default:
				return trim( $value );
		}
	}

	/** @return string|null Error code, or null when the value is acceptable. */
	private function validate( array $definition, string $value ): ?string {
		switch ( $definition['type'] ) {
			case 'text':
			case 'textarea':
				if ( '' === $value && ! empty( $definition['required'] ) ) {
					return 'empty';
				}
				return mb_strlen( $value ) > $definition['max'] ? 'too_long' : null;

			case 'int':
				if ( ! ctype_digit( $value ) ) {
					return 'not_a_number';
				}
				return (int) $value < $definition['min'] || (int) $value > $definition['max'] ? 'out_of_range' : null;

			case 'timezone':
				return in_array( $value, timezone_identifiers_list(), true ) ? null : 'unknown_timezone';

			case 'language':
				return $this->validate_language( $value );

			case 'permalink':
				return '' === $value || preg_match( '#^/.*%[a-z_]+%#', $value ) ? null : 'invalid_permalink';

			default: // bool, enum, page, category: one of the site's choices.
				return isset( $this->choices( $definition )[ $value ] ) ? null : 'not_an_option';
		}
	}

	/** @return array<string,string>|null Accepted value => label, for the types that have a fixed set. */
	private function choices( array $definition ): ?array {
		switch ( $definition['type'] ) {
			case 'bool':
				return self::BOOL_CHOICES;

			case 'enum':
				return $definition['choices'];

			case 'page':
				$choices = array( '0' => '(none)' );
				foreach ( get_pages( array( 'post_status' => 'publish' ) ) as $page ) {
					$choices[ (string) $page->ID ] = $page->post_title;
				}
				return $choices;

			case 'category':
				$choices = array();
				foreach ( get_categories( array( 'hide_empty' => false ) ) as $category ) {
					$choices[ (string) $category->term_id ] = $category->name;
				}
				return $choices;

			default:
				return null;
		}
	}

	private function validate_language( string $locale ): ?string {
		if ( self::DEFAULT_LOCALE === $locale || in_array( $locale, get_available_languages(), true ) ) {
			return null;
		}
		if ( ! preg_match( '/^[a-z]{2,3}(_[A-Z]{2})?(_[a-z0-9]+)?$/', $locale ) ) {
			return 'invalid_locale';
		}

		require_once ABSPATH . 'wp-admin/includes/translation-install.php';
		return isset( wp_get_available_translations()[ $locale ] ) ? null : 'language_not_available';
	}

	private function ensure_language_installed( string $locale ): bool {
		if ( self::DEFAULT_LOCALE === $locale || in_array( $locale, get_available_languages(), true ) ) {
			return true;
		}

		require_once ABSPATH . 'wp-admin/includes/file.php';
		require_once ABSPATH . 'wp-admin/includes/translation-install.php';
		return false !== wp_download_language_pack( $locale );
	}

	private function read( string $field ): string {
		$definition = Company_MainWP_Settings_Schema::FIELDS[ $field ];
		$stored     = get_option( $definition['option'] );

		switch ( $definition['type'] ) {
			case 'bool':
				return $stored ? '1' : '0';

			case 'language':
				return '' === (string) $stored ? self::DEFAULT_LOCALE : (string) $stored;

			case 'textarea':
				return str_replace( "\r\n", "\n", trim( (string) $stored ) );

			default:
				return (string) $stored;
		}
	}

	private function write( string $field, string $value ): void {
		$definition = Company_MainWP_Settings_Schema::FIELDS[ $field ];

		switch ( $definition['type'] ) {
			case 'language':
				update_option( $definition['option'], self::DEFAULT_LOCALE === $value ? '' : $value );
				return;

			case 'int':
				update_option( $definition['option'], (int) $value );
				return;

			case 'permalink':
				// The rewrite rules and .htaccess have to follow the new structure.
				require_once ABSPATH . 'wp-admin/includes/file.php';
				require_once ABSPATH . 'wp-admin/includes/misc.php';
				global $wp_rewrite;
				$wp_rewrite->set_permalink_structure( $value );
				flush_rewrite_rules();
				return;

			default:
				update_option( $definition['option'], $value );
		}
	}

	private function all_valid( array $fields ): bool {
		return ! in_array( false, array_column( $fields, 'valid' ), true );
	}
}
