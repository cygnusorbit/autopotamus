<?php
/**
 * Setup Wizard shell (plan section 5). Progress is saved in one option on this site; nothing is sent anywhere.
 * Only the environment check and Connections steps do real work now. The other steps are placeholders until the features they set up exist.
 *
 * @package Autopotamus
 */

namespace Autopotamus\Core\Admin;

use Autopotamus\Core\Caps;
use Autopotamus\Core\Providers\Registry;
use Autopotamus\Core\Secrets;
use Autopotamus\Core\Settings;
use Autopotamus\Core\SiteProfile;

defined( 'ABSPATH' ) || exit;

final class WizardPage {

	public const ACTION = 'autopotamus_wizard';
	public const OPTION = 'autopotamus_wizard';

	/**
	 * Hook registration.
	 */
	public static function init(): void {
		add_action( 'admin_post_' . self::ACTION, array( self::class, 'handle' ) );
	}

	/**
	 * Steps in order: plan section 5 steps 1 to 10, with the environment check first (audit doc section 5).
	 * "core" steps are the only ones on the quick start path.
	 *
	 * @return array<string,array{title:string,core:bool,desc:string}>
	 */
	public static function steps(): array {
		return array(
			'environment' => array( 'title' => __( 'Environment check', 'autopotamus' ), 'core' => true, 'desc' => __( 'Autopotamus checks that your site can run it. Nothing to fill in. If a row shows a problem, fix it first, then press Next.', 'autopotamus' ) ),
			'business'    => array( 'title' => __( 'Business basics', 'autopotamus' ), 'core' => true, 'desc' => __( 'Tell Autopotamus about your site. The AI uses your answers to pick topics and write for the right readers. Fill in what you know; you can change it any time.', 'autopotamus' ) ),
			'goal'        => array( 'title' => __( 'Goal', 'autopotamus' ), 'core' => false, 'desc' => __( 'Choose what your articles should achieve most. This decides which topics the AI suggests first.', 'autopotamus' ) ),
			'voice'       => array( 'title' => __( 'Brand voice', 'autopotamus' ), 'core' => false, 'desc' => __( 'Describe how your articles should sound. The AI follows this in every article. The Brand Voice screen has the same settings.', 'autopotamus' ) ),
			'rules'       => array( 'title' => __( 'Content rules', 'autopotamus' ), 'core' => true, 'desc' => __( 'Set how many articles you plan each week and how long they should be. The Content Score uses these limits to judge each article.', 'autopotamus' ) ),
			'leads'       => array( 'title' => __( 'Lead goals', 'autopotamus' ), 'core' => false, 'desc' => __( 'Choose what visitors should do after reading, such as joining your list. This step is not built yet, so you can skip it.', 'autopotamus' ) ),
			'mode'        => array( 'title' => __( 'AI activity mode', 'autopotamus' ), 'core' => false, 'desc' => __( 'Choose how much the AI may do on its own. This step is not built yet, so you can skip it.', 'autopotamus' ) ),
			'connections' => array( 'title' => __( 'Connections', 'autopotamus' ), 'core' => true, 'desc' => __( 'See which AI providers have a key saved. Keys are optional now; add one on the Connections screen when you want the AI to write.', 'autopotamus' ) ),
			'detect'      => array( 'title' => __( 'Detect and integrate', 'autopotamus' ), 'core' => false, 'desc' => __( 'Autopotamus will look for SEO and popup plugins you already use and connect to them. This step is not built yet, so you can skip it.', 'autopotamus' ) ),
			'images'      => array( 'title' => __( 'Images and compliance', 'autopotamus' ), 'core' => false, 'desc' => __( 'Choose where article images come from and confirm their licences. This step is not built yet, so you can skip it.', 'autopotamus' ) ),
			'scan'        => array( 'title' => __( 'Site scan', 'autopotamus' ), 'core' => false, 'desc' => __( 'Autopotamus will read your existing posts to learn your topics. This step is not built yet, so you can skip it.', 'autopotamus' ) ),
		);
	}

	/**
	 * Saved progress.
	 *
	 * @return array{step:string,path:string,done:bool}
	 */
	public static function state(): array {
		$stored = get_option( self::OPTION, array() );
		$stored = is_array( $stored ) ? $stored : array();
		$path   = isset( $stored['path'] ) && 'advanced' === $stored['path'] ? 'advanced' : 'quick';
		$step   = isset( $stored['step'] ) && is_string( $stored['step'] ) && isset( self::steps()[ $stored['step'] ] ) ? $stored['step'] : 'environment';
		return array(
			'step' => $step,
			'path' => $path,
			'done' => ! empty( $stored['done'] ),
		);
	}

	/**
	 * Has the wizard been finished?
	 */
	public static function is_done(): bool {
		return self::state()['done'];
	}

