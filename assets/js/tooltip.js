/**
 * CiteKit — front-end hover/focus handlers for tooltips and footnotes.
 *
 * Desktop: hover and focus (CSS handles this via :hover / :focus).
 * Touch devices (hover:none): tap-to-toggle via .open class.
 *
 * We only need JS for the tap-toggle on touch; all other behavior is CSS.
 */
jQuery( function ( $ ) {

	// Tap-to-toggle on touch devices
	function isTouch() {
		return window.matchMedia && window.matchMedia( '(hover:none)' ).matches;
	}

	// ── Tooltips ─────────────────────────────────────────────────────────────
	$( document ).on( 'click', '.ck-tooltip', function ( e ) {
		if ( ! isTouch() ) return;
		// Don't hijack clicks inside the popup itself
		if ( $( e.target ).closest( '.ck-tooltip-popup' ).length ) return;
		e.preventDefault();
		$( '.ck-tooltip' ).not( this ).removeClass( 'open' );
		$( this ).toggleClass( 'open' );
	} );

	// ── Footnote markers ─────────────────────────────────────────────────────
	// On desktop: hover shows popup (CSS). Clicking the anchor still scrolls
	// to the bottom-of-post footnote entry (default anchor behavior).
	// On touch: first tap toggles popup, second tap follows link.
	$( document ).on( 'click', '.ck-footnote', function ( e ) {
		if ( ! isTouch() ) return;
		var $fn = $( this );
		if ( $fn.hasClass( 'open' ) ) {
			// Second tap — let the anchor navigate to the bottom entry
			return;
		}
		if ( $( e.target ).closest( '.ck-footnote-popup' ).length ) return;
		e.preventDefault();
		$( '.ck-footnote' ).not( this ).removeClass( 'open' );
		$fn.addClass( 'open' );
	} );

	// Close any open popups when clicking elsewhere
	$( document ).on( 'click', function ( e ) {
		if ( ! $( e.target ).closest( '.ck-tooltip, .ck-footnote' ).length ) {
			$( '.ck-tooltip.open, .ck-footnote.open' ).removeClass( 'open' );
		}
	} );

	// Close on Escape
	$( document ).on( 'keydown', function ( e ) {
		if ( e.key === 'Escape' ) {
			$( '.ck-tooltip.open, .ck-footnote.open' ).removeClass( 'open' );
		}
	} );

} );
