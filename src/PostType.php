<?php
/**
 * The job post type, its meta and the "Job details" panel (SPEC §9 PostType, flow F1).
 *
 * @package Performant\Careers
 */

namespace Performant\Careers;

use Performant\Careers\Admin\Notice;
use WP_Error;
use WP_Post;

/**
 * Registers perfcareers_job and its meta, draws the fields panel and saves it through Fields.
 */
final class PostType {

	const TYPE     = 'perfcareers_job';
	const CATEGORY = 'perfcareers_category';
	const NONCE    = 'perfcareers_job_fields';
	const ACTION   = 'perfcareers_job_fields';
	const KEEP     = 'perfcareers_keep_data';
	const GROUP    = 'perfcareers_settings';

	/**
	 * Hook into WordPress.
	 */
	public function hook(): void {
		add_action( 'init', array( $this, 'register' ) );
		add_action( 'add_meta_boxes_' . self::TYPE, array( $this, 'add_meta_box' ) );
		add_action( 'save_post_' . self::TYPE, array( $this, 'save' ) );
		add_action( 'admin_init', array( $this, 'register_settings' ) );
		add_action( 'admin_menu', array( $this, 'add_settings_page' ) );
	}

	/**
	 * Register the post type, its category taxonomy and every job meta key.
	 */
	public function register(): void {
		/**
		 * Filters the capability base of the job type. An editor can add jobs with the default, post.
		 *
		 * @param string $base Capability type.
		 */
		$base = (string) apply_filters( 'perfcareers_capability', 'post' );

		register_post_type(
			self::TYPE,
			array(
				'labels'            => $this->labels(),
				'public'            => true,
				'show_in_rest'      => true,
				'has_archive'       => false,
				// SPEC §9 declares the type's own menu only; no "New → Job" node in the admin bar (QUALITY §3, no-nags).
				'show_in_admin_bar' => false,
				'rewrite'           => array( 'slug' => 'jobs' ),
				// custom-fields is what exposes the meta to REST; the classic Custom Fields box is removed again below.
				'supports'          => array( 'title', 'editor', 'revisions', 'custom-fields' ),
				'menu_icon'         => 'dashicons-businessperson',
				'capability_type'   => $base,
				'map_meta_cap'      => true,
			)
		);

		$this->register_category();

		foreach ( Fields::keys() as $key ) {
			register_post_meta(
				self::TYPE,
				$key,
				array(
					'type'              => 'string',
					'single'            => true,
					'show_in_rest'      => true,
					'sanitize_callback' => static function ( $value ) use ( $key ) {
						$clean = Fields::sanitise( $key, $value );
						return is_wp_error( $clean ) ? '' : $clean;
					},
					'auth_callback'     => static function ( $allowed, $meta_key, $post_id ) {
						return current_user_can( 'edit_post', $post_id );
					},
				)
			);
		}
	}

	/**
	 * Register job categories (SPEC F9): for organising jobs in the admin only, so no archive, feed or query var.
	 * Capabilities are WordPress's taxonomy defaults: manage_categories creates and renames, edit_posts assigns.
	 */
	private function register_category(): void {
		register_taxonomy(
			self::CATEGORY,
			self::TYPE,
			array(
				'labels'             => array(
					'name'          => __( 'Categories', 'performant-careers' ),
					'singular_name' => __( 'Category', 'performant-careers' ),
					'menu_name'     => __( 'Categories', 'performant-careers' ),
					'all_items'     => __( 'All Categories', 'performant-careers' ),
					'edit_item'     => __( 'Edit Category', 'performant-careers' ),
					'view_item'     => __( 'View Category', 'performant-careers' ),
					'update_item'   => __( 'Update Category', 'performant-careers' ),
					'add_new_item'  => __( 'Add New Category', 'performant-careers' ),
					'new_item_name' => __( 'New Category Name', 'performant-careers' ),
					'parent_item'   => __( 'Parent Category', 'performant-careers' ),
					'search_items'  => __( 'Search Categories', 'performant-careers' ),
					'not_found'     => __( 'No categories found.', 'performant-careers' ),
					'back_to_items' => __( '&larr; Go to Categories', 'performant-careers' ),
				),
				'hierarchical'       => true,
				'public'             => false,
				'publicly_queryable' => false,
				'rewrite'            => false,
				'query_var'          => false,
				'show_ui'            => true,
				'show_in_menu'       => true,
				'show_in_rest'       => true,
				'show_admin_column'  => true,
				'show_in_nav_menus'  => false,
				'show_tagcloud'      => false,
				'show_in_quick_edit' => true,
			)
		);
	}

	/**
	 * Register the one setting, "Keep data" (SPEC §9).
	 */
	public function register_settings(): void {
		register_setting(
			self::GROUP,
			self::KEEP,
			array(
				'type'              => 'boolean',
				'default'           => false,
				'sanitize_callback' => 'rest_sanitize_boolean',
				'autoload'          => false,
			)
		);
	}