	/**
	 * Step ids shown on a path.
	 *
	 * @param string $path quick or advanced.
	 * @return string[]
	 */
	private static function visible( string $path ): array {
		$ids = array();
		foreach ( self::steps() as $id => $step ) {
			if ( 'advanced' === $path || $step['core'] ) {
				$ids[] = (string) $id;
			}
		}
		return $ids;
	}

	/**
	 * Save progress.
	 *
	 * @param array $state step, path, done.
	 */
	private static function save( array $state ): void {
		update_option( self::OPTION, $state, false );
	}

	/**
	 * Handle Back, Next, Finish, the path switch and Run again.
	 */
	public static function handle(): void {
		check_admin_referer( self::ACTION );
		if ( ! Caps::can( 'admin' ) ) {
			wp_die( esc_html__( 'You do not have permission to do this.', 'autopotamus' ), '', array( 'response' => 403 ) );
		}
		$op    = isset( $_POST['op'] ) ? sanitize_key( wp_unslash( $_POST['op'] ) ) : '';
		$state = self::state();
		if ( isset( $_POST['profile'] ) && is_array( $_POST['profile'] ) && SiteProfile::has_step( $state['step'] ) ) {
			$saved = SiteProfile::save_step( $state['step'], wp_unslash( $_POST['profile'] ) ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- each value is sanitised by field type inside SiteProfile::save_step; nonce checked above.
			if ( is_wp_error( $saved ) ) {
				Notices::flash( 'error', $saved->get_error_message() );
				wp_safe_redirect( Menu::url( 'wizard' ) );
				exit;
			}
		}
		$ids   = self::visible( $state['path'] );
		$pos   = array_search( $state['step'], $ids, true );
		$pos   = false === $pos ? 0 : (int) $pos;

		if ( 'next' === $op && $pos < count( $ids ) - 1 ) {
			$state['step'] = $ids[ $pos + 1 ];
		} elseif ( 'back' === $op && $pos > 0 ) {
			$state['step'] = $ids[ $pos - 1 ];
		} elseif ( 'finish' === $op ) {
			$state['done'] = true;
		} elseif ( 'restart' === $op ) {
			$state = array(
				'step' => 'environment',
				'path' => $state['path'],
				'done' => false,
			);
		} elseif ( 'quick' === $op || 'advanced' === $op ) {
			$state['path'] = $op;
			$visible       = self::visible( $op );
			if ( ! in_array( $state['step'], $visible, true ) ) {
				$state['step'] = 'environment';
			}
		}
		self::save( $state );
		wp_safe_redirect( Menu::url( 'wizard' ) );
		exit;
	}

	/**
	 * Print one form button.
	 *
	 * @param string $op    Operation.
	 * @param string $label Button text.
	 * @param bool   $main  Primary style.
	 */
	private static function button( string $op, string $label, bool $main = false ): void {
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" class="ap-inline">';
		echo '<input type="hidden" name="action" value="' . esc_attr( self::ACTION ) . '" />';
		echo '<input type="hidden" name="_wpnonce" value="' . esc_attr( wp_create_nonce( self::ACTION ) ) . '" />';
		echo '<button type="submit" class="button' . ( $main ? ' button-primary' : '' ) . '" name="op" value="' . esc_attr( $op ) . '">' . esc_html( $label ) . '</button></form> ';
	}

	/**
	 * Print a navigation button: its own form normally, or just the button when the step's fields share one form.
	 *
	 * @param string $op      Operation.
	 * @param string $label   Button text.
	 * @param bool   $main    Primary style.
	 * @param bool   $in_form True inside the step form.
	 */
	private static function nav( string $op, string $label, bool $main, bool $in_form ): void {
		if ( ! $in_form ) {
			self::button( $op, $label, $main );
			return;
		}
		echo '<button type="submit" class="button' . ( $main ? ' button-primary' : '' ) . '" name="op" value="' . esc_attr( $op ) . '">' . esc_html( $label ) . '</button> ';
	}

	/**
	 * Print the fields of a profile step.
	 *
	 * @param string $step Step id.
	 */
	public static function profile_fields( string $step ): void {
		$values = SiteProfile::get();
		foreach ( SiteProfile::fields()[ $step ] as $id => $def ) {
			$name  = 'profile[' . $id . ']';
			$field = 'ap-profile-' . $id;
			if ( 'toggle' === $def['type'] ) {
				Ui::toggle( $name, 1 === (int) $values[ $id ], (string) $def['label'], (string) ( $def['desc'] ?? '' ) );
				continue;
			}
			$help        = (string) ( $def['help'] ?? '' );
			$option_help = (array) ( $def['option_help'] ?? array() );
			$hint        = $field . '-help';
			$attrs       = ' id="' . esc_attr( $field ) . '" name="' . esc_attr( $name ) . '" data-ap-fact="' . esc_attr( (string) $def['label'] ) . '"' . ( '' !== $help ? ' aria-describedby="' . esc_attr( $hint ) . '"' : '' );
			$holder      = isset( $def['placeholder'] ) ? ' placeholder="' . esc_attr( (string) $def['placeholder'] ) . '"' : '';
			$shown       = $help;
			echo '<p class="ap-profile-field"><label for="' . esc_attr( $field ) . '">' . esc_html( (string) $def['label'] ) . '</label><br />';
			if ( 'select' === $def['type'] ) {
				$current = (string) $values[ $id ];
				$pick    = '' === $current ? (string) ( $def['empty_help'] ?? '' ) : (string) ( $option_help[ $current ] ?? '' );
				$shown   = '' !== $pick ? $pick : $help;
				echo '<select' . $attrs . '><option value="" data-help="' . esc_attr( (string) ( $def['empty_help'] ?? '' ) ) . '">' . esc_html__( 'Not set', 'autopotamus' ) . '</option>';
				foreach ( $def['options'] as $key => $text ) {
					echo '<option value="' . esc_attr( (string) $key ) . '" data-help="' . esc_attr( (string) ( $option_help[ $key ] ?? '' ) ) . '"' . selected( $current, (string) $key, false ) . '>' . esc_html( (string) $text ) . '</option>';
				}
				echo '</select>';
			} elseif ( 'textarea' === $def['type'] ) {
				echo '<textarea class="large-text" rows="3" maxlength="' . esc_attr( (string) $def['max'] ) . '"' . $attrs . $holder . '>' . esc_textarea( (string) $values[ $id ] ) . '</textarea>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- $attrs and $holder are built from escaped parts above.
			} elseif ( 'number' === $def['type'] ) {
				echo '<input type="number" class="small-text" min="' . esc_attr( (string) $def['min'] ) . '" max="' . esc_attr( (string) $def['max'] ) . '"' . $attrs . ' value="' . esc_attr( (string) $values[ $id ] ) . '" />'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- $attrs is built from escaped parts above.
			} else {
				echo '<input type="text" class="regular-text" maxlength="' . esc_attr( (string) $def['max'] ) . '"' . $attrs . $holder . ' value="' . esc_attr( (string) $values[ $id ] ) . '" />'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- $attrs and $holder are built from escaped parts above.
			}
			if ( ! empty( $def['suggest'] ) ) {
				echo '<span class="ap-chips" role="group" aria-label="' . esc_attr__( 'Quick picks', 'autopotamus' ) . '">';
				foreach ( (array) $def['suggest'] as $word ) {
					echo '<button type="button" class="ap-chip" data-ap-chip="' . esc_attr( (string) $word ) . '" data-ap-target="' . esc_attr( $field ) . '" aria-pressed="false">' . esc_html( (string) $word ) . '</button>';
				}
				echo '</span>';
			}
			echo '<span class="ap-fieldmeta">';
			if ( '' !== $help ) {
				echo '<span class="ap-muted ap-fieldhelp" id="' . esc_attr( $hint ) . '" data-ap-help-for="' . esc_attr( $field ) . '" data-ap-help-default="' . esc_attr( $help ) . '">' . esc_html( $shown ) . '</span>';
			}
			if ( in_array( $def['type'], array( 'text', 'textarea' ), true ) ) {
				echo '<span class="ap-muted ap-count" data-ap-count-for="' . esc_attr( $field ) . '" data-ap-max="' . esc_attr( (string) $def['max'] ) . '"></span>';
			}
			echo '</span></p>';
		}
	}

	/**
	 * Render the page.
	 */
	public static function render(): void {
		Notices::show();
		$state = self::state();
		$steps = self::steps();
		$ids   = self::visible( $state['path'] );
		$pos   = array_search( $state['step'], $ids, true );
		$pos   = false === $pos ? 0 : (int) $pos;
		$id    = $ids[ $pos ];

		echo '<div class="ap-wizard">';
		if ( $state['done'] ) {
			echo '<div class="ap-card"><p>' . esc_html__( 'Setup is finished. You can run the wizard again at any time.', 'autopotamus' ) . '</p>';
			echo '<div class="ap-wizard__nav">';
			self::button( 'restart', __( 'Run the wizard again', 'autopotamus' ), true );
			echo '</div></div></div>';
			return;
		}

		echo '<p class="ap-muted">';
		/* translators: 1: current step number, 2: number of steps, 3: step title. */
		echo esc_html( sprintf( __( 'Step %1$d of %2$d: %3$s', 'autopotamus' ), $pos + 1, count( $ids ), $steps[ $id ]['title'] ) );
		echo '</p>';
		echo '<progress max="' . esc_attr( (string) count( $ids ) ) . '" value="' . esc_attr( (string) ( $pos + 1 ) ) . '" aria-label="' . esc_attr__( 'Setup progress', 'autopotamus' ) . '"></progress>';

		$is_profile = SiteProfile::has_step( $id );
		if ( $is_profile ) {
			echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" class="ap-card">';
			echo '<input type="hidden" name="action" value="' . esc_attr( self::ACTION ) . '" />';
			echo '<input type="hidden" name="_wpnonce" value="' . esc_attr( wp_create_nonce( self::ACTION ) ) . '" />';
		} else {
			echo '<div class="ap-card">';
		}
		Ui::card_head( (string) $steps[ $id ]['title'] );
		echo '<p class="ap-wizard__intro">' . esc_html( (string) $steps[ $id ]['desc'] ) . '</p>';
		if ( 'environment' === $id ) {
			$rows = StatusPage::checks();
			$bad  = 0;
			foreach ( $rows as $row ) {
				if ( false === $row[2] ) {
					++$bad;
				}
			}
			echo '<p>' . ( $bad
				? esc_html( sprintf( /* translators: %d: number of checks that need attention. */ _n( '%d check needs attention.', '%d checks need attention.', $bad, 'autopotamus' ), $bad ) )
				: esc_html__( 'All checks passed.', 'autopotamus' ) ) . '</p>';
			StatusPage::print_rows( $rows );
		} elseif ( 'connections' === $id ) {
			$default = (string) Settings::get( 'default_provider' );
			echo '<table class="ap-table"><tbody>';
			foreach ( Registry::all() as $pid => $provider ) {
				$state_key = Secrets::status( ConnectionsPage::secret_id( (string) $pid ) );
				$words     = array(
					'missing'    => __( 'No key saved', 'autopotamus' ),
					'ok'         => __( 'Key saved', 'autopotamus' ),
					'unreadable' => __( 'Key cannot be read, enter it again', 'autopotamus' ),
				);
				echo '<tr><th scope="row">' . esc_html( $provider->name() ) . '</th><td>' . esc_html( $words[ $state_key ] ?? '' ) . ( $default === (string) $pid ? ' (' . esc_html__( 'default', 'autopotamus' ) . ')' : '' ) . '</td></tr>';
			}
			echo '</tbody></table>';
			echo '<p>' . esc_html__( 'Keys are optional now. Add one on the Connections screen to unlock AI features later.', 'autopotamus' ) . ' <a href="' . esc_url( Menu::url( 'connections' ) ) . '">' . esc_html__( 'Open Connections', 'autopotamus' ) . '</a></p>';
		} elseif ( $is_profile ) {
			self::profile_fields( $id );
		} else {
			echo '<p class="ap-muted">' . esc_html__( 'This step is added when the feature it sets up is built. You can skip it for now.', 'autopotamus' ) . '</p>';
		}
		echo '<div class="ap-wizard__nav">';
		if ( $pos > 0 ) {
			self::nav( 'back', __( 'Back', 'autopotamus' ), false, $is_profile );
		}
		if ( $pos < count( $ids ) - 1 ) {
			self::nav( 'next', $is_profile ? __( 'Save and continue', 'autopotamus' ) : __( 'Next', 'autopotamus' ), true, $is_profile );
		} else {
			self::nav( 'finish', $is_profile ? __( 'Save and finish', 'autopotamus' ) : __( 'Finish', 'autopotamus' ), true, $is_profile );
		}
		echo '</div>';
		echo $is_profile ? '</form>' : '</div>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- fixed markup.
		$extra = array();
		foreach ( $steps as $step_def ) {
			if ( ! $step_def['core'] ) {
				$extra[] = (string) $step_def['title'];
			}
		}
		$quick_count = count( self::visible( 'quick' ) );
		if ( 'quick' === $state['path'] ) {
			/* translators: 1: number of quick steps, 2: number of extra steps, 3: names of the extra steps. */
			$path_note = sprintf( __( 'Quick start: %1$d steps, just what you need to begin. Advanced adds %2$d more steps: %3$s.', 'autopotamus' ), $quick_count, count( $extra ), implode( ', ', $extra ) );
		} else {
			/* translators: 1: number of all steps, 2: number of quick steps. */
			$path_note = sprintf( __( 'Advanced: all %1$d steps, including the optional ones. Quick start keeps only the %2$d steps you need to begin.', 'autopotamus' ), count( $steps ), $quick_count );
		}
		echo '<div class="ap-wizard__foot"><span class="ap-muted">' . esc_html( $path_note ) . '</span>';
		self::button( 'quick' === $state['path'] ? 'advanced' : 'quick', 'quick' === $state['path'] ? __( 'Switch to Advanced', 'autopotamus' ) : __( 'Switch to Quick start', 'autopotamus' ) );
		echo '</div></div>';
	}
}
