<?php
/**
 * Plugin Name: Headless WP
 * Description: Locks down a WordPress site used as a headless CMS. Turn off comments, login hints, user discovery, feeds, head tags, XML-RPC, and the public REST API, and keep the site out of search engines.
 * Version: 1.3.3
 * Requires at least: 5.7
 * Requires PHP: 7.4
 * License: GPL-2.0-or-later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain: headless-wp
 *
 * @package Headless_WP
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Headless lock-down settings and runtime filters.
 */
final class Headless_WP {

	const OPTION = 'headless_wp_settings';

	const PAGE = 'headless-wp';

	/**
	 * Wire admin UI and front-end lock-down.
	 */
	public static function boot() {
		$self = new self();

		add_action( 'plugins_loaded', array( $self, 'apply' ), 0 );
		add_action( 'admin_menu', array( $self, 'register_page' ) );
		add_action( 'admin_init', array( $self, 'register_settings' ) );
		add_filter( 'plugin_action_links_' . plugin_basename( __FILE__ ), array( $self, 'action_links' ) );

		// Registered on every request so a flush during save sees the new setting.
		add_filter( 'author_rewrite_rules', array( __CLASS__, 'filter_author_rewrite_rules' ) );
		add_action( 'add_option_' . self::OPTION, array( __CLASS__, 'flush_author_rewrites_on_add' ), 10, 2 );
		add_action( 'update_option_' . self::OPTION, array( __CLASS__, 'flush_author_rewrites_on_update' ), 10, 2 );
		register_deactivation_hook( __FILE__, array( __CLASS__, 'deactivate' ) );
	}

	/**
	 * Default values. Comments start closed. The other locks stay off until checked.
	 *
	 * @return array{disable_comments:int,disable_login_hints:int,disable_user_discovery:int,disable_feeds_head:int,disable_xmlrpc:int,disable_rest:int,noindex:int}
	 */
	public static function defaults() {
		return array(
			'disable_comments'       => 1,
			'disable_login_hints'    => 0,
			'disable_user_discovery' => 0,
			'disable_feeds_head'     => 0,
			'disable_xmlrpc'         => 0,
			'disable_rest'           => 0,
			'noindex'                => 0,
		);
	}

	/**
	 * Saved settings merged over the defaults.
	 *
	 * @return array{disable_comments:int,disable_login_hints:int,disable_user_discovery:int,disable_feeds_head:int,disable_xmlrpc:int,disable_rest:int,noindex:int}
	 */
	public static function get() {
		$saved = get_option( self::OPTION, array() );

		if ( ! is_array( $saved ) ) {
			$saved = array();
		}

		$settings = array_merge( self::defaults(), array_intersect_key( $saved, self::defaults() ) );

		foreach ( $settings as $key => $value ) {
			$settings[ $key ] = (int) (bool) $value;
		}

		return $settings;
	}

	/**
	 * Tools → Headless WP.
	 */
	public function register_page() {
		add_management_page(
			__( 'Headless WP', 'headless-wp' ),
			__( 'Headless WP', 'headless-wp' ),
			'manage_options',
			self::PAGE,
			array( $this, 'render_page' )
		);
	}

	/**
	 * Register the single options row used by the checkboxes.
	 */
	public function register_settings() {
		register_setting(
			'headless_wp',
			self::OPTION,
			array(
				'type'              => 'array',
				'sanitize_callback' => array( $this, 'sanitize' ),
				'default'           => self::defaults(),
				'show_in_rest'      => false,
			)
		);
	}

	/**
	 * Missing checkboxes are saved as off.
	 *
	 * @param mixed $input Raw POSTed settings.
	 * @return array{disable_comments:int,disable_login_hints:int,disable_user_discovery:int,disable_feeds_head:int,disable_xmlrpc:int,disable_rest:int,noindex:int}
	 */
	public function sanitize( $input ) {
		$clean = self::defaults();

		if ( ! is_array( $input ) ) {
			return $clean;
		}

		foreach ( array_keys( $clean ) as $key ) {
			$clean[ $key ] = empty( $input[ $key ] ) ? 0 : 1;
		}

		return $clean;
	}

