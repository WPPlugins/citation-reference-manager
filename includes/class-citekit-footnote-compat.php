<?php
/**
 * Footnotes written for other plugins, shown as CiteKit footnotes.
 *
 * Easy Footnotes:       [efn_note]Note[/efn_note]
 * Footnotes Made Easy:  text ((Note)) and ((ref:2))
 * footnotes:            text((Note)), with or without a space before it
 *
 * (( )) notes are also read in content added while the post is shown, such as a TablePress
 * table, so they number in one sequence with the post's own notes and appear in its list.
 *
 * Nothing is rewritten in the database: the notation is read each time a post is shown and
 * handed to CiteKit's own [footnote] handling, so numbering, the list, previews and
 * accessibility are the same as for any CiteKit footnote. Both are off by default, and neither
 * takes over while the plugin it comes from is still active.
 */

defined( 'ABSPATH' ) || exit;

class CiteKit_Footnote_Compat {

	const OPT_EFN = 'citekit_compat_efn';
	const OPT_FME = 'citekit_compat_fme';
	const OPT_FNP = 'citekit_compat_fnp';

	/** Longest note read from (( )); anything longer is left as text. */
	const MAX_NOTE = 4000;

	/** Inline elements a (( )) note may contain; anything block-level ends the attempt. */
	const INLINE = [ 'a', 'abbr', 'b', 'bdi', 'bdo', 'br', 'cite', 'code', 'data', 'dfn', 'em', 'i', 'kbd', 'mark', 'q', 's', 'samp', 'small', 'span', 'strong', 'sub', 'sup', 'time', 'u', 'var', 'wbr' ];

	private static ?self $instance = null;
	private CiteKit_Manager $manager;
	private bool $efn_ours = false;

	public static function instance(): self {
		if ( null === self::$instance ) self::$instance = new self( CiteKit_Manager::instance() );
		return self::$instance;
	}

	private function __construct( CiteKit_Manager $manager ) {
		$this->manager = $manager;
		// After other plugins have registered their shortcodes on init.
		add_action( 'init', [ $this, 'register' ], 20 );
	}

	public static function efn_enabled(): bool {
		return '1' === (string) get_option( self::OPT_EFN, '0' ) && CiteKit_Modules::on( 'footnotes' );
	}

	public static function fme_enabled(): bool {
		return '1' === (string) get_option( self::OPT_FME, '0' ) && CiteKit_Modules::on( 'footnotes' );
	}

	public static function fnp_enabled(): bool {
		return '1' === (string) get_option( self::OPT_FNP, '0' ) && CiteKit_Modules::on( 'footnotes' );
	}

	/** The footnotes plugin, still active. */
	public static function fnp_active(): bool {
		return defined( 'C_STR_FOOTNOTES_VERSION' ) || class_exists( 'Footnotes_Task' ) || class_exists( 'footnotes\\includes\\Core' );
	}

	/**
	 * How (( )) notes are read: 'loose' anywhere, as the footnotes plugin did; 'strict' only
	 * after a space, as Footnotes Made Easy did; '' not at all.
	 */
	public static function parens_mode(): string {
		if ( self::fnp_enabled() && ! self::fnp_active() && ! self::fme_active() ) return 'loose';
		if ( self::fme_enabled() && ! self::fme_active() && ! self::fnp_active() ) return 'strict';
		return '';
	}

	/** Footnotes Made Easy, still active. */
	public static function fme_active(): bool {
		return class_exists( 'swas_wp_footnotes' ) || defined( 'FME_VERSION' );
	}

	/** Who answers [efn_note] on this site: 'citekit', 'other' or ''. */
	public static function efn_owner(): string {
		global $shortcode_tags;
		if ( empty( $shortcode_tags['efn_note'] ) ) return '';
		$cb = $shortcode_tags['efn_note'];
		return ( is_array( $cb ) && $cb[0] instanceof self ) ? 'citekit' : 'other';
	}

	/** Whether CiteKit's own [footnote] is the one registered. */
	public static function footnote_owner(): string {
		global $shortcode_tags;
		if ( empty( $shortcode_tags['footnote'] ) ) return '';
		$cb = $shortcode_tags['footnote'];
		return ( is_array( $cb ) && $cb[0] instanceof CiteKit_Manager ) ? 'citekit' : 'other';
	}