	/**
	 * Add Settings under the Jobs menu.
	 */
	public function add_settings_page(): void {
		add_submenu_page(
			'edit.php?post_type=' . self::TYPE,
			__( 'Job settings', 'performant-careers' ),
			__( 'Settings', 'performant-careers' ),
			'manage_options',
			'perfcareers-settings',
			array( $this, 'render_settings' )
		);
	}

	/**
	 * Draw the settings page: one checkbox.
	 */
	public function render_settings(): void {
		echo '<div class="wrap"><h1>' . esc_html__( 'Job settings', 'performant-careers' ) . '</h1>';
		settings_errors(); // Core only prints these on its own Settings screens; without it a refused key says nothing.
		echo '<form method="post" action="options.php">';
		settings_fields( self::GROUP );
		echo '<table class="form-table" role="presentation"><tbody><tr><th scope="row">' . esc_html__( 'Keep data', 'performant-careers' ) . '</th><td><label for="' . esc_attr( self::KEEP ) . '">';
		echo '<input type="hidden" name="' . esc_attr( self::KEEP ) . '" value="0" />';
		echo '<input type="checkbox" id="' . esc_attr( self::KEEP ) . '" name="' . esc_attr( self::KEEP ) . '" value="1" ' . checked( (bool) get_option( self::KEEP, false ), true, false ) . ' /> '; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- checked() returns a fixed attribute.
		echo esc_html__( 'Keep jobs when the plugin is deleted', 'performant-careers' ) . '</label></td></tr></tbody></table>';
		do_settings_sections( 'perfcareers-settings' );
		submit_button();
		echo '</form></div>';
	}

	/**
	 * Labels in plain words.
	 *
	 * @return array<string,string>
	 */
	private function labels(): array {
		return array(
			'name'               => __( 'Jobs', 'performant-careers' ),
			'singular_name'      => __( 'Job', 'performant-careers' ),
			'add_new'            => __( 'Add New', 'performant-careers' ),
			'add_new_item'       => __( 'Add New Job', 'performant-careers' ),
			'edit_item'          => __( 'Edit Job', 'performant-careers' ),
			'new_item'           => __( 'New Job', 'performant-careers' ),
			'view_item'          => __( 'View Job', 'performant-careers' ),
			'search_items'       => __( 'Search Jobs', 'performant-careers' ),
			'not_found'          => __( 'No jobs yet. Add one.', 'performant-careers' ),
			'not_found_in_trash' => __( 'No jobs in the Bin.', 'performant-careers' ),
			'all_items'          => __( 'All Jobs', 'performant-careers' ),
			'menu_name'          => __( 'Jobs', 'performant-careers' ),
		);
	}

	/**
	 * Add the one classic meta box, which works in the block and the classic editor.
	 */
	public function add_meta_box(): void {
		add_meta_box( 'perfcareers_details', __( 'Job details', 'performant-careers' ), array( $this, 'render' ), self::TYPE, 'normal', 'high' );
		remove_meta_box( 'postcustom', self::TYPE, 'normal' );
	}

	/**
	 * Draw the fields.
	 *
	 * @param WP_Post $post The job.
	 */
	public function render( WP_Post $post ): void {
		wp_nonce_field( self::ACTION, self::NONCE );
		Notice::render( $post );
		$value = function ( string $key ) use ( $post ): string {
			return (string) get_post_meta( $post->ID, $key, true );
		};

		$organisation = $value( Fields::ORGANISATION );
		if ( '' === $organisation && 'auto-draft' === $post->post_status ) {
			$organisation = get_bloginfo( 'name' );
		}

		echo '<table class="form-table" role="presentation"><tbody>';
		$this->row( Fields::ORGANISATION, __( 'Organisation', 'performant-careers' ), $this->input( Fields::ORGANISATION, $organisation ) );
		$this->row( Fields::LOCATION, __( 'Location', 'performant-careers' ), $this->input( Fields::LOCATION, $value( Fields::LOCATION ) ) );
		$this->row( Fields::REGION, __( 'Region', 'performant-careers' ), $this->input( Fields::REGION, $value( Fields::REGION ) ) );
		$this->row( Fields::COUNTRY, __( 'Country (two letters, such as GB)', 'performant-careers' ), $this->input( Fields::COUNTRY, $value( Fields::COUNTRY ), 'text', 'maxlength="2"' ) );
		$this->row( Fields::REMOTE, __( 'Remote', 'performant-careers' ), $this->checkbox( Fields::REMOTE, '1' === $value( Fields::REMOTE ) ) );
		$this->row( Fields::EMPLOYMENT_TYPE, __( 'Employment type', 'performant-careers' ), $this->select( Fields::EMPLOYMENT_TYPE, Fields::EMPLOYMENT_TYPES, $value( Fields::EMPLOYMENT_TYPE ) ) );
		$this->row( Fields::END_DATE, __( 'Closing date', 'performant-careers' ), $this->input( Fields::END_DATE, $value( Fields::END_DATE ), 'date' ) );

		$apply = $this->input( Fields::APPLY, $value( Fields::APPLY ), 'text' );
		if ( '' === $value( Fields::APPLY ) ) {
			$apply .= '<p class="description">' . esc_html__( 'Add an apply link that starts with https://, http:// or mailto:.', 'performant-careers' ) . '</p>';
		}
		$this->row( Fields::APPLY, __( 'Apply link', 'performant-careers' ), $apply );

		$this->row( Fields::SALARY_MIN, __( 'Salary from', 'performant-careers' ), $this->input( Fields::SALARY_MIN, $value( Fields::SALARY_MIN ), 'text', 'inputmode="decimal"' ) );
		$this->row( Fields::SALARY_MAX, __( 'Salary to', 'performant-careers' ), $this->input( Fields::SALARY_MAX, $value( Fields::SALARY_MAX ), 'text', 'inputmode="decimal"' ) );
		$this->row( Fields::SALARY_CURRENCY, __( 'Currency (such as GBP)', 'performant-careers' ), $this->input( Fields::SALARY_CURRENCY, $value( Fields::SALARY_CURRENCY ), 'text', 'maxlength="3"' ) );
		$this->row( Fields::SALARY_UNIT, __( 'Salary period', 'performant-careers' ), $this->select( Fields::SALARY_UNIT, Fields::SALARY_UNITS, $value( Fields::SALARY_UNIT ) ) );
		echo '</tbody></table>';

		$ping = ( new Indexing\Notifier() )->status_message( $post );
		if ( '' !== $ping ) {
			echo '<p class="perfcareers-indexing-status description">' . esc_html( $ping ) . '</p>';
		}
	}

