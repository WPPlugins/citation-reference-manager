
jQuery(function ($) {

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

	function markTouched(uuid) {
		var $row = $('tr.citebox[data-uuid="' + uuid + '"]');
		$row.find('input.ck-more-touched').val('1');
	}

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

		}
	});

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

	$(document).on('input', 'tr.citebox-more input', function () {
		var uuid = $(this).closest('tr.citebox-more').attr('data-uuid');
		if (uuid) markTouched(uuid);
	});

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

				var $input = $(this).find('input');
				if ($input.length) $input.val('');
			}
		});
	});
});