	/**
	 * Settings screen.
	 */
	public function render_page() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}

		$settings = self::get();
		$name     = self::OPTION;
		?>
		<div class="wrap">
			<h1><?php echo esc_html( get_admin_page_title() ); ?></h1>
			<p><?php esc_html_e( 'Lock down this WordPress install when another frontend serves the public site. Comments start closed. The other locks stay off until you check them.', 'headless-wp' ); ?></p>

			<form action="options.php" method="post">
				<?php settings_fields( 'headless_wp' ); ?>

				<table class="form-table" role="presentation">
					<tr>
						<th scope="row"><?php esc_html_e( 'Comments', 'headless-wp' ); ?></th>
						<td>
							<label for="headless-wp-disable-comments">
								<input
									type="checkbox"
									id="headless-wp-disable-comments"
									name="<?php echo esc_attr( $name ); ?>[disable_comments]"
									value="1"
									<?php checked( $settings['disable_comments'], 1 ); ?>
								/>
								<?php esc_html_e( 'Turn off comments', 'headless-wp' ); ?>
							</label>
							<p class="description"><?php esc_html_e( 'Starts on. Closes the comment form, comment feeds, pingbacks, and new comments through the REST API, XML-RPC, and GraphQL.', 'headless-wp' ); ?></p>
						</td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'Login', 'headless-wp' ); ?></th>
						<td>
							<label for="headless-wp-login-hints">
								<input
									type="checkbox"
									id="headless-wp-login-hints"
									name="<?php echo esc_attr( $name ); ?>[disable_login_hints]"
									value="1"
									<?php checked( $settings['disable_login_hints'], 1 ); ?>
								/>
								<?php esc_html_e( 'Turn off login hints', 'headless-wp' ); ?>
							</label>
							<p class="description"><?php esc_html_e( 'Turns off:', 'headless-wp' ); ?></p>
							<ul class="ul-disc">
								<li><?php esc_html_e( 'Public registration on the login screen, in Settings → General (“Anyone can register”), and through the GraphQL registerUser mutation.', 'headless-wp' ); ?></li>
								<li><?php esc_html_e( 'Separate failed-login messages. An unknown username, an unknown email, and a wrong password all return: “The username or password you entered is incorrect.”', 'headless-wp' ); ?></li>
								<li><?php esc_html_e( 'The lost-password hint. An unknown username or email gets the same “check your email” response as an account that exists. The reset email is sent only when the account exists.', 'headless-wp' ); ?></li>
							</ul>
						</td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'Users', 'headless-wp' ); ?></th>
						<td>
							<label for="headless-wp-user-discovery">
								<input
									type="checkbox"
									id="headless-wp-user-discovery"
									name="<?php echo esc_attr( $name ); ?>[disable_user_discovery]"
									value="1"
									<?php checked( $settings['disable_user_discovery'], 1 ); ?>
								/>
								<?php esc_html_e( 'Turn off user discovery', 'headless-wp' ); ?>
							</label>
							<p class="description"><?php esc_html_e( 'Turns off:', 'headless-wp' ); ?></p>
							<ul class="ul-disc">
								<li><?php esc_html_e( 'Requests such as /?author=1 and /?author_name=username. Every one of these returns the same 404, so a valid user id no longer redirects to an author archive.', 'headless-wp' ); ?></li>
								<li><?php esc_html_e( 'Author archives such as /author/username/, including author feeds and the users sitemap.', 'headless-wp' ); ?></li>
								<li><?php esc_html_e( 'Public requests to /wp/v2/users and /wp/v2/users/{id}. Signed-in users and application passwords can still read those routes, so the block editor keeps working.', 'headless-wp' ); ?></li>
							</ul>
						</td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'Feeds and head', 'headless-wp' ); ?></th>
						<td>
							<label for="headless-wp-feeds-head">
								<input
									type="checkbox"
									id="headless-wp-feeds-head"
									name="<?php echo esc_attr( $name ); ?>[disable_feeds_head]"
									value="1"
									<?php checked( $settings['disable_feeds_head'], 1 ); ?>
								/>
								<?php esc_html_e( 'Turn off feeds and head tags', 'headless-wp' ); ?>
							</label>
							<p class="description"><?php esc_html_e( 'Turns off:', 'headless-wp' ); ?></p>
							<ul class="ul-disc">
								<li><?php esc_html_e( 'RSS and Atom feeds, including the main posts feed.', 'headless-wp' ); ?></li>
								<li><?php esc_html_e( 'The generator tag.', 'headless-wp' ); ?></li>
								<li><?php esc_html_e( 'The WordPress version on script and style URLs.', 'headless-wp' ); ?></li>
								<li><?php esc_html_e( 'oEmbed discovery links, the embed script, and the oEmbed endpoint.', 'headless-wp' ); ?></li>
								<li><?php esc_html_e( 'The emoji detection script and styles.', 'headless-wp' ); ?></li>
							</ul>
						</td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'XML-RPC', 'headless-wp' ); ?></th>
						<td>
							<label for="headless-wp-disable-xmlrpc">
								<input
									type="checkbox"
									id="headless-wp-disable-xmlrpc"
									name="<?php echo esc_attr( $name ); ?>[disable_xmlrpc]"
									value="1"
									<?php checked( $settings['disable_xmlrpc'], 1 ); ?>
								/>
								<?php esc_html_e( 'Turn off XML-RPC', 'headless-wp' ); ?>
							</label>
							<p class="description"><?php esc_html_e( 'Stops xmlrpc.php, pingbacks, and the X-Pingback header.', 'headless-wp' ); ?></p>
						</td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'REST API', 'headless-wp' ); ?></th>
						<td>
							<label for="headless-wp-disable-rest">
								<input
									type="checkbox"
									id="headless-wp-disable-rest"
									name="<?php echo esc_attr( $name ); ?>[disable_rest]"
									value="1"
									<?php checked( $settings['disable_rest'], 1 ); ?>
								/>
								<?php esc_html_e( 'Turn off REST API', 'headless-wp' ); ?>
							</label>
							<p class="description"><?php esc_html_e( 'Anonymous requests to /wp-json are refused. Signed-in users and application passwords can still use the API, so the block editor and a headless client keep working.', 'headless-wp' ); ?></p>
						</td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'Search engines', 'headless-wp' ); ?></th>
						<td>
							<label for="headless-wp-noindex">
								<input
									type="checkbox"
									id="headless-wp-noindex"
									name="<?php echo esc_attr( $name ); ?>[noindex]"
									value="1"
									<?php checked( $settings['noindex'], 1 ); ?>
								/>
								<?php esc_html_e( 'Turn on no index', 'headless-wp' ); ?>
							</label>
							<p class="description"><?php esc_html_e( 'Marks the whole WordPress site noindex and sends an X-Robots-Tag header. robots.txt still allows crawling, so a crawler can see noindex and drop pages that are already indexed.', 'headless-wp' ); ?></p>
						</td>
					</tr>
				</table>

				<?php submit_button(); ?>
			</form>
		</div>
		<?php
	}

	/**
	 * Add a Settings shortcut on the Plugins screen.
	 *
	 * @param string[] $links Existing action links.
	 * @return string[]
	 */
	public function action_links( $links ) {
		$url = admin_url( 'tools.php?page=' . self::PAGE );

		array_unshift(
			$links,
			'<a href="' . esc_url( $url ) . '">' . esc_html__( 'Settings', 'headless-wp' ) . '</a>'
		);

		return $links;
	}

	/**
	 * Apply whichever locks are enabled.
	 */
	public function apply() {
		$settings = self::get();

		if ( $settings['disable_comments'] ) {
			$this->disable_comments();
		}

		if ( $settings['disable_login_hints'] ) {
			$this->disable_login_hints();
		}

		if ( $settings['disable_user_discovery'] ) {
			$this->disable_user_discovery();
		}

		if ( $settings['disable_feeds_head'] ) {
			$this->disable_feeds_and_head();
		}

		if ( $settings['disable_xmlrpc'] ) {
			$this->disable_xmlrpc();
		}

		if ( $settings['disable_rest'] ) {
			$this->disable_rest();
		}

		if ( $settings['noindex'] ) {
			$this->enable_noindex();
		}
	}

	/**
	 * Hide which part of a login failed, and close public registration.
	 */
	private function disable_login_hints() {
		add_filter( 'authenticate', array( $this, 'generic_login_error' ), 90, 3 );
		add_filter( 'pre_option_users_can_register', array( $this, 'registration_closed' ) );
		add_action( 'lostpassword_post', array( $this, 'unify_lost_password_response' ), 100, 2 );
	}

	/**
	 * Replace account-enumeration errors with one message.
	 *
	 * Empty fields keep their own messages so the form can still ask for a value.
	 *
	 * @param WP_User|WP_Error|null $user Authenticated user or an error.
	 * @return WP_User|WP_Error|null
	 */
	public function generic_login_error( $user ) {
		if ( ! $user instanceof WP_Error ) {
			return $user;
		}

		$hints = array( 'invalid_username', 'invalid_email', 'incorrect_password' );

		if ( ! array_intersect( $hints, $user->get_error_codes() ) ) {
			return $user;
		}

		return new WP_Error(
			'invalid_login',
			__( 'The username or password you entered is incorrect.', 'headless-wp' )
		);
	}

	/**
	 * Force the registration setting closed while this lock is on.
	 *
	 * @return string
	 */
	public function registration_closed() {
		return '0';
	}

	/**
	 * Give unknown accounts the same lost-password response as real ones.
	 *
	 * Runs only on wp-login.php. An empty field still asks for a value, and a
	 * real account still receives the reset email.
	 *
	 * @param WP_Error      $errors    Errors found before the reset email is sent.
	 * @param WP_User|false $user_data Matched user, or false when none exists.
	 */
	public function unify_lost_password_response( $errors, $user_data = false ) {
		if ( $user_data instanceof WP_User || ! $this->is_lost_password_request() ) {
			return;
		}

		if ( ! $errors instanceof WP_Error ) {
			$errors = new WP_Error();
		}

		$codes = $errors->get_error_codes();

		if ( in_array( 'empty_username', $codes, true ) ) {
			return;
		}

		$other = array_diff( $codes, array( 'invalid_email', 'invalid_username', 'invalidcombo' ) );

		if ( $other ) {
			return;
		}

		$redirect_to = 'wp-login.php?checkemail=confirm';

		if ( ! empty( $_REQUEST['redirect_to'] ) && is_string( $_REQUEST['redirect_to'] ) ) {
			$redirect_to = wp_unslash( $_REQUEST['redirect_to'] );
		}

		/**
		 * Same filter WordPress uses after a successful reset request.
		 *
		 * @param string $redirect_to Destination after the lost-password form.
		 */
		$redirect_to = apply_filters( 'lostpassword_redirect', $redirect_to );

		wp_safe_redirect( $redirect_to );
		exit;
	}

	/**
	 * True on the lost-password screen, where a redirect is the visible response.
	 *
	 * @return bool
	 */
	private function is_lost_password_request() {
		if ( empty( $GLOBALS['pagenow'] ) || 'wp-login.php' !== $GLOBALS['pagenow'] ) {
			return false;
		}

		$action = isset( $_REQUEST['action'] ) ? $_REQUEST['action'] : '';

		return is_string( $action ) && in_array( $action, array( 'lostpassword', 'retrievepassword' ), true );
	}

	/**
	 * Close the public probes that reveal usernames.
	 */
	private function disable_user_discovery() {
		add_action( 'template_redirect', array( $this, 'block_author_request' ), 0 );
		add_filter( 'redirect_canonical', array( $this, 'block_author_redirect' ), 0, 2 );
		add_filter( 'option_rewrite_rules', array( $this, 'remove_author_rewrite_rules' ) );
		add_filter( 'wp_sitemaps_add_provider', array( $this, 'remove_users_sitemap' ), 10, 2 );
		add_filter( 'rest_pre_dispatch', array( $this, 'block_public_users_route' ), 10, 3 );
	}

	/**
	 * Give every author probe the same 404, before WordPress can redirect it.
	 */
	public function block_author_request() {
		if ( is_admin() || ! $this->is_author_probe() ) {
			return;
		}

		wp_die(
			esc_html__( 'Author archives are turned off.', 'headless-wp' ),
			esc_html__( 'Author not found', 'headless-wp' ),
			array( 'response' => 404 )
		);
	}

	/**
	 * Stop the canonical redirect from turning ?author=1 into /author/username/.
	 *
	 * @param string|false $redirect_url  Proposed redirect.
	 * @param string       $requested_url Requested URL.
	 * @return string|false
	 */
	public function block_author_redirect( $redirect_url, $requested_url ) {
		unset( $requested_url );

		if ( $this->is_author_probe() ) {
			return false;
		}

		return $redirect_url;
	}

	/**
	 * True when this request is asking WordPress to resolve an author.
	 *
	 * @return bool
	 */
	private function is_author_probe() {
		if ( is_author() ) {
			return true;
		}

		$author      = get_query_var( 'author' );
		$author_name = get_query_var( 'author_name' );

		if ( is_string( $author_name ) && '' !== $author_name ) {
			return true;
		}

		if ( is_numeric( $author ) && (int) $author > 0 ) {
			return true;
		}

		return false;
	}

	/**
	 * Omit author archives while user discovery is off.
	 *
	 * This runs only when rewrite rules are generated. Saving the setting
	 * flushes permalinks so the stored rules pick up the change.
	 *
	 * @param array<string,string> $rules Author rewrite rules.
	 * @return array<string,string>
	 */
	public static function filter_author_rewrite_rules( $rules ) {
		$settings = self::get();

		if ( ! empty( $settings['disable_user_discovery'] ) ) {
			return array();
		}

		return $rules;
	}

	/**
	 * Regenerate permalinks when user discovery is first turned on.
	 *
	 * @param string $option Option name.
	 * @param mixed  $value  Saved settings.
	 */
	public static function flush_author_rewrites_on_add( $option, $value ) {
		unset( $option );

		if ( is_array( $value ) && ! empty( $value['disable_user_discovery'] ) ) {
			flush_rewrite_rules( false );
		}
	}

	/**
	 * Regenerate permalinks when the user-discovery lock is toggled.
	 *
	 * @param mixed $old_value Previous settings.
	 * @param mixed $value     Saved settings.
	 */
	public static function flush_author_rewrites_on_update( $old_value, $value ) {
		$was_enabled = is_array( $old_value ) && ! empty( $old_value['disable_user_discovery'] );
		$is_enabled  = is_array( $value ) && ! empty( $value['disable_user_discovery'] );

		if ( $was_enabled === $is_enabled ) {
			return;
		}

		flush_rewrite_rules( false );
	}

	/**
	 * Restore author archive rules before the plugin stops loading.
	 */
	public static function deactivate() {
		$settings = self::get();

		if ( empty( $settings['disable_user_discovery'] ) ) {
			return;
		}

		remove_filter( 'author_rewrite_rules', array( __CLASS__, 'filter_author_rewrite_rules' ) );
		flush_rewrite_rules( false );
	}

	/**
	 * Drop author archive rules from the stored permalink list.
	 *
	 * Covers requests that still have the previous rewrite option in the database.
	 *
	 * @param mixed $rules Rewrite rules.
	 * @return mixed
	 */
	public function remove_author_rewrite_rules( $rules ) {
		if ( ! is_array( $rules ) ) {
			return $rules;
		}

		foreach ( $rules as $rule => $rewrite ) {
			if ( is_string( $rewrite ) && false !== strpos( $rewrite, 'author_name=' ) ) {
				unset( $rules[ $rule ] );
			}
		}

		return $rules;
	}

	/**
	 * Skip the users sitemap provider.
	 *
	 * @param WP_Sitemaps_Provider|false $provider Provider instance.
	 * @param string                     $name     Provider name.
	 * @return WP_Sitemaps_Provider|false
	 */
	public function remove_users_sitemap( $provider, $name ) {
		if ( 'users' === $name ) {
			return false;
		}

		return $provider;
	}

	/**
	 * Refuse anonymous reads of the users REST routes.
	 *
	 * @param mixed           $result  Short-circuit result.
	 * @param WP_REST_Server  $server  REST server.
	 * @param WP_REST_Request $request Current request.
	 * @return mixed
	 */
	public function block_public_users_route( $result, $server, $request ) {
		unset( $server );

		if ( is_user_logged_in() || ! $request instanceof WP_REST_Request ) {
			return $result;
		}

		$route = strtolower( $request->get_route() );

		if ( '/wp/v2/users' === $route || 0 === strpos( $route, '/wp/v2/users/' ) ) {
			return new WP_Error(
				'rest_user_discovery_disabled',
				__( 'User listing is turned off.', 'headless-wp' ),
				array( 'status' => 401 )
			);
		}

		return $result;
	}

	/**
	 * Remove public feeds and the head tags a headless site does not use.
	 */
	private function disable_feeds_and_head() {
		$feeds = array(
			'do_feed',
			'do_feed_rdf',
			'do_feed_rss',
			'do_feed_rss2',
			'do_feed_atom',
			'do_feed_rss2_comments',
			'do_feed_atom_comments',
		);

		foreach ( $feeds as $hook ) {
			add_action( $hook, array( $this, 'disable_feed' ), 1 );
		}

		add_action( 'template_redirect', array( $this, 'block_feed_request' ), 0 );

		remove_action( 'wp_head', 'feed_links', 2 );
		remove_action( 'wp_head', 'feed_links_extra', 3 );
		remove_action( 'wp_head', 'wp_generator' );
		remove_action( 'wp_head', 'wp_oembed_add_discovery_links' );
		remove_action( 'wp_head', 'wp_oembed_add_host_js' );
		remove_action( 'rest_api_init', 'wp_oembed_register_route' );
		remove_filter( 'rest_pre_serve_request', '_oembed_rest_pre_serve_request', 10 );

		remove_action( 'wp_head', 'print_emoji_detection_script', 7 );
		remove_action( 'admin_print_scripts', 'print_emoji_detection_script' );
		remove_action( 'wp_print_styles', 'print_emoji_styles' );
		remove_action( 'admin_print_styles', 'print_emoji_styles' );
		remove_filter( 'the_content_feed', 'wp_staticize_emoji' );
		remove_filter( 'comment_text_rss', 'wp_staticize_emoji' );
		remove_filter( 'wp_mail', 'wp_staticize_emoji_for_email' );

		add_filter( 'the_generator', array( $this, 'remove_wp_generator' ), PHP_INT_MAX );
		add_filter( 'style_loader_src', array( $this, 'strip_wp_version_from_src' ), PHP_INT_MAX );
		add_filter( 'script_loader_src', array( $this, 'strip_wp_version_from_src' ), PHP_INT_MAX );
		add_filter( 'embed_oembed_discover', '__return_false' );
		add_filter( 'rewrite_rules_array', array( $this, 'remove_embed_rules' ) );
		add_filter( 'tiny_mce_plugins', array( $this, 'disable_emoji_tinymce' ) );
		add_filter( 'wp_resource_hints', array( $this, 'remove_emoji_dns_prefetch' ), 10, 2 );

		add_action( 'wp_enqueue_scripts', array( $this, 'dequeue_embed_script' ), 100 );
	}

	/**
	 * Stop a feed request before WordPress prints it.
	 */
	public function disable_feed() {
		wp_die(
			esc_html__( 'Feeds are turned off.', 'headless-wp' ),
			esc_html__( 'Feeds turned off', 'headless-wp' ),
			array( 'response' => 403 )
		);
	}

	/**
	 * Block every feed URL, including ones added outside the core feed hooks.
	 */
	public function block_feed_request() {
		if ( is_feed() ) {
			$this->disable_feed();
		}
	}

	/**
	 * Drop the WordPress generator markup.
	 *
	 * @param mixed $generator Generator markup.
	 * @return mixed
	 */
	public function remove_wp_generator( $generator ) {
		if ( is_string( $generator ) && false !== stripos( $generator, 'WordPress' ) ) {
			return '';
		}

		return $generator;
	}

	/**
	 * Remove the WordPress version from asset URLs. Other version arguments stay.
	 *
	 * @param mixed $src Asset URL.
	 * @return mixed
	 */
	public function strip_wp_version_from_src( $src ) {
		if ( ! is_string( $src ) || '' === $src ) {
			return $src;
		}

		global $wp_version;

		$query = wp_parse_url( $src, PHP_URL_QUERY );

		if ( ! is_string( $query ) || '' === $query ) {
			return $src;
		}

		$args = array();
		parse_str( $query, $args );

		if ( isset( $args['ver'] ) && (string) $args['ver'] === (string) $wp_version ) {
			$src = remove_query_arg( 'ver', $src );
		}

		return $src;
	}

	/**
	 * Remove the front-end embed rewrite.
	 *
	 * @param array<string,string> $rules Rewrite rules.
	 * @return array<string,string>
	 */
	public function remove_embed_rules( $rules ) {
		foreach ( $rules as $rule => $rewrite ) {
			if ( is_string( $rewrite ) && false !== strpos( $rewrite, 'embed=true' ) ) {
				unset( $rules[ $rule ] );
			}
		}

		return $rules;
	}

	/**
	 * Remove the classic-editor emoji plugin.
	 *
	 * @param mixed $plugins TinyMCE plugins.
	 * @return mixed
	 */
	public function disable_emoji_tinymce( $plugins ) {
		if ( ! is_array( $plugins ) ) {
			return $plugins;
		}

		return array_diff( $plugins, array( 'wpemoji' ) );
	}

	/**
	 * Drop the emoji CDN prefetch.
	 *
	 * @param mixed  $urls          Resource hint URLs.
	 * @param string $relation_type Hint relation.
	 * @return mixed
	 */
	public function remove_emoji_dns_prefetch( $urls, $relation_type ) {
		if ( 'dns-prefetch' !== $relation_type || ! is_array( $urls ) ) {
			return $urls;
		}

		foreach ( $urls as $key => $url ) {
			$href = is_array( $url ) && isset( $url['href'] ) ? $url['href'] : $url;

			if ( is_string( $href ) && false !== strpos( $href, 's.w.org' ) ) {
				unset( $urls[ $key ] );
			}
		}

		return $urls;
	}

	/**
	 * The embed script is only used by the WordPress theme.
	 */
	public function dequeue_embed_script() {
		wp_deregister_script( 'wp-embed' );
	}

	/**
	 * Close every public way to store a new comment.
	 */
	private function disable_comments() {
		add_filter( 'comments_open', '__return_false', PHP_INT_MAX );
		add_filter( 'pings_open', '__return_false', PHP_INT_MAX );
		add_filter( 'comments_template', array( $this, 'closed_comments_template' ), PHP_INT_MAX );
		add_filter( 'pre_option_default_comment_status', array( $this, 'closed_status' ) );
		add_filter( 'pre_option_default_ping_status', array( $this, 'closed_status' ) );
		add_filter( 'feed_links_show_comments_feed', '__return_false' );
		add_filter( 'post_comments_feed_link', '__return_empty_string' );
		add_filter( 'post_comments_feed_link_html', '__return_empty_string' );
		add_filter( 'pre_comment_approved', array( $this, 'reject_comment' ), PHP_INT_MAX, 2 );
		add_filter( 'rest_endpoints', array( $this, 'strip_comment_write_routes' ) );
		add_filter( 'rest_pre_dispatch', array( $this, 'block_rest_comment_dispatch' ), 10, 3 );
		add_filter( 'rest_pre_insert_comment', array( $this, 'reject_rest_comment' ), PHP_INT_MAX, 2 );
		add_filter( 'rest_allow_anonymous_comments', '__return_false' );
		add_filter( 'xmlrpc_methods', array( $this, 'strip_comment_xmlrpc_methods' ), 20 );
		add_filter( 'graphql_excluded_mutations', array( $this, 'exclude_comment_mutations' ) );
		add_filter( 'wp_headers', array( $this, 'strip_pingback_header' ) );

		remove_action( 'wp_head', 'rsd_link' );
		add_action( 'wp_enqueue_scripts', array( $this, 'dequeue_comment_reply' ), 100 );
		add_action( 'template_redirect', array( $this, 'block_comment_feed' ), 0 );

		if ( $this->is_comment_post_request() ) {
			wp_die(
				esc_html__( 'Comments are closed.', 'headless-wp' ),
				esc_html__( 'Comments closed', 'headless-wp' ),
				array( 'response' => 403 )
			);
		}
	}

	/**
	 * @return string
	 */
	public function closed_status() {
		return 'closed';
	}

	/**
	 * Swap the theme comments template for an empty file.
	 *
	 * @return string
	 */
	public function closed_comments_template() {
		return __DIR__ . '/comments-closed.php';
	}

	/**
	 * Stop wp_new_comment from storing visitor comments, pingbacks, or reviews.
	 *
	 * Custom comment types, such as order notes, still pass through.
	 *
	 * @param int|string|WP_Error  $approved    Approval status.
	 * @param array<string,mixed>  $commentdata Comment payload.
	 * @return int|string|WP_Error
	 */
	public function reject_comment( $approved, $commentdata ) {
		$type = isset( $commentdata['comment_type'] ) ? (string) $commentdata['comment_type'] : 'comment';

		if ( ! in_array( $type, array( '', 'comment', 'pingback', 'trackback', 'review' ), true ) ) {
			return $approved;
		}

		return new WP_Error(
			'comments_disabled',
			__( 'Comments are closed.', 'headless-wp' ),
			array( 'status' => 403 )
		);
	}

	/**
	 * Remove comment create, update, and delete routes.
	 *
	 * @param array<string,mixed> $endpoints Registered REST routes.
	 * @return array<string,mixed>
	 */
	public function strip_comment_write_routes( $endpoints ) {
		foreach ( $endpoints as $route => $handlers ) {
			if ( ! is_string( $route ) || 0 !== strpos( $route, '/wp/v2/comments' ) || ! is_array( $handlers ) ) {
				continue;
			}

			foreach ( $handlers as $key => $handler ) {
				if ( ! is_array( $handler ) || ! isset( $handler['methods'] ) ) {
					continue;
				}

				$methods = $this->remove_write_methods( $handler['methods'] );

				if ( empty( $methods ) ) {
					unset( $endpoints[ $route ][ $key ] );
					continue;
				}

				$endpoints[ $route ][ $key ]['methods'] = $methods;
			}
		}

		return $endpoints;
	}

	/**
	 * Drop POST, PUT, PATCH, and DELETE from a route method list.
	 *
	 * @param mixed $methods Route methods.
	 * @return mixed
	 */
	private function remove_write_methods( $methods ) {
		$blocked = array( 'POST', 'PUT', 'PATCH', 'DELETE' );

		if ( is_string( $methods ) ) {
			$list = array_map( 'trim', explode( ',', strtoupper( $methods ) ) );
			$list = array_values( array_diff( $list, $blocked ) );

			return implode( ', ', $list );
		}

		if ( ! is_array( $methods ) ) {
			return $methods;
		}

		$keys   = array_keys( $methods );
		$is_list = $keys === range( 0, count( $methods ) - 1 );

		if ( $is_list ) {
			return array_values( array_diff( array_map( 'strtoupper', $methods ), $blocked ) );
		}

		foreach ( $blocked as $method ) {
			unset( $methods[ $method ] );
		}

		return $methods;
	}

	/**
	 * Refuse comment writes that reach the REST server another way.
	 *
	 * @param mixed           $result  Short-circuit result.
	 * @param WP_REST_Server  $server  REST server.
	 * @param WP_REST_Request $request Current request.
	 * @return mixed
	 */
	public function block_rest_comment_dispatch( $result, $server, $request ) {
		unset( $server );

		if ( ! $request instanceof WP_REST_Request ) {
			return $result;
		}

		$route  = strtolower( $request->get_route() );
		$method = strtoupper( $request->get_method() );

		if ( 0 === strpos( $route, '/wp/v2/comments' ) && in_array( $method, array( 'POST', 'PUT', 'PATCH', 'DELETE' ), true ) ) {
			return new WP_Error(
				'comments_disabled',
				__( 'Comments are closed.', 'headless-wp' ),
				array( 'status' => 403 )
			);
		}

		return $result;
	}

	/**
	 * Refuse a comment insert that passed the route check.
	 *
	 * @param mixed $prepared Prepared comment.
	 * @return WP_Error
	 */
	public function reject_rest_comment( $prepared ) {
		unset( $prepared );

		return new WP_Error(
			'comments_disabled',
			__( 'Comments are closed.', 'headless-wp' ),
			array( 'status' => 403 )
		);
	}

	/**
	 * Remove comment and pingback methods from XML-RPC.
	 *
	 * @param array<string,string> $methods Registered XML-RPC methods.
	 * @return array<string,string>
	 */
	public function strip_comment_xmlrpc_methods( $methods ) {
		unset(
			$methods['wp.newComment'],
			$methods['wp.editComment'],
			$methods['wp.deleteComment'],
			$methods['pingback.ping']
		);

		return $methods;
	}

	/**
	 * Remove comment mutations from the WPGraphQL schema.
	 *
	 * @param string[] $excluded Mutation names already excluded.
	 * @return string[]
	 */
	public function exclude_comment_mutations( $excluded ) {
		if ( ! is_array( $excluded ) ) {
			$excluded = array();
		}

		return array_merge(
			$excluded,
			array( 'createComment', 'updateComment', 'deleteComment', 'restoreComment' )
		);
	}

	/**
	 * Comment reply script has nothing to attach to.
	 */
	public function dequeue_comment_reply() {
		wp_deregister_script( 'comment-reply' );
	}

	/**
	 * Comment feeds accept no posts, so return 403 for the feed URL too.
	 */
	public function block_comment_feed() {
		if ( is_comment_feed() ) {
			wp_die(
				esc_html__( 'Comments are closed.', 'headless-wp' ),
				esc_html__( 'Comments closed', 'headless-wp' ),
				array( 'response' => 403 )
			);
		}
	}

	/**
	 * True when this request is the classic comment form handler.
	 *
	 * @return bool
	 */
	private function is_comment_post_request() {
		$keys = array( 'SCRIPT_FILENAME', 'SCRIPT_NAME', 'PHP_SELF' );

		foreach ( $keys as $key ) {
			if ( empty( $_SERVER[ $key ] ) || ! is_string( $_SERVER[ $key ] ) ) {
				continue;
			}

			if ( 'wp-comments-post.php' === wp_basename( wp_unslash( $_SERVER[ $key ] ) ) ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Refuse XML-RPC, including requests that hit xmlrpc.php directly.
	 */
	private function disable_xmlrpc() {
		add_filter( 'xmlrpc_enabled', '__return_false' );
		add_filter(
			'xmlrpc_methods',
			static function () {
				return array();
			}
		);
		add_filter( 'pings_open', '__return_false', PHP_INT_MAX );
		add_filter( 'pre_option_enable_xmlrpc', '__return_zero' );
		add_filter( 'wp_headers', array( $this, 'strip_pingback_header' ) );
		remove_action( 'wp_head', 'rsd_link' );

		if ( defined( 'XMLRPC_REQUEST' ) && XMLRPC_REQUEST ) {
			wp_die(
				esc_html__( 'XML-RPC services are disabled.', 'headless-wp' ),
				esc_html__( 'XML-RPC disabled', 'headless-wp' ),
				array( 'response' => 403 )
			);
		}
	}

	/**
	 * Drop the pingback advertisement header.
	 *
	 * @param array<string,string> $headers Response headers.
	 * @return array<string,string>
	 */
	public function strip_pingback_header( $headers ) {
		unset( $headers['X-Pingback'] );
		return $headers;
	}

	/**
	 * Block anonymous REST requests. Authenticated clients still pass.
	 */
	private function disable_rest() {
		add_filter( 'rest_authentication_errors', array( $this, 'rest_authentication_errors' ) );
		remove_action( 'wp_head', 'rest_output_link_wp_head', 10 );
		remove_action( 'wp_head', 'wp_oembed_add_discovery_links', 10 );
		remove_action( 'template_redirect', 'rest_output_link_header', 11 );
		remove_action( 'xmlrpc_rsd_apis', 'rest_output_rsd' );
	}

	/**
	 * Reject visitors who are not logged in.
	 *
	 * Application passwords and other plugins that authenticate on
	 * determine_current_user still count as logged in here.
	 *
	 * @param WP_Error|true|null $result Existing auth result.
	 * @return WP_Error|true|null
	 */
	public function rest_authentication_errors( $result ) {
		if ( ! empty( $result ) || is_user_logged_in() ) {
			return $result;
		}

		return new WP_Error(
			'rest_disabled',
			__( 'The REST API is disabled.', 'headless-wp' ),
			array( 'status' => 401 )
		);
	}

	/**
	 * Keep every public response out of search indexes.
	 */
	private function enable_noindex() {
		add_filter(
			'pre_option_blog_public',
			static function () {
				return '0';
			}
		);

		add_filter( 'wp_robots', array( $this, 'robots_directives' ) );
		add_filter( 'robots_txt', array( $this, 'robots_txt' ), PHP_INT_MAX, 2 );
		add_filter( 'rest_post_dispatch', array( $this, 'rest_robots_header' ) );

		add_action( 'send_headers', array( $this, 'send_robots_header' ) );
		add_action( 'admin_init', array( $this, 'send_robots_header' ) );
		add_action( 'login_init', array( $this, 'send_robots_header' ) );
		add_action( 'login_head', array( $this, 'login_robots_meta' ), 0 );
	}

	/**
	 * Force noindex on pages that print a robots meta tag.
	 *
	 * @param array<string,bool|string> $robots Existing directives.
	 * @return array<string,bool|string>
	 */
	public function robots_directives( $robots ) {
		unset( $robots['max-image-preview'] );

		$robots['noindex']   = true;
		$robots['nofollow']  = true;
		$robots['noarchive'] = true;

		return $robots;
	}

	/**
	 * Remove the site-wide disallow added when search engines are discouraged.
	 *
	 * Disallow: / stops a crawler from reading noindex, so URLs that are already
	 * indexed can stay in the index. Other rules, including wp-admin, stay.
	 *
	 * @param string $output Generated robots.txt.
	 * @param mixed  $public Unused. Search visibility is forced off while noindex is on.
	 * @return string
	 */
	public function robots_txt( $output, $public ) {
		unset( $public );

		if ( ! is_string( $output ) ) {
			return $output;
		}

		$lines = preg_split( "/\r\n|\n|\r/", $output );

		if ( ! is_array( $lines ) ) {
			return $output;
		}

		$lines = array_values(
			array_filter(
				$lines,
				static function ( $line ) {
					return 'disallow: /' !== strtolower( trim( $line ) );
				}
			)
		);

		return implode( "\n", $lines );
	}

	/**
	 * Send the robots header on normal, admin, and login responses.
	 */
	public function send_robots_header() {
		if ( ! headers_sent() ) {
			header( 'X-Robots-Tag: noindex, nofollow, noarchive', true );
		}
	}

	/**
	 * Attach the same header to REST responses.
	 *
	 * @param WP_HTTP_Response $response REST response.
	 * @return WP_HTTP_Response
	 */
	public function rest_robots_header( $response ) {
		if ( $response instanceof WP_REST_Response ) {
			$response->header( 'X-Robots-Tag', 'noindex, nofollow, noarchive' );
		}

		return $response;
	}

	/**
	 * Login has no wp_robots output, so print the meta tag there.
	 */
	public function login_robots_meta() {
		echo "<meta name=\"robots\" content=\"noindex, nofollow, noarchive\" />\n";
	}
}

Headless_WP::boot();
