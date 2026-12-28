<?php

use Civi\Test\FormTrait;
use Civi\Test\FormWrapper;

/**
 * Tests the CiviCase fields on CiviCRM's own settings pages.
 *
 * @group headless
 */
class CRM_Civicase_Form_Settings_SettingsPagesTest extends BaseHeadlessTest {

  use FormTrait;

  /**
   * Path of the contribution settings page.
   */
  const CONTRIBUTE_PATH = 'civicrm/admin/setting/preferences/contribute';

  /**
   * Path of the case settings page.
   */
  const CASE_PATH = 'civicrm/admin/setting/case';

  /**
   * The quotations note has its place among the invoicing settings.
   */
  public function testQuotationsNoteIsShownWithTheInvoicingSettings() {
    Civi::settings()->set('quotations_notes', '<p>Valid for 30 days</p>');

    $form = $this->openPage(CRM_Admin_Form_Preferences_Contribute::class, self::CONTRIBUTE_PATH);

    $fields = array_keys($form->getTemplateVariable('settingSections')['invoice']['fields']);
    $this->assertContains('invoice_notes', $fields);
    $this->assertContains('quotations_notes', $fields);
    $this->assertEquals('<p>Valid for 30 days</p>', $form->getDefaultValues()['quotations_notes']);
  }

  /**
   * The quotations note can be changed and emptied.
   */
  public function testQuotationsNoteIsSaved() {
    foreach (['<p>Valid for 30 days</p>', ''] as $note) {
      $this->savePage(CRM_Admin_Form_Preferences_Contribute::class, self::CONTRIBUTE_PATH, [
        'quotations_notes' => $note,
        'invoice_notes' => 'Pay by bank transfer',
      ]);

      $this->assertSame($note, Civi::settings()->get('quotations_notes'));
      $this->assertEquals('Pay by bank transfer', Civi::settings()->get('invoice_notes'));
    }
  }

  /**
   * The case settings page lists the settings of CiviCRM and of CiviCase.
   */
  public function testCaseSettingsPageListsAllSettings() {
    $form = $this->openPage(CRM_Admin_Form_Setting_Case::class, self::CASE_PATH);

    $fields = array_keys($form->getTemplateVariable('settingSections')['default']['fields']);
    $this->assertEquals([
      'civicaseRedactActivityEmail',
      'civicaseAllowMultipleClients',
      'civicaseSingleCaseRolePerType',
      'civicaseNaturalActivityTypeSort',
      'civicaseShowCaseActivities',
      'civicaseAllowCaseLocks',
      'civicaseShowComingSoonCaseSummaryBlock',
      'civicaseAllowLinkedCasesTab',
      'civicaseShowWebformsListSeparately',
      'civicaseWebformsDropdownButtonLabel',
      'showFullContactNameOnActivityFeed',
      'includeActivitiesForInvolvedContact',
      'civicaseLimitRecipientFields',
      'civicaseRestrictCaseEmailContacts',
      'civicaseAllowCaseWebform',
      'civicaseWebformUrl',
    ], array_slice($fields, 0, 16));
  }

  /**
   * The settings of CiviCase are saved with the case settings page.
   */
  public function testCaseSettingsAreSaved() {
    foreach ([TRUE, FALSE] as $isOn) {
      $this->savePage(CRM_Admin_Form_Setting_Case::class, self::CASE_PATH, [
        'civicaseAllowCaseLocks' => $isOn ? '1' : '',
        'civicaseSingleCaseRolePerType' => $isOn ? '1' : '',
        'civicaseAllowCaseWebform' => $isOn ? '1' : '',
        'civicaseWebformUrl' => $isOn ? '/node/233' : '',
      ]);

      $this->assertSame($isOn, (bool) Civi::settings()->get('civicaseAllowCaseLocks'));
      $this->assertSame($isOn, (bool) Civi::settings()->get('civicaseSingleCaseRolePerType'));
      $this->assertSame($isOn, (bool) Civi::settings()->get('civicaseAllowCaseWebform'));
      $this->assertEquals($isOn ? '/node/233' : '', Civi::settings()->get('civicaseWebformUrl'));
    }
  }

  /**
   * Opens a settings page.
   *
   * @param string $formName
   *   Form class.
   * @param string $path
   *   Path of the page.
   *
   * @return \Civi\Test\FormWrapper
   *   The form as it is shown.
   */
  private function openPage(string $formName, string $path): FormWrapper {
    return $this->getTestForm($formName, [], ['q' => $path])->processForm(FormWrapper::BUILT);
  }

  /**
   * Saves a settings page.
   *
   * @param string $formName
   *   Form class.
   * @param string $path
   *   Path of the page.
   * @param array $values
   *   Submitted values.
   */
  private function savePage(string $formName, string $path, array $values): void {
    $this->getTestForm($formName, $values, ['q' => $path])->processForm();
  }

}