	/**
	 * One table row. The control is built by this class from escaped parts.
	 *
	 * @param string $key     Field id.
	 * @param string $label   Label text.
	 * @param string $control Escaped HTML.
	 */
	private function row( string $key, string $label, string $control ): void {
		echo '<tr><th scope="row"><label for="' . esc_attr( $key ) . '">' . esc_html( $label ) . '</label></th><td>' . $control . '</td></tr>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Built from escaped parts.
	}

	/**
	 * A text-like input.
	 *
	 * @param string $key   Field name.
	 * @param string $value Current value.
	 * @param string $type  Input type.
	 * @param string $extra Fixed attributes written in this file, not user input.
	 * @return string
	 */
	private function input( string $key, string $value, string $type = 'text', string $extra = '' ): string {
		return '<input type="' . esc_attr( $type ) . '" class="regular-text" id="' . esc_attr( $key ) . '" name="' . esc_attr( $key ) . '" value="' . esc_attr( $value ) . '" ' . $extra . ' />';
	}

	/**
	 * The Remote checkbox.
	 *
	 * @param string $key     Field name.
	 * @param bool   $checked Whether it is on.
	 * @return string
	 */
	private function checkbox( string $key, bool $checked ): string {
		return '<input type="checkbox" id="' . esc_attr( $key ) . '" name="' . esc_attr( $key ) . '" value="1" ' . checked( $checked, true, false ) . ' />';
	}

	/**
	 * A select with an empty first choice.
	 *
	 * @param string   $key     Field name.
	 * @param string[] $options Allowed values.
	 * @param string   $current Current value.
	 * @return string
	 */
	private function select( string $key, array $options, string $current ): string {
		$html = '<select id="' . esc_attr( $key ) . '" name="' . esc_attr( $key ) . '"><option value="">&mdash;</option>';
		foreach ( $options as $option ) {
			$html .= '<option value="' . esc_attr( $option ) . '"' . selected( $current, $option, false ) . '>' . esc_html( ucwords( strtolower( str_replace( '_', ' ', $option ) ) ) ) . '</option>';
		}
		return $html . '</select>';
	}

	/**
	 * Save the panel: nonce and capability first, then each value through Fields.
	 *
	 * @param int $post_id Job id.
	 */
	public function save( int $post_id ): void {
		if ( $post_id < 1 || wp_is_post_autosave( $post_id ) || wp_is_post_revision( $post_id ) ) {
			return;
		}
		$nonce = isset( $_POST[ self::NONCE ] ) ? sanitize_text_field( wp_unslash( $_POST[ self::NONCE ] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- This is the nonce.
		if ( ! wp_verify_nonce( $nonce, self::ACTION ) || ! current_user_can( 'edit_post', $post_id ) ) {
			return;
		}

		$clean = array();
		foreach ( Fields::keys() as $key ) {
			$raw           = isset( $_POST[ $key ] ) ? wp_unslash( $_POST[ $key ] ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput -- Verified above; Fields cleans it.
			$clean[ $key ] = Fields::sanitise( $key, $raw );
		}
		if ( ! is_wp_error( $clean[ Fields::SALARY_MIN ] ) && ! is_wp_error( $clean[ Fields::SALARY_MAX ] ) && is_wp_error( Fields::salary_range( $clean[ Fields::SALARY_MIN ], $clean[ Fields::SALARY_MAX ] ) ) ) {
			$clean[ Fields::SALARY_MAX ] = new WP_Error( 'perfcareers_invalid_salary', 'range' );
		}

		foreach ( $clean as $key => $value ) {
			if ( is_wp_error( $value ) || '' === $value ) {
				delete_post_meta( $post_id, $key );
			} else {
				update_post_meta( $post_id, $key, $value );
			}
		}
	}
}
