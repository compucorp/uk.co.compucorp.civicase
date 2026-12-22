<?php

use CRM_Case_BAO_CaseType as CaseType;
use CRM_Civicase_Hook_Helper_CaseTypeCategory as CaseTypeCategoryHelper;
use CRM_Civicase_Service_CaseCategorySetting as CaseCategorySetting;

/**
 * Webform helper class.
 */
class CRM_Civicase_Helper_NewCaseWebform {

  /**
   * Adds new case webform URL and client data to the options array.
   *
   * @param array $options
   *   Options array.
   * @param CRM_Civicase_Service_CaseCategorySetting $caseCategorySetting
   *   CaseCategorySetting service.
   */
  public static function addWebformDataToOptions(array &$options, CaseCategorySetting $caseCategorySetting) {
    $caseTypeCategories = CaseType::buildOptions('case_type_category', 'validate');
    $options['caseCategoryWebformSettings'] = [];
    foreach ($caseTypeCategories as $caseTypeCategoryName) {
      $caseTypeCategoryNameLowerCase = strtolower($caseTypeCategoryName);
      $newCaseWebformUrl = CaseTypeCategoryHelper::getNewCaseCategoryWebformUrl($caseTypeCategoryName, $caseCategorySetting);
      $options['caseCategoryWebformSettings'][$caseTypeCategoryNameLowerCase]['newCaseWebformClient'] = 'cid';
      $options['caseCategoryWebformSettings'][$caseTypeCategoryNameLowerCase]['newCaseWebformUrl'] = $newCaseWebformUrl;
      if ($newCaseWebformUrl) {
        $clientId = self::getClientIdFromWebformUrl($newCaseWebformUrl);
        if ($clientId) {
          $options['caseCategoryWebformSettings'][$caseTypeCategoryNameLowerCase]['newCaseWebformClient'] = 'cid' . $clientId;
        }
      }
    }
  }

  /**
   * Gets the case client id from webform URL.
   *
   * @param string $webformUrl
   *   Webform URL.
   *
   * @return int|null
   *   client ID.
   */
  public static function getClientIdFromWebformUrl($webformUrl) {
    $urlPath = trim((string) parse_url((string) $webformUrl, PHP_URL_PATH), '/');
    if (CRM_Core_Config::singleton()->userFramework === 'Drupal8') {
      $urlPath = self::getDrupal8WebformPath($urlPath);
    }
    $path = explode('/', $urlPath);
    $webformId = array_pop($path);

    if (!$webformId) {
      return NULL;
    }

    return self::getCaseWebformClientId($webformId);
  }

  /**
   * Returns the internal path of a Drupal 8+ webform page URL path.
   *
   * Webform pages are served under a path alias, which by default is
   * /form/<machine-name> with underscores turned into hyphens, so the last
   * part of the alias is not the webform id. The internal path is
   * /webform/<machine_name>.
   *
   * @param string $urlPath
   *   URL path, without leading or trailing slashes.
   *
   * @return string
   *   Internal path without leading or trailing slashes, or the given path
   *   when it is not an alias.
   */
  private static function getDrupal8WebformPath($urlPath) {
    if ($urlPath === '' || !class_exists('\Drupal') || !\Drupal::hasContainer()
      || !\Drupal::hasService('path_alias.manager')) {
      return $urlPath;
    }

    $internalPath = \Drupal::service('path_alias.manager')->getPathByAlias('/' . $urlPath);

    return trim($internalPath, '/');
  }

  /**
   * Returns the contact id of the client for given webform id.
   *
   * When the webform cannot be found, or it has no CiviCRM case client, 0 is
   * returned so callers fall back to the default "cid" parameter.
   *
   * @param int|string $webform_id
   *   Webform id.
   *
   * @return int
   *   Contact id.
   */
  public static function getCaseWebformClientId($webform_id) {
    $data = self::getWebformCivicrmData($webform_id);
    $client = 0;

    if (isset($data['case'][1]['case'][1]['client_id'])) {
      $clients = (array) $data['case'][1]['case'][1]['client_id'];
      $client = reset($clients);
    }

    return $client;
  }

  /**
   * Returns the webform_civicrm data of a webform on the current CMS.
   *
   * On Drupal 7 and Backdrop the webform is a node and its id is the node id.
   * On Drupal 8 and later it is a Webform config entity and its id is the
   * machine name (/form/<machine_name>). Other CMSs have no Drupal webforms.
   *
   * @param int|string $webformId
   *   Webform id.
   *
   * @return array
   *   Webform CiviCRM data, or an empty array if there is none.
   */
  private static function getWebformCivicrmData($webformId) {
    switch (CRM_Core_Config::singleton()->userFramework) {
      case 'Drupal':
      case 'Backdrop':
        return self::getNodeWebformCivicrmData($webformId);

      case 'Drupal8':
        return self::getWebformEntityCivicrmData($webformId);

      default:
        return [];
    }
  }

  /**
   * Returns the webform_civicrm data of a Drupal 7 or Backdrop webform node.
   *
   * @param int $nodeId
   *   Webform node id.
   *
   * @return array
   *   Webform CiviCRM data.
   */
  private static function getNodeWebformCivicrmData($nodeId) {
    if (!function_exists('node_load')) {
      return [];
    }

    $node = node_load($nodeId);
    if (!$node) {
      return [];
    }

    return $node->webform_civicrm['data'] ?? [];
  }

  /**
   * Returns the webform_civicrm data of a Drupal 8+ Webform entity.
   *
   * @param string $webformId
   *   Webform machine name.
   *
   * @return array
   *   Webform CiviCRM data.
   */
  private static function getWebformEntityCivicrmData($webformId) {
    if (!class_exists('\Drupal') || !\Drupal::hasContainer()
      || !\Drupal::moduleHandler()->moduleExists('webform')) {
      return [];
    }

    try {
      $webform = \Drupal::entityTypeManager()->getStorage('webform')->load($webformId);
      if (!$webform) {
        return [];
      }

      foreach ($webform->getHandlers('webform_civicrm') as $handler) {
        if (!$handler->isEnabled()) {
          continue;
        }

        $data = $handler->getConfiguration()['settings']['data'] ?? [];

        return is_array($data) ? $data : [];
      }
    }
    catch (\Throwable $e) {
      Civi::log()->warning('Could not read the CiviCRM settings of webform {id}: {message}', [
        'id' => $webformId,
        'message' => $e->getMessage(),
      ]);
    }

    return [];
  }

}
