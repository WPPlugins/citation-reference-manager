jQuery(function ($) {
function getNonce () {

  return citekitAjax.nonce || citekitAjax.nonce_box || '';
}


	$(document).on('click', '.ck-remove', function () {
		if (!confirm('Delete this citation from this post?')) return;

		const $btn   = $(this);
		const uuid   = $btn.data('uuid');
		const postID = $('#post_ID').val() || citekitAjax.post_id || 0;

		$btn.prop('disabled', true);

		$.post(citekitAjax.ajax_url, {
			action: 'citekit_remove_cite',
			nonce: getNonce(),
			uuid: uuid,
			post_id: postID
		}).done(function (resp) {
			if (resp.success) {
				$btn.closest('tr').fadeOut(200, function () {
					$(this).remove();
				});
			} else {
				alert(resp.data || 'Could not remove citation.');
				$btn.prop('disabled', false);
			}
		});
	});


	let $activeTip = null;

	$(document)
		.on('mouseenter', '.ck-tooltip-wrapper', function (e) {
			$activeTip = $(this).find('.ck-tooltip');
			if ($activeTip.length) {
				$activeTip.css({
					display: 'block',
					top: e.clientY + 12,
					left: e.clientX + 12
				});
			}
		})
		.on('mousemove', '.ck-tooltip-wrapper', function (e) {
			if ($activeTip && $activeTip.length) {
				$activeTip.css({
					top: e.clientY + 12,
					left: e.clientX + 12
				});
			}
		})
		.on('mouseleave', '.ck-tooltip-wrapper', function () {
			if ($activeTip && $activeTip.length) {
				$activeTip.hide();
				$activeTip = null;
			}
		});


	$(document).on('blur', '.ck-cell', function () {
		const $cell = $(this);
		const uuid  = $cell.closest('tr').data('uuid');
		const field = $cell.data('field');
		const value = $.trim($cell.text());

		if (!uuid || !field) return;

		$.post(citekitAjax.ajax_url, {
			action: 'citekit_save_row',
			nonce: citekitAjax.nonce,
			uuid: uuid,
			field: field,
			value: value
		});
	});


	$('#ck-master').on('change', function () {
		$('.ck-row').prop('checked', this.checked);
	});


	$('.ck-search').on('input', function () {
		const q = $(this).val().toLowerCase();
		$('.ck-table tbody tr').each(function () {
			const match = $(this).text().toLowerCase().includes(q);
			$(this).toggle(match);
		});
	});

});

