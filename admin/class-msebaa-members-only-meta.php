<?php
/**
 * Members Only controls: sidebar meta box and list-table Quick Edit checkbox
 * for posts, pages, and public custom post types; media-details checkbox for
 * attachments.
 *
 * @package Msebaa
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Saves `_msebaa_members_only` when the editor has edit capability for the item.
 */
class Msebaa_Members_Only_Meta {

	/**
	 * Nonce action for the meta box save.
	 */
	public const NONCE_ACTION = 'msebaa_members_only_save';

	/**
	 * Nonce field name.
	 */
	public const NONCE_FIELD = 'msebaa_members_only_nonce';

	/**
	 * Column key on the posts list table. Quick Edit only renders custom
	 * fields for registered columns.
	 */
	public const COLUMN = 'msebaa_members_only';

	/**
	 * Register the meta box, list column, Quick Edit field, the media-details
	 * field, and save-failure notices.
	 */
	public static function register(): void {
		add_action( 'add_meta_boxes', array( __CLASS__, 'add_meta_boxes' ) );
		add_action( 'admin_init', array( __CLASS__, 'register_list_columns' ) );
		add_action( 'add_inline_data', array( __CLASS__, 'render_inline_data' ), 10, 2 );
		add_action( 'admin_footer-edit.php', array( __CLASS__, 'render_quick_edit_template' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'enqueue_list_assets' ) );
		add_action( 'save_post', array( __CLASS__, 'save' ), 10, 2 );
		add_action( 'admin_notices', array( __CLASS__, 'render_admin_notice' ) );
		add_filter( 'attachment_fields_to_edit', array( __CLASS__, 'attachment_fields' ), 10, 2 );
		add_filter( 'attachment_fields_to_save', array( __CLASS__, 'save_attachment_fields' ), 10, 2 );
	}

	/**
	 * Add the checkbox meta box to every gated post type.
	 *
	 * See Msebaa_Content_Gate::post_types(). Attachments use the media-details
	 * field only, so Edit Media does not show a second sidebar checkbox.
	 */
	public static function add_meta_boxes(): void {
		foreach ( Msebaa_Content_Gate::post_types() as $post_type ) {
			add_meta_box(
				'msebaa_members_only',
				__( 'Members Only', 'membersuite-ebaa' ),
				array( __CLASS__, 'render' ),
				$post_type,
				'side',
				'default',
				array(
					'__block_editor_compatible_meta_box' => true,
				)
			);
		}
	}

	/**
	 * Render the Members Only checkbox.
	 *
	 * @param WP_Post $post Current post.
	 */
	public static function render( WP_Post $post ): void {
		wp_nonce_field( self::NONCE_ACTION, self::NONCE_FIELD );

		$checked = self::is_flagged( $post->ID );
		?>
		<p>
			<label for="msebaa_members_only">
				<input
					type="checkbox"
					id="msebaa_members_only"
					name="msebaa_members_only"
					value="1"
					<?php checked( $checked ); ?>
				/>
				<?php echo esc_html__( 'Members Only', 'membersuite-ebaa' ); ?>
			</label>
		</p>
		<p class="description">
			<?php echo esc_html__( 'Only signed-in members can access this item. Site administrators can still open it.', 'membersuite-ebaa' ); ?>
		</p>
		<?php
	}

	/**
	 * Add the Members Only column to every gated post type's list table.
	 *
	 * Runs on `admin_init` so custom post types are registered, and so the
	 * column is also present when Quick Edit re-renders a row over admin-ajax.
	 */
	public static function register_list_columns(): void {
		foreach ( Msebaa_Content_Gate::post_types() as $post_type ) {
			add_filter( "manage_{$post_type}_posts_columns", array( __CLASS__, 'add_list_column' ) );
			add_action( "manage_{$post_type}_posts_custom_column", array( __CLASS__, 'render_list_column' ), 10, 2 );
		}
	}

	/**
	 * Insert the column before Date, or at the end when there is no Date column.
	 *
	 * @param array<string, string> $columns Existing columns.
	 * @return array<string, string>
	 */
	public static function add_list_column( array $columns ): array {
		$label = __( 'Members Only', 'membersuite-ebaa' );
		if ( ! isset( $columns['date'] ) ) {
			$columns[ self::COLUMN ] = $label;
			return $columns;
		}

		$out = array();
		foreach ( $columns as $key => $value ) {
			if ( 'date' === $key ) {
				$out[ self::COLUMN ] = $label;
			}
			$out[ $key ] = $value;
		}

		return $out;
	}