	public function register(): void {
		if ( self::efn_enabled() && ! shortcode_exists( 'efn_note' ) ) {
			add_shortcode( 'efn_note', [ $this, 'sc_efn_note' ] );
			if ( ! shortcode_exists( 'efn_reset' ) ) add_shortcode( 'efn_reset', [ $this, 'sc_nothing' ] );
			$this->efn_ours = true;
		}
		if ( '' !== self::parens_mode() ) {
			// Before wpautop and shortcodes, so (( )) notes number in order with [footnote].
			add_filter( 'the_content', [ $this, 'convert_parens_filter' ], 7 );
		}
		if ( $this->efn_ours ) {
			add_filter( 'the_content', [ $this, 'append_list_for_efn' ], 7 );
		}
	}

	/** [efn_note]Note[/efn_note]. Easy Footnotes takes no attributes; any given are ignored. */
	public function sc_efn_note( $atts, $content = '' ): string {
		return $this->manager->sc_footnote( [], (string) $content );
	}

	/** [efn_reset] restarted Easy Footnotes' count; CiteKit numbers each post from 1 already. */
	public function sc_nothing(): string {
		return '';
	}

	/** Whether content has a footnotes list placed by hand. */
	private static function has_list( string $content ): bool {
		return (bool) preg_match( '/\[footnotes\b|wp:citekit\/footnotes/', $content );
	}

	/**
	 * Easy Footnotes added its list after the post by itself, so posts written for it have
	 * none: add CiteKit's, unless the post already places one.
	 */
	public function append_list_for_efn( $content ) {
		if ( ! is_string( $content ) || false === strpos( $content, '[efn_note' ) ) return $content;
		if ( 'citekit' !== self::efn_owner() || self::has_list( $content ) ) return $content;
		return $content . "\n\n[footnotes]";
	}

	public function convert_parens_filter( $content ) {
		if ( ! is_string( $content ) || ! self::has_parens( $content ) ) return $content;
		$res = self::convert_parens( $content, 'loose' === self::parens_mode() );
		if ( $res['count'] && ! self::has_list( $res['html'] ) ) {
			$res['html'] .= "\n\n[footnotes]";
		}
		return $res['html'];
	}

	/** Cheap test: could this content hold a (( )) note? */
	public static function has_parens( string $content ): bool {
		$mode = self::parens_mode();
		if ( '' === $mode ) return false;
		if ( 'loose' === $mode ) return false !== strpos( $content, '((' );
		return (bool) preg_match( '/(?:\s|&nbsp;|&#160;|\\\\)\(\(/u', $content );
	}

	/**
	 * (( )) notes still in the finished content: ones added by shortcodes and blocks (a
	 * TablePress table, say), including ones a plugin cached as finished HTML. They become
	 * footnote markers that CiteKit numbers with the rest.
	 *
	 * @return array{html:string,count:int}
	 */
	public static function read_late( string $html ): array {
		if ( ! self::has_parens( $html ) ) return [ 'html' => $html, 'count' => 0 ];
		$manager = CiteKit_Manager::instance();
		return self::convert_parens( $html, 'loose' === self::parens_mode(), static function ( string $note ) use ( $manager ): string {
			$note = trim( $note );
			if ( preg_match( '/^ref:\s*(\d{1,4})$/i', $note, $m ) ) return $manager->late_footnote( '', (int) $m[1] );
			return $manager->late_footnote( $note );
		} );
	}

