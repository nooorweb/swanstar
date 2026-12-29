(function($) {
  'use strict';
  $(function() {
    $('[data-bs-toggle="offcanvas"]').on("click", function(e) {
      if (window.matchMedia('(max-width: 991.98px)').matches) {
        return;
      }
      $('.sidebar-offcanvas').toggleClass('active');
    });
  });
})(jQuery);
