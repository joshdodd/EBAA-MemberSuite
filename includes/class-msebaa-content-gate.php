<?php

/**
 * Members-only content gating for posts, pages, and custom post types.
 *
 * @package Msebaa
 */

if (! defined('ABSPATH')) {
	exit;
}

/**
 * Entitlement checks, `the_content` denial, and REST redaction for
 * members-only posts, pages, and public custom post types.
 */
class Msebaa_Content_Gate
{

	/**
	 * Post meta key. Value `'1'` when Members Only is enabled; absent when not.
	 */
	public const META_KEY = '_msebaa_members_only';

	/**
	 * Whether the denial stylesheet has been queued for this request.
	 */
	private static bool $assets_queued = false;

	/**
	 * Register the singular content filter and the REST redaction hooks.
	 *
	 * Front-end only. Call from the plugin boot when `! is_admin()`.
	 * REST requests are not `is_admin()`, so they reach this path.
	 */
	public static function register(): void
	{
		// Priority 1 runs before do_shortcode so restricted bodies never execute.
		add_filter('the_content', array(__CLASS__, 'filter_content'), 1);

		// Post types are registered on `init`; `rest_api_init` runs after it.
		add_action('rest_api_init', array(__CLASS__, 'register_rest_filters'));
	}

	/**
	 * Public post types left out of the default Members Only list.
	 *
	 * Popup Maker's popups and popup themes are never viewed as singular
	 * pages, so the checkbox would have no effect there.
	 *
	 * @var string[]
	 */
	private const DEFAULT_EXCLUDED_POST_TYPES = array('popup', 'popup_theme');

	/**
	 * Post types that offer the Members Only checkbox and are gated on view.
	 *
	 * Every public post type with an admin UI except `attachment`, which has
	 * its own media-details checkbox and file protection, and the types in
	 * DEFAULT_EXCLUDED_POST_TYPES. Custom post types registered later are
	 * included automatically. Call on or after `init`.
	 *
	 * Filter `msebaa_members_only_post_types` to add or remove types.
	 *
	 * @return string[]
	 */
	public static function post_types(): array
	{
		$types = array_values(
			array_diff(
				get_post_types(
					array(
						'public'  => true,
						'show_ui' => true,
					),
					'names'
				),
				self::DEFAULT_EXCLUDED_POST_TYPES
			)
		);

		/**
		 * Post types that show the Members Only checkbox and are gated.
		 *
		 * @param string[] $types Post type names. `attachment` is always removed.
		 */
		$types = apply_filters('msebaa_members_only_post_types', $types);
		if (! is_array($types)) {
			return array();
		}

		$clean = array();
		foreach ($types as $type) {
			if (is_string($type) && 'attachment' !== $type && post_type_exists($type)) {
				$clean[] = $type;
			}
		}

		return array_values(array_unique($clean));
	}

	/**
	 * Post types whose stored content may hold links to a protected file.
	 *
	 * Every public post type except `attachment`, ignoring the
	 * `msebaa_members_only_post_types` filter: a type that is not gated can
	 * still link to a members-only file. Non-public types are skipped because
	 * some plugins keep serialized data in `post_content`.
	 *
	 * @return string[]
	 */
	public static function content_post_types(): array
	{
		$types = get_post_types(array('public' => true), 'names');
		unset($types['attachment']);

		return array_values($types);
	}

	/**
	 * Add REST redaction to every gated post type.
	 */
	public static function register_rest_filters(): void
	{
		foreach (self::post_types() as $post_type) {
			add_filter('rest_prepare_' . $post_type, array(__CLASS__, 'filter_rest_response'), 10, 2);
		}
	}

	/**
	 * Remove content and excerpt from REST responses for denied requesters.
	 *
	 * Mirrors how WordPress serves password-protected posts: `rendered`
	 * becomes empty and `protected` is true. Users who can edit the item keep
	 * the full response so the block editor never loads, and then saves, an
	 * empty body.
	 *
	 * @param mixed   $response REST response.
	 * @param WP_Post $post     Post being prepared.
	 * @return mixed
	 */
	public static function filter_rest_response($response, $post)
	{
		if (! $response instanceof WP_REST_Response || ! $post instanceof WP_Post) {
			return $response;
		}

		$post_id = (int) $post->ID;
		if (self::is_allowed($post_id) || current_user_can('edit_post', $post_id)) {
			return $response;
		}

		$data = $response->get_data();
		if (! is_array($data)) {
			return $response;
		}

		foreach (array('content', 'excerpt') as $field) {
			if (! isset($data[$field]) || ! is_array($data[$field])) {
				continue;
			}

			$data[$field]['rendered']  = '';
			$data[$field]['protected'] = true;
			unset($data[$field]['raw'], $data[$field]['block_version']);
		}

		// Yoast SEO builds og:description and similar tags from the body when no
		// meta description is set, and adds them to REST responses.
		unset($data['yoast_head'], $data['yoast_head_json']);

		$response->set_data($data);

		return $response;
	}

	/**
	 * Whether the item is flagged Members Only.
	 *
	 * @param int $post_id Post, page, custom post type item, or attachment ID.
	 */
	public static function is_members_only(int $post_id): bool
	{
		if ($post_id <= 0) {
			return false;
		}

		return '1' === (string) get_post_meta($post_id, self::META_KEY, true);
	}