	/**
	 * Finds Footnotes Made Easy notes and turns them into CiteKit footnote shortcodes.
	 *
	 * A note opens with "((" after a space or line break, as Footnotes Made Easy requires, and
	 * closes at the first "))" outside any parentheses inside it, so ((see (Smith 2020))) keeps
	 * its inner brackets. Left exactly as written: a note in code, pre, script, style, textarea,
	 * kbd or samp; inside an HTML tag or comment; "\((" (written to show the brackets); an empty
	 * note; a note crossing a blank line or a block element such as a new paragraph; and one
	 * that never closes. ((ref:N)) repeats footnote N.
	 *
	 * @return array{html:string,count:int}
	 */
	public static function convert_parens( string $html, bool $loose = false, ?callable $make = null ): array {
		if ( false === strpos( $html, '((' ) ) return [ 'html' => $html, 'count' => 0 ];

		$tokens = self::tokenize( $html );
		$out    = '';
		$count  = 0;
		$n      = count( $tokens );

		for ( $i = 0; $i < $n; $i++ ) {
			$tok = $tokens[ $i ];
			if ( 'text' !== $tok['type'] ) { $out .= $tok['s']; continue; }

			$text = $tok['s'];
			$pos  = 0;
			$len  = strlen( $text );
			while ( $pos < $len ) {
				$at = strpos( $text, '((', $pos );
				if ( false === $at ) { $out .= substr( $text, $pos ); break; }

				// Written as \(( to show the brackets themselves. The first one is written as an
				// entity so the brackets are never read as a note later on.
				if ( $at > 0 && '\\' === $text[ $at - 1 ] ) {
					$out .= substr( $text, $pos, $at - 1 - $pos ) . '&#40;(';
					$pos  = $at + 2;
					continue;
				}

				$lead = self::leading_space( $text, $at );
				if ( null === $lead && $loose ) $lead = 0;
				if ( null === $lead ) {
					$out .= substr( $text, $pos, $at + 2 - $pos );
					$pos  = $at + 2;
					continue;
				}

				$found = self::read_note( $tokens, $i, $at + 2 );
				if ( null === $found ) {
					$out .= substr( $text, $pos, $at + 2 - $pos );
					$pos  = $at + 2;
					continue;
				}

				$out  .= substr( $text, $pos, $at - $lead - $pos ) . ( $make ? $make( $found['note'] ) : self::shortcode_for( $found['note'] ) );
				$count++;
				// Carry on after the closing "))", which may sit in a later text token.
				if ( $found['tok'] === $i ) {
					$pos = $found['pos'];
				} else {
					$i    = $found['tok'];
					$text = $tokens[ $i ]['s'];
					$len  = strlen( $text );
					$pos  = $found['pos'];
				}
			}
		}

		return [ 'html' => $out, 'count' => $count ];
	}

	/** Length of the space before "((" at $at (to be removed with it), or null if there is none. */
	private static function leading_space( string $text, int $at ): ?int {
		if ( 0 === $at ) return null;
		foreach ( [ '&nbsp;', '&#160;', "\xC2\xA0" ] as $nb ) {
			$l = strlen( $nb );
			if ( $at >= $l && substr( $text, $at - $l, $l ) === $nb ) return $l;
		}
		return ctype_space( $text[ $at - 1 ] ) ? 1 : null;
	}

	/**
	 * Reads a note starting at byte $start of token $ti. Returns the note's raw HTML and where
	 * reading should continue, or null when this is not a note.
	 *
	 * @return array{note:string,tok:int,pos:int}|null
	 */
	private static function read_note( array $tokens, int $ti, int $start ): ?array {
		$note  = '';
		$depth = 0;
		$n     = count( $tokens );
		$pos   = $start;
		for ( $t = $ti; $t < $n; $t++ ) {
			$tok = $tokens[ $t ];
			if ( $t > $ti ) $pos = 0;

			if ( 'text' !== $tok['type'] ) {
				if ( 'inline' !== $tok['type'] ) return null;
				$note .= $tok['s'];
				if ( strlen( $note ) > self::MAX_NOTE ) return null;
				continue;
			}

			$s   = $tok['s'];
			$len = strlen( $s );
			for ( $p = $pos; $p < $len; $p++ ) {
				$c = $s[ $p ];
				if ( "\n" === $c && preg_match( '/^\n[ \t]*\n/', substr( $s, $p, 64 ) ) ) return null;
				if ( '(' === $c ) {
					if ( 0 === $depth && $p + 1 < $len && '(' === $s[ $p + 1 ] ) return null; // a second note opening inside this one
					$depth++;
				} elseif ( ')' === $c ) {
					if ( 0 === $depth ) {
						if ( $p + 1 < $len && ')' === $s[ $p + 1 ] ) {
							$note .= substr( $s, $pos, $p - $pos );
							if ( '' === trim( wp_strip_all_tags( $note ) ) ) return null;
							return [ 'note' => $note, 'tok' => $t, 'pos' => $p + 2 ];
						}
						return null; // a lone ")" closes nothing
					}
					$depth--;
				}
			}
			$note .= substr( $s, $pos );
			if ( strlen( $note ) > self::MAX_NOTE ) return null;
		}
		return null;
	}

