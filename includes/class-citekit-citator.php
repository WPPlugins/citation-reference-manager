<?php
/**
 * More citation styles: any style from the CSL styles repository, or a .csl file of your own,
 * formatted by the CiteKit Citator: in-text citations, notes and the bibliography.
 *
 * A site connects once. The plugin signs one request with the site's Freemius installation secret
 * (which never leaves the site) and receives its own CiteKit site key. Bibliographies in a More style
 * are rendered in the background and stored with the post, together with the post's in-text citations
 * (or notes, for a note style) in the order they appear; pages show what is stored and never wait on
 * the network. A new or edited reference shows in the built-in fallback style until its render arrives. Renders count against the site's daily allowance (Free 50, Pro more).
 *
 * @package CiteKit
 */

defined( 'ABSPATH' ) || exit;

final class CiteKit_Citator {

	const API             = 'https://api.citekit.com';
	const OPT_CONNECTION  = 'citekit_citator';          // [ key, install_id, plan, renders_per_day, connected_at ]
	const OPT_STYLE       = 'citekit_citator_style';    // CSL style id, or custom-<hash> for an uploaded style
	const OPT_STYLE_INFO  = 'citekit_citator_style_info';
	const OPT_LOCALE      = 'citekit_citator_locale';   // '' = the style's own language, 'site' = the site language
	const OPT_FALLBACK    = 'citekit_citator_fallback'; // built-in style used until a render arrives
	const OPT_QUEUE       = 'citekit_citator_queue';    // contexts waiting for a render
	const OPT_CUSTOM      = 'citekit_citator_custom';   // uploaded styles: id => [ title, name, class, xml, uploaded ]
	const OPT_CATALOG     = 'citekit_citator_catalog';  // [ 'ids' => [...], 'at' => time ] from the CSL styles repository
	const META            = '_citekit_citator';
	const LIST_PREFIX     = 'citekit_ctr_';
	const HOOK            = 'citekit_citator_render';
	const MAX_ITEMS       = 100;
	const MAX_CSL_BYTES   = 200000;
	const LIST_TTL        = 30 * DAY_IN_SECONDS;
	const STATUS_TTL      = 10 * MINUTE_IN_SECONDS;
	const CSL_NS          = 'http://purl.org/net/xbiblio/csl';
	const STYLE_REPO_TREE = 'https://api.github.com/repos/citation-style-language/styles/git/trees/master';
	const BUILT_IN        = [ 'apa', 'mla', 'chicago-ad', 'chicago-nb', 'harvard', 'ieee', 'vancouver', 'ama', 'nature', 'web-native' ];

	private static $instance = null;

	public static function instance(): self {
		if ( null === self::$instance ) self::$instance = new self();
		return self::$instance;
	}

	private function __construct() {
		add_filter( 'citekit_allowed_styles', [ $this, 'allow_style' ] );
		add_action( self::HOOK, [ $this, 'run' ] );
		add_action( 'wp_ajax_citekit_choose_style', [ $this, 'ajax_choose_style' ] );
		add_action( 'citekit_citator_refresh_status', [ $this, 'refresh_status' ] );
		add_action( 'admin_post_citekit_citator_connect', [ $this, 'handle_connect' ] );
		add_action( 'admin_post_citekit_citator_disconnect', [ $this, 'handle_disconnect' ] );
		add_action( 'admin_post_citekit_citator_upload', [ $this, 'handle_upload' ] );
		add_action( 'admin_post_citekit_citator_use', [ $this, 'handle_use' ] );
		add_action( 'admin_post_citekit_citator_delete', [ $this, 'handle_delete' ] );
		add_action( 'admin_post_citekit_citator_catalog', [ $this, 'handle_catalog' ] );
		add_action( 'admin_init', [ $this, 'register_settings' ] );
		add_action( 'admin_footer', [ $this, 'settings_footer' ] );
		if ( function_exists( 'crm_fs' ) ) {
			// After an opt-in that started at More styles, come back to it instead of the plugin's first page.
			crm_fs()->add_filter( 'after_connect_url', [ $this, 'after_optin_url' ] );
			crm_fs()->add_filter( 'after_pending_connect_url', [ $this, 'after_optin_url' ] );
		}
	}

	const OPTIN_FLAG = 'citekit_citator_optin_';

	/** Raised when stored entries need rendering again: 2 = links end before closing brackets and punctuation. */
	const RENDERER = '2';

	/** @param string $url Where Freemius would go next. */
	public function after_optin_url( $url ) {
		return get_transient( self::OPTIN_FLAG . get_current_user_id() )
			? admin_url( 'admin.php?page=citekit-settings#citekit-more-styles' )
			: $url;
	}

	/**
	 * Where this site stands with Freemius, which decides what Connect can do:
	 * registered (connect now), pending (the opt-in waits for its confirmation email),
	 * skipped (opted out earlier), optin (the opt-in screen will show), or unavailable.
	 */
	public static function optin_state(): string {
		if ( ! function_exists( 'crm_fs' ) ) return 'unavailable';
		$fs = crm_fs();
		if ( $fs->is_registered() ) return 'registered';
		if ( $fs->is_pending_activation() ) return 'pending';
		if ( $fs->is_anonymous() ) return 'skipped';
		return $fs->is_activation_mode() ? 'optin' : 'unavailable';
	}

	/** The Freemius address that shows the opt-in screen for the current state, or '' when there is none. */
	private static function optin_url(): string {
		$fs = crm_fs();
		switch ( self::optin_state() ) {
			case 'skipped':
				return $fs->get_reconnect_url();
			case 'pending':
				// Clears the unconfirmed opt-in so it can be done again (or with another email address).
				return $fs->get_activation_url( [ 'fs_action' => 'reset_pending_activation_mode', 'fs_unique_affix' => $fs->get_unique_affix() ] );
			case 'optin':
				return $fs->get_activation_url();
		}
		return '';
	}

	/* ------------------------------------------------------------------ */
	/* State                                                               */
	/* ------------------------------------------------------------------ */

	private static function api(): string {
		return self::API;
	}

	public static function connection(): array {
		$c = get_option( self::OPT_CONNECTION, [] );
		return is_array( $c ) ? $c : [];
	}

	public static function connected(): bool {
		return ! empty( self::connection()['key'] );
	}

	/** Uploaded styles are free for every connected site; each render still counts against the daily allowance. */
	public static function custom_allowed(): bool {
		return self::connected();
	}

	public static function style_id(): string {
		return (string) get_option( self::OPT_STYLE, '' );
	}

	public static function custom_styles(): array {
		$c = get_option( self::OPT_CUSTOM, [] );
		return is_array( $c ) ? $c : [];
	}

	public static function is_custom( string $id ): bool {
		return strpos( $id, 'custom-' ) === 0;
	}

	/** Whether this style is the site's More style (not one of the built-in ten). */
	public static function handles( string $style ): bool {
		return $style !== '' && ! in_array( $style, self::BUILT_IN, true ) && $style === self::style_id();
	}

	public static function label( string $style ): string {
		if ( self::is_custom( $style ) ) {
			$c = self::custom_styles();
			if ( ! empty( $c[ $style ]['title'] ) ) return (string) $c[ $style ]['title'];
		}
		$info = get_option( self::OPT_STYLE_INFO, [] );
		if ( is_array( $info ) && ( $info['id'] ?? '' ) === $style && ! empty( $info['title'] ) ) return (string) $info['title'];
		return $style;
	}

	/** The built-in style shown while a More-style render is on its way. */
	public static function fallback_style(): string {
		$f = (string) get_option( self::OPT_FALLBACK, 'web-native' );
		return in_array( $f, self::BUILT_IN, true ) ? $f : 'web-native';
	}

	private static function locale(): string {
		if ( get_option( self::OPT_LOCALE, '' ) !== 'site' ) return '';
		$l = str_replace( '_', '-', (string) get_locale() );
		return preg_match( '/^[a-z]{2,3}-[A-Z]{2}$/', $l ) ? $l : '';
	}

	public function allow_style( $styles ) {
		$id = self::style_id();
		if ( $id !== '' && is_array( $styles ) && ! in_array( $id, $styles, true ) ) $styles[] = $id;
		return $styles;
	}

	/** The style part of a render request: a repository id, or the uploaded document. */
	private static function style_payload( string $id ): ?array {
		if ( ! self::is_custom( $id ) ) return [ 'style' => $id ];
		$c = self::custom_styles();
		return isset( $c[ $id ]['xml'] ) ? [ 'csl' => (string) $c[ $id ]['xml'] ] : null;
	}

	/* ------------------------------------------------------------------ */
	/* Stored renders                                                      */
	/* ------------------------------------------------------------------ */

	private function load( string $ctx ): array {
		[ $type, $id ] = array_pad( explode( ':', $ctx, 2 ), 2, '' );
		$v = $type === 'post' ? get_post_meta( (int) $id, self::META, true ) : get_transient( self::LIST_PREFIX . $id );
		return is_array( $v ) ? $v : [];
	}

