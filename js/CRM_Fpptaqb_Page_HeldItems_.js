CRM.$(function($) {
  $(document).on('crmPopupFormSuccess', 'a.fpptaqb-itemaction', function(e) {
    // On completion of any itemaction, reload the page contents.
    $('#crm-main-content-wrapper').crmSnippet().crmSnippet('refresh');
  });
});