	/** The CiteKit shortcode for one note's text. */
	private static function shortcode_for( string $note ): string {
		$note = trim( $note );
		if ( preg_match( '/^ref:\s*(\d{1,4})$/i', $note, $m ) ) {
			return '[citekit_footnote ref="' . (int) $m[1] . '"]';
		}
		// Brackets in the note are text, never shortcode delimiters.
		$note = str_replace( [ '[', ']' ], [ '&#91;', '&#93;' ], $note );
		return '[citekit_footnote]' . $note . '[/citekit_footnote]';
	}

	/**
	 * Splits HTML into text, inline tags (which a note may contain), and everything else
	 * (block tags, comments, and elements whose text is never read: code, pre and the like).
	 *
	 * @return array<int, array{type:string,s:string}>
	 */
	private static function tokenize( string $html ): array {
		$re = '#<!--.*?-->'
		    . '|<(pre|script|style|textarea|kbd|samp|code|svg|math)\b[^>]*>.*?</\1\s*>'
		    . '|\[(code|sourcecode|source)\b[^\]]*\].*?\[/\2\]'
		    . '|<[^>]*>#is';
		if ( ! preg_match_all( $re, $html, $m, PREG_OFFSET_CAPTURE | PREG_SET_ORDER ) ) {
			return [ [ 'type' => 'text', 's' => $html ] ];
		}
		$tokens = [];
		$last   = 0;
		foreach ( $m as $hit ) {
			[ $s, $at ] = $hit[0];
			if ( $at > $last ) $tokens[] = [ 'type' => 'text', 's' => substr( $html, $last, $at - $last ) ];
			$tokens[] = [ 'type' => self::token_type( $s, $hit ), 's' => $s ];
			$last     = $at + strlen( $s );
		}
		if ( $last < strlen( $html ) ) $tokens[] = [ 'type' => 'text', 's' => substr( $html, $last ) ];
		return $tokens;
	}

	private static function token_type( string $s, array $hit ): string {
		// Inline code inside a note is kept with it; code anywhere else is never read.
		if ( isset( $hit[1] ) && '' !== $hit[1][0] && -1 !== $hit[1][1] ) {
			return 'code' === strtolower( $hit[1][0] ) ? 'inline' : 'skip';
		}
		if ( isset( $hit[2] ) && '' !== $hit[2][0] && -1 !== $hit[2][1] ) return 'skip';
		if ( 0 === strpos( $s, '<!--' ) ) return 'skip';
		if ( preg_match( '#^</?([a-z][a-z0-9]*)#i', $s, $t ) && in_array( strtolower( $t[1] ), self::INLINE, true ) ) return 'inline';
		return 'block';
	}