	private function save( string $ctx, array $rec ): void {
		[ $type, $id ] = array_pad( explode( ':', $ctx, 2 ), 2, '' );
		if ( $type === 'post' ) update_post_meta( (int) $id, self::META, $rec );
		else set_transient( self::LIST_PREFIX . $id, $rec, self::LIST_TTL );
	}

	/** The CSL-JSON item the Citator receives for a library row. Empty values are left out. */
	private static function item( $r, string $uuid ): array {
		$item = class_exists( 'CiteKit_CSL' ) ? CiteKit_CSL::to_csl( $r ) : [];
		$item['id'] = $uuid;
		return self::prune( $item );
	}

	private static function prune( $v ) {
		if ( ! is_array( $v ) ) return $v;
		$out = [];
		foreach ( $v as $k => $x ) {
			$x = self::prune( $x );
			if ( $x === '' || $x === null || $x === [] ) continue;
			$out[ $k ] = $x;
		}
		return array_keys( $out ) === range( 0, count( $out ) - 1 ) ? array_values( $out ) : $out;
	}

	/**
	 * Stored entries for a bibliography or reference list, by reference id. An entry is used only
	 * while its reference is unchanged since it was rendered; anything missing or changed is queued
	 * for a background render and shows in the fallback style meanwhile.
	 *
	 * @param string $ctx      "post:<id>" for a post's bibliography, "list:<hash>" for any other list.
	 * @param array  $rows     Library rows keyed by reference id, in display order.
	 * @param array  $clusters The post's citations in order, each a list of reference ids cited together.
	 */
	public function entries( string $ctx, string $style, array $rows, array $clusters = [] ): array {
		if ( ! self::handles( $style ) || ! $rows ) return [];
		$locale = self::locale();
		$items  = [];
		$fps    = [];
		foreach ( $rows as $u => $r ) {
			$it                 = self::item( $r, (string) $u );
			$items[]            = $it;
			$fps[ (string) $u ] = md5( (string) wp_json_encode( $it ) );
		}
		$rec  = $this->load( $ctx );
		$same = ( $rec['style'] ?? '' ) === $style && ( $rec['locale'] ?? '' ) === $locale;
		$out  = [];
		foreach ( $fps as $u => $fp ) {
			if ( $same && isset( $rec['entries'][ $u ] ) && $rec['entries'][ $u ]['fp'] === $fp ) $out[ $u ] = $rec['entries'][ $u ]['html'];
		}

		$clusters = self::clusters( $clusters, $fps );
		$parts = [];
		foreach ( $fps as $u => $fp ) $parts[] = $u . ':' . $fp;
		$order = implode( '|', array_map( static function ( $c ) { return implode( ',', $c ); }, $clusters ) );
		// An uploaded style's content is part of the hash, so replacing the file re-renders.
		$version = self::is_custom( $style ) ? md5( (string) ( self::custom_styles()[ $style ]['xml'] ?? '' ) ) : '';
		$hash  = md5( self::RENDERER . '|' . $style . '|' . $version . '|' . $locale . '|' . implode( ',', $parts ) . '|' . $order );
		$known = ( $rec['hash'] ?? '' ) === $hash || ( $rec['pending']['hash'] ?? '' ) === $hash || ( $rec['skipped'] ?? '' ) === $hash;
		if ( ! $known ) {
			if ( count( $items ) > self::MAX_ITEMS ) {
				$rec['skipped'] = $hash;
				$rec['error']   = sprintf( 'This list has %d references; More styles render up to %d, so it uses %s.', count( $items ), self::MAX_ITEMS, strtoupper( self::fallback_style() ) );
				unset( $rec['pending'] );
				$this->save( $ctx, $rec );
			} else {
				$rec['pending'] = [ 'hash' => $hash, 'style' => $style, 'locale' => $locale, 'items' => $items, 'clusters' => $clusters, 'tries' => 0, 'queued' => time() ];
				$this->save( $ctx, $rec );
				wp_clear_scheduled_hook( self::HOOK, [ $ctx ] );
				$this->enqueue( $ctx );
			}
		}
		if ( ( $this->load( $ctx )['pending']['hash'] ?? '' ) === $hash && self::connected() && ! wp_next_scheduled( self::HOOK, [ $ctx ] ) ) $this->enqueue( $ctx );
		// An editor viewing a post can render a newly queued style immediately. Public visits remain non-blocking.
		static $attempted = false;
		if ( ! $attempted && self::connected() && strpos( $ctx, 'post:' ) === 0
			&& current_user_can( 'edit_post', (int) substr( $ctx, 5 ) ) ) {
			$pending = $this->load( $ctx )['pending'] ?? [];
			$next = wp_next_scheduled( self::HOOK, [ $ctx ] );
			if ( ( $pending['hash'] ?? '' ) === $hash && empty( $pending['tries'] ) && $next && $next <= time() ) {
				$attempted = true;
				$this->run( $ctx, 5 );
				$ready = $this->load( $ctx );
				if ( ( $ready['hash'] ?? '' ) === $hash ) {
					$out = [];
					foreach ( $fps as $u => $fp ) if ( isset( $ready['entries'][ $u ] ) && $ready['entries'][ $u ]['fp'] === $fp ) $out[ $u ] = $ready['entries'][ $u ]['html'];
				}
			}
		}
		return $out;
	}

	/** Citation clusters reduced to references in the list: no unknown ids, no repeats inside one citation, no empty ones. */
	private static function clusters( array $clusters, array $fps ): array {
		$out = [];
		foreach ( $clusters as $c ) {
			$ids = [];
			foreach ( (array) $c as $id ) {
				$id = (string) $id;
				if ( isset( $fps[ $id ] ) && ! in_array( $id, $ids, true ) ) $ids[] = $id;
			}
			if ( $ids ) $out[] = $ids;
		}
		return $out;
	}

	/** One fingerprint for the references a citation names, so an edit to any of them retires it. */
	private static function cluster_fp( array $ids, array $fps ): string {
		$parts = [];
		foreach ( $ids as $id ) $parts[] = $fps[ $id ] ?? '';
		return md5( implode( ',', $parts ) );
	}

	/**
	 * The stored in-text citation (or note) for references cited together, from the post's last
	 * completed render. $nth counts earlier citations of the same references in the post, so a
	 * repeat gets its own form ("Ibid.", a short note). Null when nothing current is stored.
	 *
	 * @param array $rows Library rows keyed by reference id, in the order cited.
	 * @return array{html:string, note:bool}|null
	 */
	public function citation( string $ctx, string $style, array $rows, int $nth = 0 ): ?array {
		if ( ! self::handles( $style ) || ! $rows ) return null;
		$rec = $this->load( $ctx );
		if ( ( $rec['style'] ?? '' ) !== $style || ( $rec['locale'] ?? '' ) !== self::locale() || empty( $rec['citations'] ) ) return null;
		$fps = [];
		foreach ( $rows as $u => $r ) $fps[ (string) $u ] = md5( (string) wp_json_encode( self::item( $r, (string) $u ) ) );
		$key  = implode( ',', array_keys( $fps ) );
		$hits = array_values( array_filter( (array) $rec['citations'], static function ( $c ) use ( $key ) { return ( $c['key'] ?? '' ) === $key; } ) );
		if ( ! $hits ) return null;
		$c = $hits[ min( max( 0, $nth ), count( $hits ) - 1 ) ];
		if ( ( $c['fp'] ?? '' ) !== self::cluster_fp( array_keys( $fps ), $fps ) || (string) ( $c['html'] ?? '' ) === '' ) return null;
		return [ 'html' => (string) $c['html'], 'note' => ! empty( $rec['note'] ) ];
	}

	/**
	 * How the style lays out the list, from the last completed render: the order of its entries
	 * (alphabetical, by citation, or however the style sorts) and whether they are numbered.
	 *
	 * @return array{order:string[], numbered:bool}|null
	 */
	public function layout( string $ctx, string $style ): ?array {
		if ( ! self::handles( $style ) ) return null;
		$rec = $this->load( $ctx );
		if ( ( $rec['style'] ?? '' ) !== $style || ( $rec['locale'] ?? '' ) !== self::locale() || ! isset( $rec['order'] ) ) return null;
		return [ 'order' => array_map( 'strval', (array) $rec['order'] ), 'numbered' => ! empty( $rec['numbered'] ) ];
	}

	private function enqueue( string $ctx, int $delay = 0 ): void {
		$q = get_option( self::OPT_QUEUE, [] );
		$q = is_array( $q ) ? $q : [];
		$q[ $ctx ] = time();
		update_option( self::OPT_QUEUE, $q, false );
		if ( ! self::connected() ) return;
		$next = wp_next_scheduled( self::HOOK, [ $ctx ] );
		if ( $next && $delay > 0 ) return;
		if ( ! $next ) wp_schedule_single_event( time() + $delay, self::HOOK, [ $ctx ] );
		if ( $delay === 0 ) $this->kick_cron();
	}

