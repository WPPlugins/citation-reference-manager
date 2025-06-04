jQuery(function ($) {
  $(document)
    .on('mouseenter', '.ck-footnote', function () {
      $(this).find('.ck-footnote-popup').fadeIn(120);
    })
    .on('mouseleave', '.ck-footnote', function () {
      $(this).find('.ck-footnote-popup').fadeOut(120);
    });


$(document).on('click', '.ck-footnote', function (e) {
  if (window.matchMedia('(hover:none)').matches) {
    e.preventDefault();           
    $('.ck-footnote').not(this).removeClass('open');
    $(this).toggleClass('open');
  }
});

});