	/** The Settings card. */
	public static function render_settings_card(): void {
		$efn = (string) get_option( self::OPT_EFN, '0' );
		$fme = (string) get_option( self::OPT_FME, '0' );
		if ( ! CiteKit_Modules::on( 'footnotes' ) ) {
			// Kept as they are while Footnotes is off, so saving this page doesn't clear them.
			echo '<input type="hidden" name="' . esc_attr( self::OPT_EFN ) . '" value="' . esc_attr( $efn ) . '">';
			echo '<input type="hidden" name="' . esc_attr( self::OPT_FME ) . '" value="' . esc_attr( $fme ) . '">';
			echo '<input type="hidden" name="' . esc_attr( self::OPT_FNP ) . '" value="' . esc_attr( (string) get_option( self::OPT_FNP, '0' ) ) . '">';
			return;
		}
		$efn_other = 'other' === self::efn_owner();
		$fme_on    = self::fme_active();
		$fnp       = (string) get_option( self::OPT_FNP, '0' );
		$fnp_on    = self::fnp_active();
		$fn_other  = 'other' === self::footnote_owner();
		?>
		<div class="ck-settings-card" id="ck-settings-footnote-compat">
			<div class="ck-settings-card-header">
				<div class="ck-settings-card-title"><?php esc_html_e( 'Footnotes from other plugins', 'citation-reference-manager' ); ?></div>
				<div class="ck-settings-card-desc"><?php esc_html_e( 'Show footnotes written for another footnote plugin as CiteKit footnotes, numbered and listed like your own. Your posts are not changed: the notes are read each time a post is shown, so turning this off puts everything back as it was.', 'citation-reference-manager' ); ?></div>
			</div>
			<div class="ck-settings-card-body">
				<div class="ck-setting-row">
					<label class="ck-setting-label"><?php esc_html_e( 'Easy Footnotes', 'citation-reference-manager' ); ?></label>
					<div class="ck-setting-control">
						<label class="ck-check">
							<input type="checkbox" name="<?php echo esc_attr( self::OPT_EFN ); ?>" value="1" <?php checked( '1', $efn ); ?>>
							<span><?php echo wp_kses( __( 'Show <code>[efn_note]Note[/efn_note]</code> footnotes', 'citation-reference-manager' ), [ 'code' => [] ] ); ?></span>
						</label>
						<p class="ck-setting-hint"><?php
							echo $efn_other
								? esc_html__( 'Another plugin, usually Easy Footnotes itself, handles [efn_note] on this site, so it keeps showing these notes. CiteKit shows them once that plugin is deactivated.', 'citation-reference-manager' )
								: esc_html__( 'Posts that don\'t place a footnotes list get one at the end, as Easy Footnotes did.', 'citation-reference-manager' );
						?></p>
					</div>
				</div>
				<div class="ck-setting-row">
					<label class="ck-setting-label"><?php esc_html_e( 'Footnotes Made Easy', 'citation-reference-manager' ); ?></label>
					<div class="ck-setting-control">
						<label class="ck-check">
							<input type="checkbox" name="<?php echo esc_attr( self::OPT_FME ); ?>" value="1" <?php checked( '1', $fme ); ?>>
							<span><?php echo wp_kses( __( 'Show <code>((Note))</code> footnotes', 'citation-reference-manager' ), [ 'code' => [] ] ); ?></span>
						</label>
						<p class="ck-setting-hint"><?php
							echo $fme_on
								? esc_html__( 'Footnotes Made Easy is active, so it keeps showing these notes. CiteKit shows them once it is deactivated.', 'citation-reference-manager' )
								: esc_html__( 'A note needs a space before the opening (( as in Footnotes Made Easy, and ((ref:2)) repeats footnote 2. Code, preformatted text and \\(( are left as written. Only the standard (( and )) are read, not custom delimiters.', 'citation-reference-manager' );
						?></p>
					</div>
				</div>
				<div class="ck-setting-row">
					<label class="ck-setting-label"><?php esc_html_e( 'footnotes', 'citation-reference-manager' ); ?></label>
					<div class="ck-setting-control">
						<label class="ck-check">
							<input type="checkbox" name="<?php echo esc_attr( self::OPT_FNP ); ?>" value="1" <?php checked( '1', $fnp ); ?>>
							<span><?php echo wp_kses( __( 'Show <code>((Note))</code> footnotes written for the footnotes plugin', 'citation-reference-manager' ), [ 'code' => [] ] ); ?></span>
						</label>
						<p class="ck-setting-hint"><?php
							echo $fnp_on
								? esc_html__( 'The footnotes plugin is active, so it keeps showing these notes. CiteKit shows them once it is deactivated.', 'citation-reference-manager' )
								: esc_html__( 'A note can start anywhere, with or without a space before the opening ((, as in the footnotes plugin. Notes in tables and other content shown in the post, such as TablePress tables, are numbered with the rest and listed at the end. Only the standard (( and )) are read, not custom delimiters. Use this or Footnotes Made Easy, not both.', 'citation-reference-manager' );
						?></p>
					</div>
				</div>
				<div class="ck-setting-row">
					<label class="ck-setting-label"><code>[footnote]</code></label>
					<div class="ck-setting-control">
						<p class="ck-setting-hint ck-setting-hint--first"><?php
							echo $fn_other
								? esc_html__( 'Another plugin on this site handles [footnote], so CiteKit leaves those notes to it. CiteKit\'s own footnotes still work through the editor\'s footnote button and [citekit_footnote]Note[/citekit_footnote].', 'citation-reference-manager' )
								: esc_html__( '[footnote]Note[/footnote] is CiteKit\'s own footnote shortcode and always works.', 'citation-reference-manager' );
						?></p>
					</div>
				</div>
			</div>
		</div>
		<?php
	}
}
