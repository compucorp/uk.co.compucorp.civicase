<?php

use CRM_Civicase_ExtensionUtil as ExtensionUtil;

/**
 * Adds the script of the case settings page.
 *
 * The fields themselves are declared in settings/CiviCase.setting.php, under
 * "settings_pages".
 */
class CRM_Civicase_Hook_PreProcess_AddCaseAdminSettings {

  /**
   * Adds the script that shows or hides certain fields of the page.
   *
   * @param string $formName
   *   Form name.
   * @param CRM_Core_Form $form
   *   Form object class.
   */
  public function run($formName, CRM_Core_Form &$form) {
    if (!$this->shouldRun($formName)) {
      return;
    }

    Civi::resources()->addScriptFile(ExtensionUtil::LONG_NAME, 'js/civicase-settings-form.js');
  }

  /**
   * Determines if the hook will run.
   *
   * @param string $formName
   *   Form class object.
   *
   * @return bool
   *   returns TRUE or FALSE.
   */
  private function shouldRun($formName) {
    return $formName == 'CRM_Admin_Form_Setting_Case';
  }

}