	/**
	 * Print the column cell.
	 *
	 * Column visibility can be changed by Screen Options or Admin Columns Pro,
	 * so Quick Edit reads the flag from render_inline_data() instead.
	 *
	 * @param string $column  Column key.
	 * @param int    $post_id Post ID.
	 */
	public static function render_list_column( string $column, int $post_id ): void {
		if ( self::COLUMN !== $column ) {
			return;
		}

		if ( self::is_flagged( $post_id ) ) {
			echo esc_html__( 'Yes', 'membersuite-ebaa' );
			return;
		}

		echo '<span aria-hidden="true">&#8212;</span><span class="screen-reader-text">' . esc_html__( 'No', 'membersuite-ebaa' ) . '</span>';
	}

	/**
	 * Add the flag to the row's hidden Quick Edit data (`#inline_{ID}`).
	 *
	 * WordPress prints this block for every editable row whatever columns
	 * are shown.
	 *
	 * @param WP_Post      $post             Row post.
	 * @param WP_Post_Type $post_type_object Row post type.
	 */
	public static function render_inline_data( WP_Post $post, $post_type_object ): void {
		if ( ! in_array( $post->post_type, Msebaa_Content_Gate::post_types(), true ) ) {
			return;
		}

		echo '<div class="msebaa_members_only">' . ( self::is_flagged( (int) $post->ID ) ? '1' : '0' ) . '</div>';
	}

	/**
	 * Print the Quick Edit checkbox as a template for the list-screen script.
	 *
	 * `quick_edit_custom_box` only fires for columns in the current layout,
	 * which Admin Columns Pro can replace, so the script inserts this into
	 * the Quick Edit row instead. Saved by save() through the same nonce.
	 */
	public static function render_quick_edit_template(): void {
		if ( ! self::is_gated_list_screen() ) {
			return;
		}
		?>
		<template id="msebaa-quick-edit-template">
			<fieldset class="inline-edit-col-right msebaa-quick-edit">
				<div class="inline-edit-col">
					<input type="hidden" name="<?php echo esc_attr( self::NONCE_FIELD ); ?>" value="<?php echo esc_attr( wp_create_nonce( self::NONCE_ACTION ) ); ?>" />
					<label class="alignleft">
						<input type="checkbox" name="msebaa_members_only" value="1" />
						<span class="checkbox-title"><?php echo esc_html__( 'Members Only', 'membersuite-ebaa' ); ?></span>
					</label>
				</div>
			</fieldset>
		</template>
		<?php
	}

	/**
	 * Whether the current admin screen is the list table of a gated post type.
	 */
	private static function is_gated_list_screen(): bool {
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;

		return $screen
			&& 'edit' === $screen->base
			&& in_array( $screen->post_type, Msebaa_Content_Gate::post_types(), true );
	}

	/**
	 * Load the Quick Edit script on list screens of gated post types.
	 *
	 * @param string $hook_suffix Current admin page.
	 */
	public static function enqueue_list_assets( string $hook_suffix ): void {
		if ( 'edit.php' !== $hook_suffix || ! self::is_gated_list_screen() ) {
			return;
		}

		wp_enqueue_script(
			'msebaa-quick-edit',
			MSEBAA_PLUGIN_URL . 'admin/js/msebaa-quick-edit.js',
			array( 'jquery', 'inline-edit-post' ),
			MSEBAA_VERSION,
			true
		);
	}

	/**
	 * Persist the checkbox from the post editor or Quick Edit.
	 *
	 * Users who cannot edit the item, or requests without a valid nonce,
	 * do not change the flag. Missing nonce also covers autosave, bulk edit,
	 * and REST saves that did not include this meta box.
	 *
	 * @param int     $post_id Post ID.
	 * @param WP_Post $post    Post object.
	 */
	public static function save( int $post_id, WP_Post $post ): void {
		if ( ! in_array( $post->post_type, Msebaa_Content_Gate::post_types(), true ) ) {
			return;
		}

		if ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) {
			return;
		}

		if ( wp_is_post_revision( $post_id ) || wp_is_post_autosave( $post_id ) ) {
			return;
		}

		if ( ! isset( $_POST[ self::NONCE_FIELD ] ) ) {
			return;
		}

		$nonce = sanitize_text_field( wp_unslash( $_POST[ self::NONCE_FIELD ] ) );
		if ( ! wp_verify_nonce( $nonce, self::NONCE_ACTION ) ) {
			return;
		}

