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

// ── METABOX: MARK A ROW AS "TOUCHED" (v3.2.0) ───────────────────────────
	// Flips the hidden ck_more_touched[uuid] input from "0" to "1" so that
	// save_meta_box knows the user actually edited the source_type/extras
	// via the metabox. If the flag is "0", save_meta_box skips writing those
	// fields, so the metabox can't clobber what the sidebar just saved.
	function markTouched(uuid) {
		var $row = $('tr.citebox[data-uuid="' + uuid + '"]');
		$row.find('input.ck-more-touched').val('1');
	}

	// ── METABOX: TOGGLE "MORE FIELDS" ROW (v3.2.0) ──────────────────────────
	$(document).on('click', '.ck-toggle-more', function () {
		var uuid = this.dataset.uuid;
		var $row = $('tr.citebox-more[data-uuid="' + uuid + '"]');
		var open = this.getAttribute('aria-expanded') === 'true';
		if (open) {
			$row.attr('hidden', 'hidden');
			this.setAttribute('aria-expanded', 'false');
		} else {
			$row.removeAttr('hidden');
			this.setAttribute('aria-expanded', 'true');
			// Opening the disclosure alone doesn't count as a real edit, so
			// we DON'T mark touched here. That way a user who just peeks at
			// the extras and closes the disclosure won't accidentally cause
			// the metabox to write stale values over the sidebar's data.
		}
	});

	// ── METABOX: SOURCE TYPE → SHOW/HIDE RELEVANT FIELDS (v3.2.0) ──────────
	$(document).on('change', '.ck-source-type', function () {
		var uuid = this.dataset.uuid;
		var type = this.value;
		markTouched(uuid);
		var $row = $('tr.citebox-more[data-uuid="' + uuid + '"]');
		$row.find('.ck-field-group[data-used-in]').each(function () {
			var usedIn = (this.dataset.usedIn || '').split(',');
			if (usedIn.indexOf(type) !== -1) {
				this.removeAttribute('hidden');
			} else {
				this.setAttribute('hidden', 'hidden');
				var $input = $(this).find('input');
				if ($input.length) $input.val('');
			}
		});
	});

	// ── METABOX: ANY EDIT IN AN EXTRA FIELD → MARK TOUCHED (v3.2.0) ─────────
	// Fires on input in any input inside the More Fields row (journal,
	// volume, issue, pages, publisher, place, edition, doi).
	$(document).on('input', 'tr.citebox-more input', function () {
		var uuid = $(this).closest('tr.citebox-more').attr('data-uuid');
		if (uuid) markTouched(uuid);
	});

	// ── METABOX: SOURCE TYPE → SHOW/HIDE RELEVANT FIELDS (v3.2.0) ──────────
	$(document).on('change', '.ck-source-type', function () {
		var uuid = this.dataset.uuid;
		var type = this.value;
		var $row = $('tr.citebox-more[data-uuid="' + uuid + '"]');
		$row.find('.ck-field-group[data-used-in]').each(function () {
			var usedIn = (this.dataset.usedIn || '').split(',');
			if (usedIn.indexOf(type) !== -1) {
				this.removeAttribute('hidden');
			} else {
				this.setAttribute('hidden', 'hidden');
				// Clear values for hidden fields so they're not silently persisted.
				var $input = $(this).find('input');
				if ($input.length) $input.val('');
			}
		});
	});
});