	private function kick_cron(): void {
		static $registered = false;
		if ( $registered || ( defined( 'DISABLE_WP_CRON' ) && DISABLE_WP_CRON ) || wp_doing_cron() ) return;
		$registered = true;
		add_action( 'shutdown', static function () { spawn_cron(); }, 100 );
	}

	private function dequeue( string $ctx ): void {
		$q = get_option( self::OPT_QUEUE, [] );
		if ( is_array( $q ) && isset( $q[ $ctx ] ) ) {
			unset( $q[ $ctx ] );
			update_option( self::OPT_QUEUE, $q, false );
		}
	}

	/** Background render of one queued bibliography or list. */
	public function run( $ctx, int $timeout = 20 ): void {
		$ctx = (string) $ctx;
		// Use a database uniqueness constraint, not a transient or an option upsert, as the mutex.
		global $wpdb;
		$lock = 'citekit_render_lock_' . md5( $ctx );
		$token = time() . ':' . wp_generate_uuid4();
		$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->options} WHERE option_name = %s AND CAST(option_value AS UNSIGNED) < %d", $lock, time() - 180 ) );
		$acquired = $wpdb->query( $wpdb->prepare( "INSERT IGNORE INTO {$wpdb->options} (option_name, option_value, autoload) VALUES (%s, %s, 'no')", $lock, $token ) );
		if ( $acquired !== 1 ) {
			if ( ! wp_next_scheduled( self::HOOK, [ $ctx ] ) && ! empty( $this->load( $ctx )['pending'] ) ) wp_schedule_single_event( time() + 30, self::HOOK, [ $ctx ] );
			return;
		}
		try { $this->run_locked( $ctx, $timeout ); }
		finally { $wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->options} WHERE option_name = %s AND option_value = %s", $lock, $token ) ); }
	}

	private function run_locked( string $ctx, int $timeout ): void {
		$rec = $this->load( $ctx );
		$p   = $rec['pending'] ?? null;
		if ( ! $p ) { $this->dequeue( $ctx ); return; }
		if ( ! self::connected() ) return;

		$style = self::style_payload( (string) $p['style'] );
		if ( null === $style ) {
			// The uploaded style was deleted while this render waited.
			unset( $rec['pending'] );
			$this->save( $ctx, $rec );
			$this->dequeue( $ctx );
			return;
		}
		$clusters = (array) ( $p['clusters'] ?? [] );
		$body = $style + [ 'format' => 'html', 'output' => $clusters ? 'both' : 'bibliography', 'references' => $p['items'] ];
		if ( $clusters ) {
			$body['citations'] = array_map( static function ( $c ) {
				return [ 'citationItems' => array_map( static function ( $id ) { return [ 'id' => (string) $id ]; }, (array) $c ) ];
			}, array_values( $clusters ) );
		}
		if ( ! empty( $p['locale'] ) ) $body['locale'] = $p['locale'];
		$res = $this->request( 'POST', '/v1/cite', $body, [], true, $timeout );
		$this->note_quota( $res );

		if ( $res['code'] === 200 && isset( $res['body']['bibliography']['items'] ) ) {
			$fps = [];
			foreach ( $p['items'] as $it ) $fps[ (string) $it['id'] ] = md5( (string) wp_json_encode( $it ) );
			$entries  = [];
			$numbered = false;
			foreach ( (array) $res['body']['bibliography']['items'] as $e ) {
				$id = (string) ( $e['id'] ?? '' );
				if ( $id === '' || ! isset( $fps[ $id ] ) ) continue;
				$raw = (string) ( $e['text'] ?? '' );
				if ( strpos( $raw, 'csl-left-margin' ) !== false ) $numbered = true;
				$entries[ $id ] = [ 'fp' => $fps[ $id ], 'html' => self::clean_entry( $raw ) ];
			}
			$note      = ( $res['body']['style_info']['class'] ?? '' ) === 'note';
			$citations = [];
			foreach ( (array) ( $res['body']['citations'] ?? [] ) as $c ) {
				$ids = array_values( array_filter( array_map( 'strval', (array) ( $c['reference_ids'] ?? [] ) ), static function ( $id ) use ( $fps ) { return isset( $fps[ $id ] ); } ) );
				if ( ! $ids ) continue;
				$text        = (string) ( $c['text'] ?? '' );
				$citations[] = [ 'key' => implode( ',', $ids ), 'fp' => self::cluster_fp( $ids, $fps ),
					'html' => $note ? self::clean_entry( $text ) : self::clean_citation( $text ) ];
			}
			$rec   = $this->load( $ctx );   // reread: a newer pending render may have been queued meanwhile
			$newer = ( $rec['pending']['hash'] ?? '' ) !== $p['hash'];
			if ( $newer ) { if ( ! empty( $rec['pending'] ) ) $this->enqueue( $ctx ); return; }
			$rec['style']    = $p['style'];
			$rec['locale']   = $p['locale'];
			$rec['hash']     = $p['hash'];
			$rec['entries']   = $entries;
			$rec['order']     = array_keys( $entries );
			$rec['numbered']  = $numbered;
			$rec['note']      = $note;
			$rec['citations'] = $citations;
			$rec['rendered']  = time();
			unset( $rec['error'], $rec['skipped'] );
			if ( ! $newer ) unset( $rec['pending'] );
			$this->save( $ctx, $rec );
			wp_clear_scheduled_hook( self::HOOK, [ $ctx ] );
			$this->dequeue( $ctx );
			return;
		}

		$rec = $this->load( $ctx );
		if ( ( $rec['pending']['hash'] ?? '' ) !== $p['hash'] ) return;
		$code  = $res['code'];
		$error = (string) ( $res['body']['error']['code'] ?? '' );
		if ( $code === 429 && in_array( $error, [ 'RENDER_QUOTA_USED', 'QUOTA_USED', 'AUTH_QUOTA_USED', 'REFRESH_LIMIT' ], true ) ) {
			$reset = strtotime( (string) ( $res['headers']['x-renders-reset'] ?? '' ) );
			if ( ! $reset ) $reset = strtotime( 'tomorrow UTC' );
			$this->reschedule( $ctx, ( $reset ? max( 60, $reset - time() ) : DAY_IN_SECONDS ) + wp_rand( 60, 900 ) );
			return;
		}
		if ( $code === 401 ) {
			// Preserve the site connection so a temporary API/auth failure cannot silently
			// erase the provisioned key. Keep the pending request for a later retry.
			$rec['error'] = (string) ( $res['body']['error']['message'] ?? 'Citator authentication failed; reconnect may be required.' );
			$this->save( $ctx, $rec );
			delete_transient( 'citekit_citator_status' );
			$this->reschedule( $ctx, HOUR_IN_SECONDS );
			return;
		}
		if ( $code === 403 && $error === 'CUSTOM_CSL_DISABLED' ) {
			$this->reschedule( $ctx, DAY_IN_SECONDS );
			return;
		}
		if ( $code >= 400 && $code < 500 && $code !== 429 && $code !== 408 ) {
			$rec['error']   = (string) ( $res['body']['error']['message'] ?? 'The style could not be rendered.' );
			$rec['skipped'] = $p['hash'];
			unset( $rec['pending'] );
			$this->save( $ctx, $rec );
			$this->dequeue( $ctx );
			return;
		}
		// Network trouble, a busy service or a short rate limit: try again later, up to six times.
		$rec['pending']['tries'] = (int) ( $p['tries'] ?? 0 ) + 1;
		$this->save( $ctx, $rec );
		$this->reschedule( $ctx, $timeout < 20 && $code === 0 ? 15 : ( $rec['pending']['tries'] >= 6 ? DAY_IN_SECONDS : HOUR_IN_SECONDS * $rec['pending']['tries'] ) );
	}

	private function reschedule( string $ctx, int $delay ): void {
		wp_clear_scheduled_hook( self::HOOK, [ $ctx ] );
		wp_schedule_single_event( time() + $delay, self::HOOK, [ $ctx ] );
	}

	/** Citator HTML → the entry's inner HTML: one inline run, no style numbering (the list numbers itself). */
	public static function clean_entry( string $html ): string {
		$html = preg_replace( '#<div class="csl-left-margin">.*?</div>#s', '', $html );
		$html = preg_replace( '#</?div\b[^>]*>#i', '', (string) $html );
		$html = wp_kses( trim( (string) $html ), [
			'i' => [], 'em' => [], 'b' => [], 'strong' => [], 'sup' => [], 'sub' => [],
			'span' => [ 'style' => true, 'class' => true ],
		] );
		return self::linkify( $html );
	}

	/**
	 * Web addresses in an entry become links. An address ends at a space, a tag, an angle bracket
	 * (ABNT's <https://…>, sent as &#60; and &#62;) or closing punctuation, so none of those join the link.
	 */
	public static function linkify( string $html ): string {
		$html  = preg_replace( [ '/&#0*60;/', '/&#0*62;/' ], [ '&lt;', '&gt;' ], $html );
		$parts = preg_split( '/(<[^>]*>)/', (string) $html, -1, PREG_SPLIT_DELIM_CAPTURE );
		$out   = '';
		foreach ( (array) $parts as $p ) {
			if ( $p === '' || $p[0] === '<' ) { $out .= $p; continue; }
			$out .= preg_replace_callback( '~https?://(?:(?!&lt;|&gt;|&quot;|&#0*3[49];)[^\s<>"\'])+~i', static function ( $m ) {
				$url  = $m[0];
				$tail = '';
				// Closing punctuation after an address belongs to the sentence; ")" only when it closes nothing in the address.
				while ( $url !== '' && ( strpbrk( substr( $url, -1 ), '.,;:!?]' ) !== false || ( substr( $url, -1 ) === ')' && substr_count( $url, ')' ) > substr_count( $url, '(' ) ) ) ) {
					$tail = substr( $url, -1 ) . $tail;
					$url  = substr( $url, 0, -1 );
				}
				if ( ! preg_match( '~^https?://[^/]+\.[^/]+~i', $url ) ) return $m[0];
				$href = html_entity_decode( $url, ENT_QUOTES | ENT_HTML5, 'UTF-8' );
				return '<a href="' . esc_url( $href ) . '" rel="nofollow">' . esc_html( $href ) . '</a>' . $tail;
			}, $p );
		}
		return $out;
	}

	/** Citator HTML for an in-text citation: inline formatting only, no links (the citation is itself a link to its entry). */
	public static function clean_citation( string $html ): string {
		$html = preg_replace( '#</?(?:div|a)\b[^>]*>#i', '', $html );
		return wp_kses( trim( (string) $html ), [
			'i' => [], 'em' => [], 'b' => [], 'strong' => [], 'sup' => [], 'sub' => [],
			'span' => [ 'style' => true, 'class' => true ],
		] );
	}

	/* ------------------------------------------------------------------ */
	/* Custom styles                                                       */
	/* ------------------------------------------------------------------ */

	/**
	 * Checks an uploaded file: an independent CSL style, well-formed, no DOCTYPE or entities,
	 * within the size limit. Returns its title and class, or an error message.
	 *
	 * @return array{ok:bool, title?:string, class?:string, message?:string}
	 */
	public static function inspect_csl( string $xml ): array {
		if ( strlen( $xml ) > self::MAX_CSL_BYTES ) return [ 'ok' => false, 'message' => 'The file is larger than 200 KB.' ];
		if ( strlen( $xml ) < 50 ) return [ 'ok' => false, 'message' => 'The file is empty.' ];
		if ( stripos( $xml, '<!DOCTYPE' ) !== false || stripos( $xml, '<!ENTITY' ) !== false ) {
			return [ 'ok' => false, 'message' => 'The file contains a DOCTYPE or entity declarations, which CSL styles don\'t use.' ];
		}
		if ( ! class_exists( 'DOMDocument' ) ) return [ 'ok' => false, 'message' => 'This server can\'t read XML files (PHP DOM extension missing).' ];
		$doc    = new DOMDocument();
		$before = libxml_use_internal_errors( true );
		$loaded = $doc->loadXML( $xml, LIBXML_NONET );
		libxml_clear_errors();
		libxml_use_internal_errors( $before );
		$root = $loaded ? $doc->documentElement : null;
		if ( $doc->doctype || ! $root || $root->localName !== 'style' || $root->namespaceURI !== self::CSL_NS ) {
			return [ 'ok' => false, 'message' => 'This isn\'t a CSL style file.' ];
		}
		if ( ! $doc->getElementsByTagNameNS( self::CSL_NS, 'citation' )->length ) {
			return [ 'ok' => false, 'message' => 'This is a dependent style: it borrows its formatting from another style. Enter that parent style\'s ID under CSL style ID instead.' ];
		}
		$title = '';
		$t     = $doc->getElementsByTagNameNS( self::CSL_NS, 'title' );
		if ( $t->length ) $title = trim( (string) $t->item( 0 )->textContent );
		return [ 'ok' => true, 'title' => $title !== '' ? $title : 'Custom style', 'class' => (string) $root->getAttribute( 'class' ) ];
	}

	/** Adds an uploaded style after a test render, and makes it the site's More style. */
	public function add_custom( string $xml, string $filename ): array {
		if ( ! self::custom_allowed() ) return [ 'ok' => false, 'message' => 'Connect the site under More styles before uploading a style.' ];
		$check = self::inspect_csl( $xml );
		if ( ! $check['ok'] ) return $check;
		$id     = 'custom-' . substr( hash( 'sha256', $xml ), 0, 12 );
		$sample = $this->sample_render( [ 'csl' => $xml ] );
		if ( ! $sample['ok'] ) return [ 'ok' => false, 'message' => $sample['message'] ];
		$styles        = self::custom_styles();
		$styles[ $id ] = [ 'title' => $check['title'], 'name' => $filename, 'class' => $check['class'], 'xml' => $xml, 'uploaded' => time(), 'sample' => $sample['sample'] ];
		update_option( self::OPT_CUSTOM, $styles, false );
		$this->select_style( $id, $check['title'], $check['class'], $sample['sample'] );
		return [ 'ok' => true, 'id' => $id, 'message' => sprintf( '%s uploaded and selected as your citation style.', $check['title'] ) ];
	}

	private function select_style( string $id, string $title, string $class, string $sample ): void {
		update_option( self::OPT_STYLE, $id );
		update_option( self::OPT_STYLE_INFO, [ 'id' => $id, 'title' => $title, 'class' => $class, 'sample' => $sample ], false );
		$current = (string) get_option( 'citekit_bib_style', '' );
		if ( in_array( $current, self::BUILT_IN, true ) ) update_option( self::OPT_FALLBACK, $current, false );
		update_option( 'citekit_bib_style', $id );
	}

	/* ------------------------------------------------------------------ */
	/* API                                                                 */
	/* ------------------------------------------------------------------ */

	private function request( string $method, string $path, ?array $body, array $headers = [], bool $with_key = true, int $timeout = 20 ): array {
		$h = array_merge( [ 'Accept' => 'application/json', 'User-Agent' => 'CiteKit-ReferenceManager/' . CiteKit_Manager::VERSION ], $headers );
		if ( $with_key && self::connected() ) $h['Authorization'] = 'Bearer ' . self::connection()['key'];
		$args = [ 'method' => $method, 'timeout' => $timeout, 'redirection' => 0, 'limit_response_size' => 2 * 1024 * 1024 + 1, 'sslverify' => true, 'headers' => $h ];
		if ( $body !== null ) {
			$args['headers']['Content-Type'] = 'application/json';
			$args['body'] = is_string( $body['__raw'] ?? null ) ? $body['__raw'] : wp_json_encode( $body );
		}
		$r = wp_safe_remote_request( self::api() . $path, $args );
		if ( is_wp_error( $r ) ) return [ 'code' => 0, 'body' => null, 'headers' => [], 'error' => $r->get_error_message() ];
		if ( strlen( (string) wp_remote_retrieve_body( $r ) ) > 2 * 1024 * 1024 ) return [ 'code' => 0, 'body' => null, 'headers' => [], 'error' => 'CiteKit response too large.' ];
		$hdrs = wp_remote_retrieve_headers( $r );
		$flat = [];
		foreach ( [ 'x-renders-limit', 'x-renders-remaining', 'x-renders-reset', 'retry-after' ] as $k ) {
			if ( isset( $hdrs[ $k ] ) ) $flat[ $k ] = is_array( $hdrs[ $k ] ) ? end( $hdrs[ $k ] ) : (string) $hdrs[ $k ];
		}
		return [ 'code' => (int) wp_remote_retrieve_response_code( $r ), 'body' => json_decode( (string) wp_remote_retrieve_body( $r ), true ), 'headers' => $flat ];
	}

	private function note_quota( array $res ): void {
		if ( ! isset( $res['headers']['x-renders-remaining'] ) ) return;
		$status = get_transient( 'citekit_citator_status' );
		if ( ! is_array( $status ) ) return;
		$status['renders_remaining'] = (int) $res['headers']['x-renders-remaining'];
		set_transient( 'citekit_citator_status', $status, self::STATUS_TTL );
	}

	/** Plan and today's renders, cached for ten minutes. A plan change is copied to the connection. */
	public function status(): ?array {
		if ( ! self::connected() ) return null;
		$s = get_transient( 'citekit_citator_status' );
		if ( is_array( $s ) ) return $s;
		if ( ! get_transient( 'citekit_status_backoff' ) && ! wp_next_scheduled( 'citekit_citator_refresh_status' ) ) {
			wp_schedule_single_event( time(), 'citekit_citator_refresh_status' );
			$this->kick_cron();
		}
		return null;
	}

	public function refresh_status(): ?array {
		if ( ! self::connected() ) return null;
		set_transient( 'citekit_status_backoff', 1, self::STATUS_TTL );
		$key = self::connection()['key'];
		$res = $this->request( 'GET', '/v1/sites/me', null );
		if ( ( self::connection()['key'] ?? '' ) !== $key ) return null;
		if ( $res['code'] === 401 ) { delete_transient( 'citekit_citator_status' ); return null; }
		if ( $res['code'] !== 200 || ! is_array( $res['body'] ) ) return null;
		$conn = self::connection();
		if ( isset( $res['body']['plan'] ) && ( $conn['plan'] ?? '' ) !== $res['body']['plan'] ) {
			$conn['plan']            = (string) $res['body']['plan'];
			$conn['renders_per_day'] = (int) ( $res['body']['renders_per_day'] ?? 0 );
			update_option( self::OPT_CONNECTION, $conn, false );
		}
		set_transient( 'citekit_citator_status', $res['body'], self::STATUS_TTL );
		return $res['body'];
	}

	/**
	 * Connect: one request signed with the Freemius installation secret, answered with a site key.
	 *
	 * @return array{ok:bool, message:string, optin?:bool}
	 */
	public function connect(): array {
		if ( ! function_exists( 'crm_fs' ) ) return [ 'ok' => false, 'message' => 'Licensing is not available on this site.' ];
		$fs   = crm_fs();
		$site = $fs->is_registered() ? $fs->get_site() : null;
		if ( ! $site || empty( $site->id ) || empty( $site->secret_key ) ) {
			return [ 'ok' => false, 'optin' => true, 'message' => 'Opt in to CiteKit updates and licensing first, then connect.' ];
		}
		$raw  = (string) wp_json_encode( [ 'site_url' => Freemius::get_unfiltered_site_url() ] );
		$ts   = time();
		$sig  = hash_hmac( 'sha256', "POST\n/v1/sites/provision\n{$ts}\n" . hash( 'sha256', $raw ), (string) $site->secret_key );
		$res  = $this->request( 'POST', '/v1/sites/provision', [ '__raw' => $raw ], [
			'X-CiteKit-Install'   => (string) $site->id,
			'X-CiteKit-Timestamp' => (string) $ts,
			'X-CiteKit-Signature' => $sig,
		], false );
		if ( $res['code'] !== 201 || empty( $res['body']['key'] ) ) {
			$msg = (string) ( $res['body']['error']['message'] ?? ( $res['error'] ?? 'CiteKit could not be reached. Try again in a few minutes.' ) );
			return [ 'ok' => false, 'message' => $msg ];
		}
		update_option( self::OPT_CONNECTION, [
			'key'             => (string) $res['body']['key'],
			'install_id'      => (string) $res['body']['install_id'],
			'plan'            => (string) $res['body']['plan'],
			'renders_per_day' => (int) $res['body']['renders_per_day'],
			'connected_at'    => time(),
		], false );
		delete_transient( 'citekit_citator_status' );
		delete_transient( 'citekit_status_backoff' );
		// Bibliographies queued while disconnected start rendering now.
		$q = get_option( self::OPT_QUEUE, [] );
		foreach ( array_keys( is_array( $q ) ? $q : [] ) as $ctx ) {
			if ( ! wp_next_scheduled( self::HOOK, [ $ctx ] ) ) wp_schedule_single_event( time() + 5, self::HOOK, [ $ctx ] );
		}
		return [ 'ok' => true, 'message' => 'Connected. Bibliographies in a More style render in the background.' ];
	}

	/** Only explicit site-key rejection from the gateway permits local recovery. */
	private static function confirmed_invalid_key( array $res ): bool {
		return $res['code'] === 401 && ( $res['body']['error']['code'] ?? '' ) === 'UNAUTHORIZED'
			&& in_array( $res['body']['error']['message'] ?? '', [
				'Site key invalid or revoked. Reconnect the site.',
				'This site key is invalid or has been revoked. Reconnect the site in the plugin\'s settings.',
				'Site key revoked.',
			], true );
	}

	public function disconnect(): bool {
		if ( self::connected() ) {
			$key = self::connection()['key'];
			$res = $this->request( 'DELETE', '/v1/sites/me', null );
			if ( ( self::connection()['key'] ?? '' ) !== $key ) return false;
			if ( ! self::confirmed_invalid_key( $res ) && ( $res['code'] !== 200 || ( $res['body']['revoked'] ?? false ) !== true ) ) return false;
		}
		delete_option( self::OPT_CONNECTION );
		delete_transient( 'citekit_citator_status' );
		wp_unschedule_hook( self::HOOK );
		wp_unschedule_hook( 'citekit_citator_refresh_status' );
		delete_transient( 'citekit_status_backoff' );
		return true;
	}

	/**
	 * Renders one sample entry in a style, to check it and to show what it looks like
	 * (counts as one render).
	 *
	 * @param array $style [ 'style' => id ] or [ 'csl' => xml ]
	 */
	private function sample_render( array $style ): array {
		$sample = [ 'id' => 'sample', 'type' => 'article-journal', 'title' => 'Sleep and memory consolidation in adolescents',
			'author' => [ [ 'family' => 'Okafor', 'given' => 'Adaeze' ], [ 'family' => 'Lindqvist', 'given' => 'Eva' ] ],
			'issued' => [ 'date-parts' => [ [ 2024, 3, 12 ] ] ], 'container-title' => 'Journal of Sleep Research',
			'volume' => '33', 'issue' => '2', 'page' => '101-117', 'DOI' => '10.1111/jsr.14001' ];
		$res = $this->request( 'POST', '/v1/cite', $style + [ 'format' => 'html', 'output' => 'bibliography', 'references' => [ $sample ] ] );
		$this->note_quota( $res );
		if ( $res['code'] === 200 ) {
			$text = (string) ( $res['body']['bibliography']['items'][0]['text'] ?? '' );
			return [ 'ok' => true, 'sample' => self::clean_entry( $text ), 'title' => (string) ( $res['body']['style_info']['title'] ?? '' ),
				'class' => (string) ( $res['body']['style_info']['class'] ?? '' ), 'canonical' => (string) ( $res['body']['style'] ?? '' ) ];
		}
		return [ 'ok' => false, 'message' => (string) ( $res['body']['error']['message'] ?? 'The style could not be checked right now.' ) ];
	}

	/** Every style id in the CSL styles repository (independent and dependent), cached for a week. */
	public function catalog(): array {
		$c = get_option( self::OPT_CATALOG, [] );
		return is_array( $c ) && ! empty( $c['ids'] ) ? (array) $c['ids'] : [];
	}

	public function refresh_catalog(): array {
		$headers = [ 'Accept' => 'application/vnd.github+json', 'User-Agent' => 'CiteKit-ReferenceManager/' . CiteKit_Manager::VERSION ];
		$root    = wp_remote_get( self::STYLE_REPO_TREE, [ 'timeout' => 30, 'headers' => $headers ] );
		if ( is_wp_error( $root ) || wp_remote_retrieve_response_code( $root ) !== 200 ) return [ 'ok' => false, 'message' => 'The style list couldn\'t be loaded from GitHub right now. You can still type a style ID.' ];
		$data = json_decode( (string) wp_remote_retrieve_body( $root ), true );
		if ( empty( $data['tree'] ) || ! empty( $data['truncated'] ) ) return [ 'ok' => false, 'message' => 'GitHub returned an incomplete style list. Try again later.' ];
		$ids = [];
		$dependent_sha = '';
		foreach ( $data['tree'] as $item ) {
			$path = (string) ( $item['path'] ?? '' );
			if ( $path === 'dependent' && ( $item['type'] ?? '' ) === 'tree' ) $dependent_sha = (string) ( $item['sha'] ?? '' );
			if ( ( $item['type'] ?? '' ) === 'blob' && preg_match( '~^([a-z0-9][a-z0-9-]*)\.csl$~', $path, $m ) ) $ids[] = $m[1];
		}
		if ( preg_match( '/^[a-f0-9]{40}$/', $dependent_sha ) ) {
			$dep = wp_remote_get( 'https://api.github.com/repos/citation-style-language/styles/git/trees/' . $dependent_sha, [ 'timeout' => 30, 'headers' => $headers ] );
			if ( ! is_wp_error( $dep ) && wp_remote_retrieve_response_code( $dep ) === 200 ) {
				$dd = json_decode( (string) wp_remote_retrieve_body( $dep ), true );
				foreach ( (array) ( $dd['tree'] ?? [] ) as $item ) {
					if ( ( $item['type'] ?? '' ) === 'blob' && preg_match( '~^([a-z0-9][a-z0-9-]*)\.csl$~', (string) ( $item['path'] ?? '' ), $m ) ) $ids[] = $m[1];
				}
			}
		}
		$ids = array_values( array_unique( $ids ) );
		sort( $ids );
		if ( count( $ids ) < 100 ) return [ 'ok' => false, 'message' => 'GitHub returned an incomplete style list. Try again later.' ];
		update_option( self::OPT_CATALOG, [ 'ids' => $ids, 'at' => time() ], false );
		return [ 'ok' => true, 'message' => sprintf( '%s styles listed. Start typing in CSL style ID to search them.', number_format_i18n( count( $ids ) ) ) ];
	}

	/* ------------------------------------------------------------------ */
	/* Settings                                                            */
	/* ------------------------------------------------------------------ */

	public function register_settings(): void {
		register_setting( 'citekit_settings', self::OPT_LOCALE, [ 'type' => 'string', 'default' => '',
			'sanitize_callback' => static function ( $v ) { return $v === 'site' ? 'site' : ''; } ] );
	}

	private static function preview_html( string $html ): string {
		return wp_kses( $html, [ 'i' => [], 'em' => [], 'b' => [], 'strong' => [], 'sup' => [], 'sub' => [], 'span' => [ 'style' => true, 'class' => true ], 'a' => [ 'href' => true, 'rel' => true ] ] );
	}

	private static function active_preview( string $id ): array {
		if ( in_array( $id, self::BUILT_IN, true ) ) {
			return CiteKit_Manager::instance()->builtin_style_preview( $id );
		}
		$info = get_option( self::OPT_STYLE_INFO, [] );
		if ( ( $info['id'] ?? '' ) === $id ) return [ 'id' => $id, 'title' => self::label( $id ), 'sample' => self::preview_html( (string) ( $info['sample'] ?? '' ) ) ];
		return [ 'id' => $id, 'title' => self::label( $id ), 'sample' => '' ];
	}

	/** Validate and persist the selection independently of the general settings form. */
	public function ajax_choose_style(): void {
		check_ajax_referer( 'citekit_choose_style', 'nonce' );
		if ( ! current_user_can( 'manage_options' ) ) wp_send_json_error( [ 'message' => 'Not allowed.' ], 403 );
		$id = isset( $_POST['style'] ) && is_string( $_POST['style'] ) ? wp_unslash( $_POST['style'] ) : '';
		if ( in_array( $id, self::BUILT_IN, true ) ) {
			$preview = self::active_preview( $id );
			update_option( 'citekit_bib_style', $id );
			update_option( self::OPT_FALLBACK, $id, false );
			wp_send_json_success( $preview );
		}
		if ( $id !== '' && $id === self::style_id() && ( ! self::is_custom( $id ) || isset( self::custom_styles()[ $id ] ) ) ) {
			$preview = self::active_preview( $id );
			if ( $preview['sample'] !== '' ) {
				update_option( 'citekit_bib_style', $id );
				wp_send_json_success( $preview );
			}
		}
		if ( ! self::connected() || ! preg_match( '/^[a-z0-9][a-z0-9-]{0,150}$/', $id ) || self::is_custom( $id ) ) wp_send_json_error( [ 'message' => 'Choose a valid repository style on a connected site.' ], 400 );
		$info = get_option( self::OPT_STYLE_INFO, [] );
		if ( ( $info['id'] ?? '' ) === $id && ! empty( $info['sample'] ) ) {
			$check = [ 'ok' => true, 'canonical' => $id, 'title' => $info['title'], 'class' => $info['class'], 'sample' => $info['sample'] ];
		} else {
			$cache = 'citekit_style_sample_' . md5( $id );
			$check = get_transient( $cache );
			if ( ! is_array( $check ) || empty( $check['ok'] ) ) {
				$check = $this->sample_render( [ 'style' => $id ] );
				if ( ! $check['ok'] ) wp_send_json_error( [ 'message' => $check['message'] ], 400 );
				set_transient( $cache, $check, DAY_IN_SECONDS );
			}
		}
		$canonical = $check['canonical'] ?: $id;
		if ( ! preg_match( '/^[a-z0-9][a-z0-9-]{0,150}$/', $canonical ) || self::is_custom( $canonical ) ) wp_send_json_error( [ 'message' => 'Invalid style response.' ], 502 );
		if ( in_array( $canonical, self::BUILT_IN, true ) ) {
			$preview = self::active_preview( $canonical );
			update_option( 'citekit_bib_style', $canonical );
			update_option( self::OPT_FALLBACK, $canonical, false );
			wp_send_json_success( $preview );
		}
		if ( empty( $check['sample'] ) ) wp_send_json_error( [ 'message' => 'The service returned an empty style preview.' ], 502 );
		$this->select_style( $canonical, $check['title'] ?: $canonical, $check['class'], $check['sample'] );
		wp_send_json_success( self::active_preview( $canonical ) );
	}

	private function flash( string $type, string $message ): void {
		set_transient( 'citekit_citator_notice_' . get_current_user_id(), [ 'type' => $type, 'message' => $message ], MINUTE_IN_SECONDS * 5 );
	}

	private function back(): void {
		wp_safe_redirect( admin_url( 'admin.php?page=citekit-settings#citekit-more-styles' ) );
		exit;
	}

	private function guard( string $nonce ): void {
		check_admin_referer( $nonce );
		if ( ! current_user_can( 'manage_options' ) ) wp_die( esc_html__( 'You are not allowed to do that.', 'citation-reference-manager' ) );
	}

	public function handle_connect(): void {
		$this->guard( 'citekit_citator_connect' );
		$r = $this->connect();
		if ( ! empty( $r['optin'] ) && function_exists( 'crm_fs' ) ) {
			$to = self::optin_url();
			if ( $to === '' ) {
				$this->flash( 'error', 'The CiteKit opt-in screen isn\'t available on this site right now, so it can\'t be connected. Deactivate and reactivate Reference Manager to see the opt-in again.' );
				$this->back();
			}
			// Remembered so the opt-in returns here and the connection finishes by itself.
			set_transient( self::OPTIN_FLAG . get_current_user_id(), 1, DAY_IN_SECONDS * 7 );
			wp_safe_redirect( $to );
			exit;
		}
		$this->flash( $r['ok'] ? 'success' : 'error', $r['message'] );
		$this->back();
	}

	public function handle_disconnect(): void {
		$this->guard( 'citekit_citator_disconnect' );
		if ( ! $this->disconnect() ) {
			$this->flash( 'error', 'Remote revocation could not be confirmed. Your connection was retained; retry or contact support.' );
			$this->back();
			return;
		}
		$this->flash( 'success', 'Disconnected. Bibliographies keep the entries already rendered; new ones use ' . strtoupper( self::fallback_style() ) . '.' );
		$this->back();
	}

	public function handle_upload(): void {
		$this->guard( 'citekit_citator_upload' );
		$file = $_FILES['citekit_csl_file'] ?? null; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
		if ( ! is_array( $file ) || ( $file['error'] ?? UPLOAD_ERR_NO_FILE ) !== UPLOAD_ERR_OK || empty( $file['tmp_name'] ) || ! is_uploaded_file( $file['tmp_name'] ) ) {
			$this->flash( 'error', 'Choose a .csl file to upload.' );
			$this->back();
		}
		$name = sanitize_file_name( (string) ( $file['name'] ?? '' ) );
		if ( strtolower( pathinfo( $name, PATHINFO_EXTENSION ) ) !== 'csl' ) {
			$this->flash( 'error', 'Upload a file ending in .csl.' );
			$this->back();
		}
		if ( (int) ( $file['size'] ?? 0 ) > self::MAX_CSL_BYTES ) {
			$this->flash( 'error', 'The file is larger than 200 KB.' );
			$this->back();
		}
		$r = $this->add_custom( (string) file_get_contents( $file['tmp_name'] ), $name );
		$this->flash( $r['ok'] ? 'success' : 'error', $r['message'] );
		$this->back();
	}

	public function handle_use(): void {
		$this->guard( 'citekit_citator_use' );
		$id = sanitize_key( wp_unslash( $_GET['style'] ?? '' ) );
		$c  = self::custom_styles();
		if ( isset( $c[ $id ] ) ) {
			$this->select_style( $id, (string) $c[ $id ]['title'], (string) $c[ $id ]['class'], (string) ( $c[ $id ]['sample'] ?? '' ) );
			$this->flash( 'success', sprintf( '%s selected as your citation style.', $c[ $id ]['title'] ) );
		}
		$this->back();
	}

	public function handle_delete(): void {
		$this->guard( 'citekit_citator_delete' );
		$id = sanitize_key( wp_unslash( $_GET['style'] ?? '' ) );
		$c  = self::custom_styles();
		if ( isset( $c[ $id ] ) ) {
			$title = (string) $c[ $id ]['title'];
			unset( $c[ $id ] );
			update_option( self::OPT_CUSTOM, $c, false );
			if ( self::style_id() === $id ) {
				delete_option( self::OPT_STYLE );
				delete_option( self::OPT_STYLE_INFO );
				if ( (string) get_option( 'citekit_bib_style', '' ) === $id ) update_option( 'citekit_bib_style', self::fallback_style() );
			}
			$this->flash( 'success', sprintf( '%s was deleted.', $title ) );
		}
		$this->back();
	}

	public function handle_catalog(): void {
		$this->guard( 'citekit_citator_catalog' );
		$r = $this->refresh_catalog();
		$this->flash( $r['ok'] ? 'success' : 'error', $r['message'] );
		$this->back();
	}

	private function on_settings_page(): bool {
		return is_admin() && isset( $_GET['page'] ) && $_GET['page'] === 'citekit-settings'; // phpcs:ignore WordPress.Security.NonceVerification
	}

	/**
	 * Outside the settings form (forms can't nest): the upload form the file input belongs to,
	 * and the style ID search.
	 */
	public function settings_footer(): void {
		if ( ! $this->on_settings_page() ) return;
		if ( self::custom_allowed() ) {
			echo '<form id="citekit-csl-upload" method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" enctype="multipart/form-data">';
			echo '<input type="hidden" name="action" value="citekit_citator_upload">';
			wp_nonce_field( 'citekit_citator_upload' );
			echo '</form>';
		}
		$ids = $this->catalog();
		$script = <<<'JS'
(function(){
 var open=document.getElementById('ck-citator-browse-open'), modal=document.getElementById('ck-citator-browser');
 var select=document.getElementById('citekit_bib_style'), hidden=document.getElementById('citekit_citator_style');
 var preview=document.getElementById('ck-citator-current-preview'), feedback=document.getElementById('ck-citator-style-feedback');
 if(!select||select.tagName!=='SELECT'||!preview||!feedback)return;
 var input=document.getElementById('ck-citator-search'), list=document.getElementById('ck-citator-browser-results');
 var choose=document.getElementById('ck-citator-browser-choose'), help=document.getElementById('ck-citator-browser-help');
 var all=window.citekitStyleIds||[], current='', previousFocus=null, busy=false, savedId=select.value;
 var nativeIds=window.citekitNativeStyles||[];
 var form=select.form; if(form)form.addEventListener('submit',function(e){if(busy)e.preventDefault();});
 function label(id){return id.split('-').map(function(w){return w.toLowerCase()==='abnt'?'ABNT':w.charAt(0).toUpperCase()+w.slice(1)}).join(' ');}
 function close(){if(busy)return;modal.hidden=true;document.body.classList.remove('ck-citator-modal-open');if(previousFocus)previousFocus.focus();}
 function render(){var q=input.value.toLowerCase().trim(), matches=[], i, id;
  list.textContent='';current='';choose.disabled=true;
  if(!q){help.textContent='Type a name or CSL ID to find styles. Searching does not use renders.';return;}
  for(i=0;i<all.length&&matches.length<30;i++){id=all[i];if(id.indexOf(q)!==-1||label(id).toLowerCase().indexOf(q)!==-1)matches.push(id);}
  if(!matches.length && /^[a-z0-9][a-z0-9-]*$/.test(q))matches.push(q);
  matches.forEach(function(id){var b=document.createElement('button');b.type='button';b.className='ck-citator-browser-result';b.setAttribute('role','option');b.setAttribute('aria-selected','false');
   var title=document.createElement('strong'),slug=document.createElement('small');title.textContent=label(id);slug.textContent=id;b.append(title,slug);
   b.addEventListener('click',function(){Array.prototype.forEach.call(list.children,function(node){node.setAttribute('aria-selected','false')});b.setAttribute('aria-selected','true');current=id;choose.disabled=false;});list.appendChild(b);});
  help.textContent=all.length?matches.length+' matching styles shown. Choosing a new style validates and saves it immediately (one render).':'Enter an exact CSL style ID. It will be checked when you choose it (one render).';
 }
 function showFeedback(message,failed){feedback.textContent=message;feedback.style.color=failed?'#b32d2e':'';}
 function showPreview(saved){
  preview.dataset.styleId=saved.id;
  preview.querySelector('.ck-citator-preview-name').textContent=saved.title;
  preview.querySelector('.ck-citator-preview-sample').innerHTML=saved.sample||'';
  preview.querySelector('.ck-citator-preview-empty').hidden=!!saved.sample;
 }
 async function saveStyle(id,fromBrowser){
  if(!id||busy)return;
  busy=true;select.disabled=true;if(open)open.disabled=true;
  if(choose)choose.disabled=true;if(input)input.disabled=true;if(list)list.style.pointerEvents='none';
  showFeedback('Saving citation style…',false);if(fromBrowser&&help)help.textContent='Validating and saving style…';
  try {
   var data=new URLSearchParams({action:'citekit_choose_style',nonce:window.citekitChooseNonce,style:id});
   var response=await fetch(window.ajaxurl,{method:'POST',credentials:'same-origin',body:data});
   var result=await response.json();if(!response.ok||!result.success)throw new Error(result.data&&result.data.message||'Style could not be saved.');
   var saved=result.data;
   if(!saved||typeof saved.id!=='string'||typeof saved.title!=='string'||typeof saved.sample!=='string')throw new Error('Invalid style response. Reload settings to verify the selection.');
   var opt=Array.from(select.options).find(function(o){return o.value===saved.id;});
   if(!opt){opt=document.createElement('option');opt.value=saved.id;select.appendChild(opt);}
   opt.textContent=saved.title;
   if(nativeIds.indexOf(saved.id)===-1){
    Array.from(select.options).forEach(function(o){if(o.value!==saved.id&&nativeIds.indexOf(o.value)===-1)o.remove();});
    if(hidden)hidden.value=saved.id;window.citekitStoredStyle=saved.id;
   }
   savedId=saved.id;select.value=savedId;showPreview(saved);showFeedback('Citation style saved.',false);
   busy=false;if(fromBrowser)close();
  }catch(e){select.value=savedId;showFeedback(e.message||'Style could not be saved.',true);if(fromBrowser&&help)help.textContent=e.message||'Style could not be saved.';}
  finally{busy=false;select.disabled=false;if(open)open.disabled=false;if(choose)choose.disabled=!current;if(input)input.disabled=false;if(list)list.style.pointerEvents='';}
 }
 select.addEventListener('change',function(){var id=select.value;select.value=savedId;saveStyle(id,false);});
 if(!open||!modal||!input||!list||!choose||!help)return;
 open.addEventListener('click',function(){if(busy)return;previousFocus=document.activeElement;modal.hidden=false;document.body.classList.add('ck-citator-modal-open');input.value='';render();input.focus();});
 Array.prototype.forEach.call(modal.querySelectorAll('.ck-citator-browser-close'),function(b){b.addEventListener('click',close)});
 modal.addEventListener('click',function(e){if(e.target===modal)close()});
 modal.addEventListener('keydown',function(e){if(e.key==='Escape')close();if(e.key==='Tab'){var t=modal.querySelectorAll('button:not([disabled]),input');if(!t.length)return;var first=t[0],last=t[t.length-1];if(e.shiftKey&&document.activeElement===first){last.focus();e.preventDefault()}else if(!e.shiftKey&&document.activeElement===last){first.focus();e.preventDefault()}}});
 input.addEventListener('input',render);
 choose.addEventListener('click',function(){saveStyle(current,true);});
})();
JS;
		$setup = 'window.citekitNativeStyles=' . wp_json_encode( self::BUILT_IN ) . ';window.citekitStyleIds=' . wp_json_encode( $ids ) . ';window.citekitStoredStyle=' . wp_json_encode( self::style_id() ) . ';window.citekitChooseNonce=' . wp_json_encode( wp_create_nonce( 'citekit_choose_style' ) ) . ';';
		if ( function_exists( 'wp_print_inline_script_tag' ) ) {
			wp_print_inline_script_tag( $setup . $script );
		} else {
			echo '<script>' . $setup . $script . '</script>'; // phpcs:ignore WordPress.Security.EscapeOutput
		}
	}

	/** The More styles rows of the Bibliography settings card. */
	public function settings_rows(): void {
		$notice = get_transient( 'citekit_citator_notice_' . get_current_user_id() );
		if ( is_array( $notice ) ) delete_transient( 'citekit_citator_notice_' . get_current_user_id() );
		$optin = self::optin_state();
		// Back from the opt-in: finish connecting without a second click.
		if ( ! self::connected() && $optin === 'registered' && get_transient( self::OPTIN_FLAG . get_current_user_id() ) ) {
			delete_transient( self::OPTIN_FLAG . get_current_user_id() );
			$r      = $this->connect();
			$notice = [ 'type' => $r['ok'] ? 'success' : 'error', 'message' => $r['message'] ];
		}
		$status  = $this->status();
		$conn    = self::connection();   // status() may have disconnected a revoked key or updated the plan
		$id      = self::style_id();
		$preview = self::active_preview( CiteKit_Manager::instance()->default_style() );
		$custom  = self::custom_styles();
		$catalog = self::connected() ? $this->catalog() : [];
		$site_l  = str_replace( '_', '-', (string) get_locale() );
		$url     = static function ( string $action, array $args = [] ) {
			return wp_nonce_url( add_query_arg( array_merge( [ 'action' => $action ], $args ), admin_url( 'admin-post.php' ) ), $action );
		};
		?>
		<div class="ck-setting-row" id="citekit-more-styles">
			<div class="ck-citator-head">
				<span class="ck-setting-label">Extended citation styles</span>
				<?php if ( ! empty( $conn['key'] ) ) : ?>
					<span class="ck-citator-status">
						<span class="ck-badge ck-badge--live"><?php echo esc_html( ( $conn['plan'] ?? 'free' ) === 'pro' ? 'Connected · Pro' : 'Connected' ); ?></span>

					</span>
				<?php endif; ?>
			</div>
			<?php if ( ! empty( $conn['key'] ) ) : ?>
				<div class="ck-citator-browser" id="ck-citator-browser" hidden role="dialog" aria-modal="true" aria-labelledby="ck-citator-browser-heading">
					<div class="ck-citator-browser-panel">
						<div class="ck-citator-browser-top"><h2 id="ck-citator-browser-heading">Find a citation style</h2><button type="button" class="button ck-citator-browser-close" aria-label="Close">&times;</button></div>
						<label for="ck-citator-search">Search styles by name or CSL ID</label>
						<input type="search" id="ck-citator-search" class="regular-text" placeholder="e.g. ABNT, Vancouver, Chicago, turabian">
						<div id="ck-citator-browser-results" class="ck-citator-browser-results" role="listbox" aria-label="Matching citation styles"></div>
						<p class="description" id="ck-citator-browser-help">Browsing is free. Choosing a new style checks and saves it immediately, using one render.</p>
						<?php if ( ! $catalog ) : ?><p class="description">To search the full directory, <a href="<?php echo esc_url( $url( 'citekit_citator_catalog' ) ); ?>">load the CSL style catalog</a> first. Otherwise enter an exact CSL ID.</p><?php endif; ?>
						<div class="ck-citator-browser-foot"><button type="button" class="button ck-citator-browser-close">Cancel</button><button type="button" class="button button-primary" id="ck-citator-browser-choose" disabled>Choose style</button></div>
					</div>
				</div>
			<?php endif; ?>
			<?php if ( is_array( $notice ) ) : ?>
				<div class="notice notice-<?php echo esc_attr( $notice['type'] === 'success' ? 'success' : 'error' ); ?> inline"><p><?php echo esc_html( $notice['message'] ); ?></p><?php if ( $notice['type'] !== 'success' ) : ?><p><?php echo CiteKit_AI_Help::link( 'style' ); ?></p><?php endif; ?></div>
			<?php endif; ?>

			<?php if ( empty( $conn['key'] ) ) : ?>
				<div class="ck-citator">
					<div class="ck-citator-section">
						<p>Use any of the 10,000+ styles in the CSL style repository, or upload your own .csl file. Connecting sends this site's install ID and, for each bibliography in one of these styles, its reference details and the order they are cited in to api.citekit.com.</p>
						<?php if ( $optin === 'pending' ) : ?>
							<p><strong>Check your email.</strong> Click the confirmation link we sent to the address you opted in with, then come back and connect.</p>
							<p><a class="ck-btn ck-btn-primary" href="<?php echo esc_url( $url( 'citekit_citator_connect' ) ); ?>">Start the opt-in again</a></p>
						<?php elseif ( $optin === 'unavailable' ) : ?>
							<p><strong>The CiteKit opt-in isn't available on this site right now.</strong> Deactivate and reactivate Reference Manager to see it again, then connect here.</p>
						<?php else : ?>
							<p><a class="ck-btn ck-btn-primary" href="<?php echo esc_url( $url( 'citekit_citator_connect' ) ); ?>"><?php echo $optin === 'registered' ? 'Connect to CiteKit' : 'Opt in and connect'; ?></a></p>
						<?php endif; ?>
					</div>
				</div>
			<?php endif; ?>

			<div class="ck-citator">
				<input type="hidden" id="citekit_citator_style" value="<?php echo esc_attr( $id ); ?>">
				<div class="ck-citator-section ck-citator-preview" id="ck-citator-current-preview" data-style-id="<?php echo esc_attr( $preview['id'] ); ?>">
					<strong>Current style preview</strong>
					<p class="ck-citator-preview-name"><?php echo esc_html( $preview['title'] ); ?></p>
					<p class="ck-citator-preview-sample"><?php echo self::preview_html( $preview['sample'] ); ?></p>
					<p class="ck-citator-preview-empty"<?php echo $preview['sample'] !== '' ? ' hidden' : ''; ?>>Preview unavailable. Select a style to check it.</p>
					<p id="ck-citator-style-feedback" role="status" aria-live="polite"></p>
				</div>
				<?php if ( ! empty( $conn['key'] ) || $id !== '' ) : ?>
					<details class="ck-citator-advanced">
						<summary>Advanced citation settings</summary>

					<?php if ( ! empty( $conn['key'] ) && self::custom_allowed() ) : ?>
						<div class="ck-citator-section">
							<span class="ck-citator-title">Your own styles</span>
							<?php if ( $custom ) : ?>
								<ul class="ck-citator-custom">
									<?php foreach ( $custom as $cid => $c ) : ?>
										<li>
											<span class="ck-citator-custom-name"><strong><?php echo esc_html( (string) $c['title'] ); ?></strong> <span><?php echo esc_html( (string) $c['name'] ); ?></span></span>
											<span class="ck-citator-custom-actions">
												<?php if ( $cid === $id ) : ?>
													<span class="ck-badge ck-badge--live">In use</span>
												<?php else : ?>
													<a class="ck-citator-link" href="<?php echo esc_url( $url( 'citekit_citator_use', [ 'style' => $cid ] ) ); ?>">Use</a>
												<?php endif; ?>
												<a class="ck-citator-link ck-citator-delete" href="<?php echo esc_url( $url( 'citekit_citator_delete', [ 'style' => $cid ] ) ); ?>">Delete</a>
											</span>
										</li>
									<?php endforeach; ?>
								</ul>
							<?php endif; ?>
							<div class="ck-citator-upload">
								<input type="file" name="citekit_csl_file" accept=".csl" form="citekit-csl-upload">
								<button type="submit" class="ck-btn" form="citekit-csl-upload">Upload .csl</button>
							</div>
							<p class="ck-setting-hint">An independent CSL style file, up to 200 KB. Checking it uses one render.</p>
						</div>
					<?php endif; ?>

					<div class="ck-citator-section">
						<label class="ck-citator-title" for="citekit_citator_locale">Style language</label>
						<select name="<?php echo esc_attr( self::OPT_LOCALE ); ?>" id="citekit_citator_locale" class="ck-settings-select">
							<option value="" <?php selected( get_option( self::OPT_LOCALE, '' ), '' ); ?>>The style's own language</option>
							<option value="site" <?php selected( get_option( self::OPT_LOCALE, '' ), 'site' ); ?>><?php echo esc_html( 'This site\'s language (' . $site_l . ')' ); ?></option>
						</select>
					</div>
						<div class="ck-citator-section ck-citator-connection-details">
							<?php if ( $status ) : ?><p><?php echo esc_html( sprintf( '%1$d of %2$d renders remaining today.', (int) $status['renders_remaining'], (int) $status['renders_per_day'] ) ); ?></p><?php endif; ?>
							<?php if ( ! empty( $conn['key'] ) ) : ?>
								<a class="ck-citator-link" href="<?php echo esc_url( $url( 'citekit_citator_connect' ) ); ?>">Reconnect to CiteKit</a>
								<span aria-hidden="true"> · </span>
								<a class="ck-citator-link" href="<?php echo esc_url( $url( 'citekit_citator_disconnect' ) ); ?>">Disconnect Citator</a>
							<?php endif; ?>
						</div>
					</details>
				<?php endif; ?>
			</div>
		</div>
		<?php
	}

	/* ------------------------------------------------------------------ */
	/* Uninstall                                                           */
	/* ------------------------------------------------------------------ */

	public static function uninstall(): void {
		foreach ( [ self::OPT_CONNECTION, self::OPT_STYLE, self::OPT_STYLE_INFO, self::OPT_LOCALE, self::OPT_FALLBACK, self::OPT_QUEUE, self::OPT_CUSTOM, self::OPT_CATALOG ] as $o ) delete_option( $o );
		delete_transient( 'citekit_citator_status' );
		delete_post_meta_by_key( self::META );
		wp_unschedule_hook( self::HOOK );
		wp_unschedule_hook( 'citekit_citator_refresh_status' );
		delete_transient( 'citekit_status_backoff' );
		global $wpdb;
		$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->options} WHERE option_name LIKE %s OR option_name LIKE %s", // phpcs:ignore
			$wpdb->esc_like( '_transient_' . self::LIST_PREFIX ) . '%', $wpdb->esc_like( '_transient_timeout_' . self::LIST_PREFIX ) . '%' ) );
	}
}