		if ( ! current_user_can( 'edit_post', $post_id ) ) {
			return;
		}

		$checked = isset( $_POST['msebaa_members_only'] )
			&& '1' === sanitize_text_field( wp_unslash( $_POST['msebaa_members_only'] ) );

		self::store_flag( $post_id, $checked );
	}

	/**
	 * Checkbox on the media modal / attachment compat form.
	 *
	 * The modal does not render meta boxes. WordPress verifies its own
	 * media nonce before `attachment_fields_to_save`; this field still
	 * re-checks `edit_post` on save.
	 *
	 * @param array<string, mixed> $form_fields Existing fields.
	 * @param WP_Post              $post        Attachment.
	 * @return array<string, mixed>
	 */
	public static function attachment_fields( array $form_fields, WP_Post $post ): array {
		if ( ! current_user_can( 'edit_post', $post->ID ) ) {
			return $form_fields;
		}

		$checked = self::is_flagged( $post->ID );
		$post_id = (int) $post->ID;

		$html  = '<input type="hidden" name="attachments[' . $post_id . '][msebaa_members_only_present]" value="1" />';
		$html .= '<input type="checkbox" name="attachments[' . $post_id . '][msebaa_members_only]" value="1" ' . checked( $checked, true, false ) . ' />';

		$form_fields['msebaa_members_only'] = array(
			'label' => __( 'Members Only', 'membersuite-ebaa' ),
			'input' => 'html',
			'html'  => $html,
			'helps' => __( 'Only signed-in members can access this file. Site administrators can still open it.', 'membersuite-ebaa' ),
		);

		return $form_fields;
	}

	/**
	 * Save the media-modal checkbox.
	 *
	 * @param array<string, mixed> $post       Attachment post data.
	 * @param array<string, mixed> $attachment Submitted attachment fields.
	 * @return array<string, mixed>
	 */
	public static function save_attachment_fields( array $post, array $attachment ): array {
		$post_id = isset( $post['ID'] ) ? (int) $post['ID'] : 0;
		if ( $post_id <= 0 || empty( $attachment['msebaa_members_only_present'] ) ) {
			return $post;
		}

		if ( ! current_user_can( 'edit_post', $post_id ) ) {
			return $post;
		}

		$checked = isset( $attachment['msebaa_members_only'] ) && '1' === (string) $attachment['msebaa_members_only'];
		if ( class_exists( 'Msebaa_Media_Gate' ) ) {
			Msebaa_Media_Gate::apply_members_only( $post_id, $checked );
			return $post;
		}

		self::store_flag( $post_id, $checked );

		return $post;
	}

	/**
	 * Remember a members-only save error for the current user.
	 *
	 * @param string $message Already translated admin message.
	 */
	public static function queue_error( string $message ): void {
		$user_id = get_current_user_id();
		if ( $user_id <= 0 || '' === $message ) {
			return;
		}

		set_transient( self::error_transient_key( $user_id ), $message, MINUTE_IN_SECONDS );
	}

	/**
	 * Show a queued members-only save error once.
	 */
	public static function render_admin_notice(): void {
		$user_id = get_current_user_id();
		if ( $user_id <= 0 ) {
			return;
		}

		$key     = self::error_transient_key( $user_id );
		$message = get_transient( $key );
		if ( ! is_string( $message ) || '' === $message ) {
			return;
		}

		delete_transient( $key );

		echo '<div class="notice notice-error"><p>' . esc_html( $message ) . '</p></div>';
	}

	/**
	 * Transient key for a user's members-only save error.
	 *
	 * @param int $user_id User ID.
	 */
	private static function error_transient_key( int $user_id ): string {
		return 'msebaa_media_admin_error_' . $user_id;
	}

	/**
	 * Whether the members-only flag is stored.
	 *
	 * @param int $post_id Post ID.
	 */
	private static function is_flagged( int $post_id ): bool {
		return '1' === (string) get_post_meta( $post_id, Msebaa_Content_Gate::META_KEY, true );
	}

	/**
	 * Write or remove the members-only flag.
	 *
	 * @param int  $post_id Post ID.
	 * @param bool $enabled True stores `'1'`; false deletes the meta.
	 */
	private static function store_flag( int $post_id, bool $enabled ): void {
		if ( $enabled ) {
			update_post_meta( $post_id, Msebaa_Content_Gate::META_KEY, '1' );
			return;
		}

		delete_post_meta( $post_id, Msebaa_Content_Gate::META_KEY );
	}
}
