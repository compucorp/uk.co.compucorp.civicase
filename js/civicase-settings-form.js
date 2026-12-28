(function ($) {
  $(document).on('crmLoad', function () {
    var $togglesThatChangeVisibility = $('input[type="checkbox"][data-toggles-visibility-for]');
    var $multiCaseClient = $('#civicaseAllowMultipleClients');
    var $singleCaseRole = $('#civicaseSingleCaseRolePerType');

    (function init () {
      changeVisibilityOfToggledFields();
      changeVisibilityOfSingleCaseRole();

      $togglesThatChangeVisibility.change(changeVisibilityOfToggledFields);
      $multiCaseClient.change(changeVisibilityOfSingleCaseRole);
    })();

    /**
     * Shows the fields that belong to a setting only when that setting is on.
     */
    function changeVisibilityOfToggledFields () {
      $togglesThatChangeVisibility.each(function () {
        $('.' + $(this).data('toggles-visibility-for')).closest('tr')
          .toggle($(this).prop('checked'));
      });
    }

    /**
     * Shows the single case role setting only when a case has one client, and
     * switches it off otherwise.
     */
    function changeVisibilityOfSingleCaseRole () {
      var multiCaseClient = ($multiCaseClient.val() || '').toLowerCase();

      if (multiCaseClient === 'default') {
        multiCaseClient = $singleCaseRole.attr('defaultMultipleCaseClient') || '0';
      }

      $singleCaseRole.closest('tr').toggle(multiCaseClient === '0');

      if (multiCaseClient !== '0') {
        $singleCaseRole.prop('checked', false);
      }
    }
  });
})(CRM.$);
