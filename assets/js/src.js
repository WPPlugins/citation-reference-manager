jQuery(function ($) {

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
