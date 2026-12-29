/**
 * Auto DataTables for static admin tables. Skips AJAX/dynamic tables.
 * Login pages never load this (head/foot require session).
 */
(function () {
  function go($) {
    if (!$.fn || !$.fn.DataTable) return;
    if (!document.body || !document.body.classList.contains('admin-portal-sukoon')) return;

    function skip($t) {
      var el = $t.get(0);
      if (!el) return true;
      if ($t.hasClass('no-datatable') || $t.hasClass('dataTable')) return true;
      if ($.fn.DataTable.isDataTable(el)) return true;
      if ($t.closest('.dataTables_wrapper').length) return true;
      if ($t.parents('table').length) return true;
      if (!$t.find('> thead > tr').length) return true;
      if ($t.find('> tbody[id]').length) return true;
      var $tb = $t.find('> tbody');
      if (!$tb.length) return true;
      var $rows = $tb.find('> tr');
      if (!$rows.length) return true;
      if ($rows.find('td[colspan]').length && $rows.length <= 2) return true;
      if ($tb.find('.spinner-border, .fa-spinner, .mdi-loading').length) return true;
      return false;
    }

    $('.content-wrapper table.table, .home-tab table.table').each(function () {
      var $t = $(this);
      if (skip($t)) return;
      try {
        $t.DataTable({
          pageLength: 25,
          lengthMenu: [[10, 25, 50, 100, -1], [10, 25, 50, 100, 'All']],
          order: [],
          autoWidth: false,
          retrieve: true,
          language: {
            search: '',
            searchPlaceholder: 'Search…',
            lengthMenu: 'Show _MENU_',
            info: '_START_–_END_ of _TOTAL_',
            paginate: { previous: 'Prev', next: 'Next' }
          }
        });
      } catch (e) {}
    });
  }

  function wait() {
    if (window.jQuery && jQuery.fn && jQuery.fn.DataTable) {
      jQuery(function () {
        setTimeout(function () { go(jQuery); }, 700);
      });
      return;
    }
    setTimeout(wait, 60);
  }

  if (document.readyState === 'complete') wait();
  else window.addEventListener('load', wait);
})();
