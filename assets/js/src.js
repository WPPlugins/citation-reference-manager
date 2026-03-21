/**
 * CiteKit admin JS — src.js
 *
 * Handles the post editor metabox only.
 * The library page is self-contained via inline <script> in render_library_page().
 */
jQuery(function ($) {

	// ── METABOX: REMOVE CITATION ─────────────────────────────────────────────

	$(document).on('click', '.ck-remove', function () {
		if (!confirm('Remove this citation from the post?')) return;

		var $btn   = $(this);
		var uuid   = $btn.data('uuid');
		var postID = $('#post_ID').val() || citekitAjax.post_id || 0;

		$btn.prop('disabled', true);

		$.post(citekitAjax.ajax_url, {
			action:  'citekit_remove_cite',
			nonce:   citekitAjax.nonce_box,
			uuid:    uuid,
			post_id: postID
		}).done(function (resp) {
			if (resp.success) {
				$btn.closest('tr').fadeOut(200, function () { $(this).remove(); });
			} else {
				alert(resp.data || 'Could not remove citation.');
				$btn.prop('disabled', false);
			}
		});
	});

	// ── METABOX: TOOLTIP HOVER ───────────────────────────────────────────────

	var $activeTip = null;

	$(document)
		.on('mouseenter', '.ck-tooltip-wrapper', function (e) {
			$activeTip = $(this).find('.ck-tooltip');
			if ($activeTip.length) {
				$activeTip.css({ display: 'block', top: e.clientY + 12, left: e.clientX + 12 });
			}
		})
		.on('mousemove', '.ck-tooltip-wrapper', function (e) {
			if ($activeTip && $activeTip.length) {
				$activeTip.css({ top: e.clientY + 12, left: e.clientX + 12 });
			}
		})
		.on('mouseleave', '.ck-tooltip-wrapper', function () {
			if ($activeTip && $activeTip.length) { $activeTip.hide(); $activeTip = null; }
		});

});