	/**
	 * Shared entitlement predicate for posts, pages, custom post types, and media.
	 *
	 * Allowed when the item is not members-only, the requester has
	 * `manage_options`, or the requester is signed in with a cached
	 * benefits flag that is strictly true. Missing or unknown benefits
	 * fail closed.
	 *
	 * @param int $post_id Post, page, custom post type item, or attachment ID.
	 */
	public static function is_allowed(int $post_id): bool
	{
		if (! self::is_members_only($post_id)) {
			return true;
		}

		if (current_user_can('manage_options')) {
			return true;
		}

		if (is_user_logged_in() && function_exists('msebaa_receives_member_benefits') && msebaa_receives_member_benefits()) {
			return true;
		}

		return false;
	}

	/**
	 * Replace members-only body content on singular views of gated post types.
	 *
	 * Archives, search, and feeds are left unchanged so listing teasers stay visible.
	 *
	 * @param mixed $content Post content.
	 * @return mixed
	 */
	public static function filter_content($content)
	{
		if (! is_string($content) || is_admin() || is_feed()) {
			return $content;
		}

		// is_singular( array() ) matches every singular view, so an empty list must bail.
		$post_types = self::post_types();
		if (array() === $post_types || ! is_singular($post_types)) {
			return $content;
		}

		$post_id = get_the_ID();
		if (! is_numeric($post_id)) {
			return $content;
		}

		$post_id = (int) $post_id;
		if ($post_id <= 0 || self::is_allowed($post_id)) {
			return $content;
		}

		return self::denial_markup($post_id);
	}

	/**
	 * Choose the URL to open after a successful SSO when a return target was stored.
	 *
	 * Entitled visitors go to the original post, page, or gated download.
	 * Everyone else stays on the denial experience: the post or page itself
	 * (in-place message) or the login page with the file-denied message.
	 *
	 * @param string $return_url Validated local return URL, or empty.
	 */
	public static function redirect_after_sso(string $return_url): string
	{
		$return_url = esc_url_raw($return_url);
		if ('' === $return_url) {
			return '';
		}

		$post_id = self::post_id_from_url($return_url);
		if ($post_id <= 0 || ! self::is_members_only($post_id)) {
			return $return_url;
		}

		$post = get_post($post_id);
		if (! $post instanceof WP_Post) {
			return $return_url;
		}

		if (self::is_allowed($post_id)) {
			if ('attachment' === $post->post_type && class_exists('Msebaa_Media_Gate')) {
				return Msebaa_Media_Gate::download_url($post_id);
			}

			$permalink = get_permalink($post_id);
			return is_string($permalink) && '' !== $permalink ? $permalink : $return_url;
		}

		if ('attachment' === $post->post_type && class_exists('Msebaa_Media_Gate')) {
			return Msebaa_Media_Gate::denied_login_url($post_id);
		}

		$permalink = get_permalink($post_id);
		return is_string($permalink) && '' !== $permalink ? $permalink : $return_url;
	}

	/**
	 * Resolve a local return URL to a post, page, or attachment ID.
	 *
	 * @param string $url Candidate return URL.
	 */
	public static function post_id_from_url(string $url): int
	{
		$url = esc_url_raw($url);
		if ('' === $url || '' === (string) wp_validate_redirect($url, '')) {
			return 0;
		}

		$query = wp_parse_url($url, PHP_URL_QUERY);
		if (is_string($query) && '' !== $query) {
			$args = array();
			wp_parse_str($query, $args);
			if (isset($args['msebaa_download'])) {
				$attachment_id = absint($args['msebaa_download']);
				$attachment    = get_post($attachment_id);
				if ($attachment instanceof WP_Post && 'attachment' === $attachment->post_type) {
					return $attachment_id;
				}
			}
		}

		return absint(url_to_postid($url));
	}

	/**
	 * In-place denial message.
	 *
	 * Signed-out visitors get a sign-in link back to this item.
	 * Signed-in visitors get a sign-out link that returns to the site home.
	 *
	 * @param int $post_id Gated item ID.
	 */
	public static function denial_markup(int $post_id): string
	{
		$permalink = get_permalink($post_id);
		$target    = is_string($permalink) ? $permalink : '';

		if (is_user_logged_in()) {
			$action_url   = function_exists('msebaa_get_logout_url') ? msebaa_get_logout_url(home_url('/')) : home_url('/');
			$action_label = __('Sign out', 'membersuite-ebaa');
		} else {
			$action_url   = function_exists('msebaa_get_login_url') ? msebaa_get_login_url($target) : home_url('/');
			$action_label = __('Sign in', 'membersuite-ebaa');
		}

		$message = Msebaa_Settings::content_denial_message();

		self::enqueue_assets();

		$html  = '<div class="msebaa-members-only" role="status">';
		$html .= '<p>' . nl2br( esc_html( $message ) ) . '</p>';
		$html .= '<p class="msebaa-members-only__actions"><a class="msebaa-members-only__action" href="' . esc_url( $action_url ) . '">' . esc_html( $action_label ) . '</a></p>';
		$html .= '</div>';

		return $html;
	}

	/**
	 * Enqueue denial styles when the message is rendered.
	 *
	 * `the_content` runs after `wp_head`, so the stylesheet prints in the footer.
	 */
	private static function enqueue_assets(): void
	{
		if (self::$assets_queued) {
			return;
		}

		self::$assets_queued = true;

		wp_enqueue_style(
			'msebaa-members-only',
			MSEBAA_PLUGIN_URL . 'public/css/msebaa-members-only.css',
			array(),
			MSEBAA_VERSION
		);
	}
}
