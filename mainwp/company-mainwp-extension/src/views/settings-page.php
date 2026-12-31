<?php
/**
 * View for Company_MainWP_Settings_Page. Receives $view; contains no rules.
 *
 * @var array $view sites, form, current, outcome, notice, failed_ids, nonce_field, timezones.
 */

defined( 'ABSPATH' ) || exit;

$sites    = $view['sites'];
$form     = $view['form'];
$outcome  = $view['outcome'];
$current  = $view['current'];
$fields   = $current['fields'];
$sections = $current['sections'];

// Before the first submit every site is preselected.
$selected_ids   = '' === $form['action'] ? array_keys( $sites ) : $form['site_ids'];
$active_section = isset( $sections[ $form['section'] ] ) ? $form['section'] : (string) array_key_first( $sections );

/** Prints one stored value, or a marker when it is empty. */
$print_value = static function ( array $described, int $site_id, string $value ): void {
	$shown = Company_MainWP_Settings_Page::display( $described, $site_id, $value );
	if ( '' === $shown ) {
		echo '<em>(empty)</em>';
	} else {
		echo nl2br( esc_html( $shown ) );
	}
};
?>
<div class="ui segment" id="company-mainwp-settings">
	<h2 class="ui header">
		Site settings
		<div class="sub header">See what each child site holds now and change it from here, on one site or on several at once. Only the settings you tick are changed.</div>
	</h2>

	<?php if ( '' !== $view['notice'] ) : ?>
		<div class="ui yellow message"><?php echo esc_html( $view['notice'] ); ?></div>
	<?php endif; ?>

	<?php if ( array() === $sites ) : ?>
		<div class="ui yellow message">No child sites are connected yet. Add a site under Sites first.</div>
	<?php endif; ?>

	<?php if ( null !== $outcome ) : ?>
		<?php
		$was_apply = 'apply' === $form['action'];
		if ( $outcome['rejected'] ) {
			$summary_class = 'red';
			$summary       = $was_apply
				? 'Nothing was changed: at least one site rejected a value. Correct it and try again.'
				: 'At least one site rejects a value. Correct it before applying.';
		} elseif ( ! $outcome['applied'] ) {
			$summary_class = 'blue';
			$summary       = 'Preview only: nothing has been changed on the sites yet. Check the table, then apply.';
		} elseif ( array() === $view['failed_ids'] ) {
			$summary_class = 'green';
			$summary       = 'Applied and verified on every selected site.';
		} else {
			$summary_class = 'yellow';
			$summary       = sprintf( 'Applied, but %d site(s) failed. The other sites were changed.', count( $view['failed_ids'] ) );
		}
		?>
		<div class="ui <?php echo esc_attr( $summary_class ); ?> message" id="company-mainwp-summary"><?php echo esc_html( $summary ); ?></div>

		<table class="ui celled table" id="company-mainwp-results">
			<thead>
				<tr>
					<th>Site</th>
					<th>Setting</th>
					<th><?php echo esc_html( $outcome['applied'] ? 'Value before' : 'Current value' ); ?></th>
					<th><?php echo esc_html( $outcome['applied'] ? 'Value now' : 'New value' ); ?></th>
					<th>Result</th>
				</tr>
			</thead>
			<tbody>
			<?php foreach ( $outcome['sites'] as $site_id => $result ) : ?>
				<?php $site_name = $sites[ $site_id ]['name']; ?>
				<?php if ( null !== $result['error'] ) : ?>
					<tr class="negative" data-site="<?php echo esc_attr( $site_id ); ?>" data-status="site_error">
						<td><?php echo esc_html( $site_name ); ?></td>
						<td colspan="3"><?php echo esc_html( Company_MainWP_Settings_Page::message( $result['error'] ) ); ?></td>
						<td>Failed</td>
					</tr>
					<?php continue; ?>
				<?php endif; ?>
				<?php foreach ( $result['fields'] as $field => $row ) : ?>
					<?php
					if ( empty( $row['valid'] ) ) {
						$status = 'invalid';
						$label  = Company_MainWP_Settings_Page::message( (string) ( $row['error'] ?? 'invalid_request' ) );
					} elseif ( ! $outcome['applied'] ) {
						$status = 'ready';
						$label  = ( $row['current'] ?? '' ) === ( $row['value'] ?? '' ) ? 'No change' : 'Will change';
					} else {
						$status = (string) ( $row['status'] ?? 'not_applied' );
						$labels = array(
							'updated'   => 'Updated',
							'unchanged' => 'Already set',
							'mismatch'  => 'The site stored a different value',
						);
						$label  = $labels[ $status ] ?? 'Not applied';
					}
					$row_class = 'invalid' === $status || 'mismatch' === $status ? 'negative' : ( 'updated' === $status ? 'positive' : '' );
					$shown_new = $outcome['applied'] && isset( $row['new'] ) ? $row['new'] : ( $row['value'] ?? '' );
					$described = $fields[ $field ] ?? array();
					?>
					<tr class="<?php echo esc_attr( $row_class ); ?>" data-site="<?php echo esc_attr( $site_id ); ?>" data-field="<?php echo esc_attr( $field ); ?>" data-status="<?php echo esc_attr( $status ); ?>">
						<td><?php echo esc_html( $site_name ); ?></td>
						<td><?php echo esc_html( $described['label'] ?? $field ); ?></td>
						<td><?php $print_value( $described, (int) $site_id, (string) ( $row['current'] ?? '' ) ); ?></td>
						<td><?php $print_value( $described, (int) $site_id, (string) $shown_new ); ?></td>
						<td><?php echo esc_html( $label ); ?></td>
					</tr>
				<?php endforeach; ?>
			<?php endforeach; ?>
			</tbody>
		</table>

		<?php
		// One follow-up at most: confirm a clean preview, or retry the sites that failed.
		$follow_up = null;
		if ( array() !== $view['failed_ids'] ) {
			$follow_up = array( 'company-mainwp-retry', $view['failed_ids'], 'Retry the failed sites only', 'basic' );
		} elseif ( ! $outcome['applied'] && ! $outcome['rejected'] ) {
			$follow_up = array( 'company-mainwp-confirm', $form['site_ids'], 'Apply these changes now', 'green big' );
		}
		?>
		<?php if ( null !== $follow_up ) : ?>
			<form method="post" id="<?php echo esc_attr( $follow_up[0] ); ?>">
				<?php echo $view['nonce_field']; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built by wp_nonce_field(). ?>
				<input type="hidden" name="section" value="<?php echo esc_attr( $active_section ); ?>">
				<?php foreach ( $follow_up[1] as $follow_up_site_id ) : ?>
					<input type="hidden" name="sites[]" value="<?php echo esc_attr( $follow_up_site_id ); ?>">
				<?php endforeach; ?>
				<?php foreach ( $form['settings'] as $field => $value ) : ?>
					<input type="hidden" name="change[<?php echo esc_attr( $field ); ?>]" value="1">
					<textarea name="value[<?php echo esc_attr( $field ); ?>]" hidden><?php echo esc_textarea( $value ); ?></textarea>
				<?php endforeach; ?>
				<button type="submit" name="company_action" value="apply" class="ui <?php echo esc_attr( $follow_up[3] ); ?> button"><?php echo esc_html( $follow_up[2] ); ?></button>
			</form>
		<?php endif; ?>
		<div class="ui divider"></div>
	<?php endif; ?>

	<form method="post" class="ui form" id="company-mainwp-form">
		<?php echo $view['nonce_field']; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built by wp_nonce_field(). ?>
		<input type="hidden" name="section" id="company-mainwp-section" value="<?php echo esc_attr( $active_section ); ?>">

		<h3 class="ui dividing header">1. Sites</h3>
		<table class="ui compact table">
			<tbody>
			<?php foreach ( $sites as $site ) : ?>
				<tr>
					<td class="collapsing">
						<input type="checkbox" name="sites[]" id="company-site-<?php echo esc_attr( $site['id'] ); ?>" value="<?php echo esc_attr( $site['id'] ); ?>" <?php checked( in_array( $site['id'], $selected_ids, true ) ); ?>>
					</td>
					<td><label for="company-site-<?php echo esc_attr( $site['id'] ); ?>"><?php echo esc_html( $site['name'] ); ?></label></td>
					<td><?php echo esc_html( $site['url'] ); ?></td>
					<td data-read-error="<?php echo esc_attr( $current['errors'][ $site['id'] ] ?? '' ); ?>">
						<?php if ( isset( $current['errors'][ $site['id'] ] ) ) : ?>
							<span class="ui red text">Current settings could not be read: <?php echo esc_html( Company_MainWP_Settings_Page::message( $current['errors'][ $site['id'] ] ) ); ?></span>
						<?php endif; ?>
					</td>
				</tr>
			<?php endforeach; ?>
			</tbody>
		</table>

		<h3 class="ui dividing header">2. Settings</h3>
		<?php if ( array() === $fields && array() !== $sites ) : ?>
			<div class="ui yellow message">No site answered, so there are no settings to show. Check that the sites are online and run the current companion plugin.</div>
		<?php endif; ?>

		<div class="ui top attached tabular menu" id="company-mainwp-tabs">
			<?php foreach ( $sections as $section => $title ) : ?>
				<a href="#" class="item <?php echo $section === $active_section ? 'active' : ''; ?>" data-section="<?php echo esc_attr( $section ); ?>"><?php echo esc_html( $title ); ?></a>
			<?php endforeach; ?>
		</div>

		<?php foreach ( $sections as $section => $title ) : ?>
			<div class="ui bottom attached segment" data-section-panel="<?php echo esc_attr( $section ); ?>" <?php echo $section === $active_section ? '' : 'style="display:none"'; ?>>
				<table class="ui compact table">
					<thead>
						<tr>
							<th class="collapsing">Change</th>
							<th class="four wide">Setting</th>
							<th class="four wide">Current value on the sites</th>
							<th>New value</th>
						</tr>
					</thead>
					<tbody>
					<?php foreach ( $fields as $field => $described ) : ?>
						<?php
						if ( $described['section'] !== $section ) {
							continue;
						}
						$input_name = 'value[' . $field . ']';
						$value      = (string) ( $form['values'][ $field ] ?? '' );
						$choices    = $described['choices'] ?? null;
						?>
						<tr>
							<td class="collapsing">
								<input type="checkbox" name="change[<?php echo esc_attr( $field ); ?>]" id="company-change-<?php echo esc_attr( $field ); ?>" value="1" <?php checked( in_array( $field, $form['ticked'], true ) ); ?>>
							</td>
							<td><label for="company-change-<?php echo esc_attr( $field ); ?>"><?php echo esc_html( $described['label'] ); ?></label></td>
							<td data-current="<?php echo esc_attr( $field ); ?>">
								<?php if ( isset( $described['common'] ) ) : ?>
									<?php $print_value( $described, (int) array_key_first( $described['values'] ), $described['common'] ); ?>
								<?php else : ?>
									<?php foreach ( $described['values'] as $value_site_id => $site_value ) : ?>
										<div><strong><?php echo esc_html( $sites[ $value_site_id ]['name'] ); ?>:</strong> <?php $print_value( $described, (int) $value_site_id, $site_value ); ?></div>
									<?php endforeach; ?>
								<?php endif; ?>
							</td>
							<td>
								<?php if ( null !== $choices ) : ?>
									<select name="<?php echo esc_attr( $input_name ); ?>" aria-label="<?php echo esc_attr( $described['label'] ); ?>">
										<?php if ( ! isset( $choices[ $value ] ) ) : ?>
											<option value="" selected>(choose)</option>
										<?php endif; ?>
										<?php foreach ( $choices as $choice_value => $choice_label ) : ?>
											<option value="<?php echo esc_attr( $choice_value ); ?>" <?php selected( (string) $choice_value, $value ); ?>><?php echo esc_html( $choice_label ); ?></option>
										<?php endforeach; ?>
									</select>
								<?php elseif ( 'textarea' === $described['type'] ) : ?>
									<textarea name="<?php echo esc_attr( $input_name ); ?>" rows="4" aria-label="<?php echo esc_attr( $described['label'] ); ?>"><?php echo esc_textarea( $value ); ?></textarea>
								<?php else : ?>
									<?php
									$list_id = '';
									if ( 'timezone' === $described['type'] ) {
										$list_id = 'company-timezones';
									} elseif ( array() !== $described['suggestions'] ) {
										$list_id = 'company-suggestions-' . $field;
									}
									?>
									<input type="<?php echo 'int' === $described['type'] ? 'number' : 'text'; ?>" name="<?php echo esc_attr( $input_name ); ?>" value="<?php echo esc_attr( $value ); ?>" aria-label="<?php echo esc_attr( $described['label'] ); ?>" <?php echo '' !== $list_id ? 'list="' . esc_attr( $list_id ) . '"' : ''; ?>>
									<?php if ( array() !== $described['suggestions'] ) : ?>
										<datalist id="<?php echo esc_attr( $list_id ); ?>">
											<?php foreach ( $described['suggestions'] as $suggestion ) : ?>
												<option value="<?php echo esc_attr( $suggestion ); ?>"></option>
											<?php endforeach; ?>
										</datalist>
									<?php endif; ?>
								<?php endif; ?>

								<?php if ( '' !== $described['hint'] ) : ?>
									<small><?php echo esc_html( $described['hint'] ); ?></small>
								<?php endif; ?>

								<?php if ( null === $choices && array() !== $described['site_choices'] ) : ?>
									<?php // The sites offer different options (their own pages, categories): enter the value itself. ?>
									<small>
										The sites have different options. Enter the number for the site you selected:
										<?php foreach ( $described['site_choices'] as $choice_site_id => $site_choices ) : ?>
											<br><strong><?php echo esc_html( $sites[ $choice_site_id ]['name'] ); ?>:</strong>
											<?php
											$listed = array();
											foreach ( $site_choices as $choice_value => $choice_label ) {
												$listed[] = $choice_value . ' = ' . $choice_label;
											}
											echo esc_html( implode( ', ', $listed ) );
											?>
										<?php endforeach; ?>
									</small>
								<?php endif; ?>
							</td>
						</tr>
					<?php endforeach; ?>
					</tbody>
				</table>
			</div>
		<?php endforeach; ?>

		<datalist id="company-timezones">
			<?php foreach ( $view['timezones'] as $timezone ) : ?>
				<option value="<?php echo esc_attr( $timezone ); ?>"></option>
			<?php endforeach; ?>
		</datalist>

		<div class="ui hidden divider"></div>
		<button type="submit" name="company_action" value="preview" class="ui basic big button">Preview</button>
		<button type="submit" name="company_action" value="apply" class="ui green big button">Apply to selected sites</button>
		<small>Ticked settings from every tab are sent together.</small>
	</form>
	<script>
	( function () {
		var form = document.getElementById( 'company-mainwp-form' );

		// Changing a value ticks its "Change" box, so an edited value is never silently ignored.
		function tick( event ) {
			var match = /^value\[(\w+)\]$/.exec( event.target.name || '' );
			if ( match ) {
				document.getElementById( 'company-change-' + match[1] ).checked = true;
			}
		}
		form.addEventListener( 'input', tick );
		form.addEventListener( 'change', tick );

		// Tabs: show one section, remember it across the submit.
		document.getElementById( 'company-mainwp-tabs' ).addEventListener( 'click', function ( event ) {
			var tab = event.target.closest( '[data-section]' );
			if ( ! tab ) {
				return;
			}
			event.preventDefault();
			this.querySelectorAll( '[data-section]' ).forEach( function ( item ) {
				item.classList.toggle( 'active', item === tab );
			} );
			form.querySelectorAll( '[data-section-panel]' ).forEach( function ( panel ) {
				panel.style.display = panel.getAttribute( 'data-section-panel' ) === tab.getAttribute( 'data-section' ) ? '' : 'none';
			} );
			document.getElementById( 'company-mainwp-section' ).value = tab.getAttribute( 'data-section' );
		} );
	}() );
	</script>
</div>
