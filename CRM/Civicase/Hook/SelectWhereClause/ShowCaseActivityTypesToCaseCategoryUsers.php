<?php

use CRM_Civicase_Event_Listener_CaseCategoryApiAuthorization as CaseCategoryApiAuthorization;

/**
 * Shows CiviCase activity types to case category users.
 *
 * Core's Activity ACL only shows the activity types of the CiviCase component
 * (e.g. Open Case, or types added to case types) to users with the generic
 * case permissions. So users with access to other case categories only don't
 * see these activities in Activity queries, e.g. SearchKit reports, while they
 * see them on the case screens.
 *
 * For these users the CiviCase types are shown, but only for activities filed
 * on a case they can access. Core's CiviCase ACL already limits the activities
 * filed on cases to the accessible ones.
 */
class CRM_Civicase_Hook_SelectWhereClause_ShowCaseActivityTypesToCaseCategoryUsers {

  /**
   * Generic case permissions that already show the CiviCase types.
   */
  const CASE_PERMISSIONS = [
    'access all cases and activities',
    'access my cases and activities',
  ];

  /**
   * Shows the CiviCase types in Activity queries of case category users.
   *
   * @param string|object $entity
   *   Entity name, or the DAO when core gives no name.
   * @param array $clauses
   *   Where clauses.
   * @param int|null $contactId
   *   Contact to build the clause for. Defaults to the logged in contact.
   */
  public function run($entity, array &$clauses, ?int $contactId = NULL): void {
    if ($entity !== 'Activity' || empty($clauses['activity_type_id'])) {
      return;
    }

    // The contact id is passed so the permission is not rewritten to the
    // case category found in the current URL.
    $contactId = (int) ($contactId ?: CRM_Core_Session::getLoggedInContactID());
    if (!$contactId || CRM_Core_Permission::check([self::CASE_PERMISSIONS], $contactId)) {
      return;
    }
    if (!CaseCategoryApiAuthorization::hasCaseCategoryAccess($contactId)) {
      return;
    }

    $caseActivityTypeIds = $this->getCaseActivityTypeIds();
    $caseClauses = CRM_Utils_SQL::mergeSubquery('Case');
    if (!$caseActivityTypeIds || !$caseClauses) {
      return;
    }

    $typeIdList = implode(', ', $caseActivityTypeIds);
    if (!$this->addCaseTypesToCoreClause($clauses['activity_type_id'], $typeIdList)) {
      return;
    }

    // Activities of these types must be filed on an accessible case.
    $clauses['id'][] = [
      "NOT IN (SELECT id FROM civicrm_activity WHERE activity_type_id IN ($typeIdList))",
      'IN (SELECT activity_id FROM civicrm_case_activity WHERE case_id ' . implode(' AND case_id ', $caseClauses) . ')',
    ];
  }

  /**
   * Lets core's activity type clause also match the CiviCase types.
   *
   * Core adds one "IN (<ids>)" clause with the permitted types. Clauses added
   * by other extensions are kept as they are.
   *
   * @param array|string $typeClauses
   *   Activity type clauses.
   * @param string $typeIdList
   *   Comma separated CiviCase activity type ids.
   *
   * @return bool
   *   TRUE when core's clause was found and changed.
   */
  private function addCaseTypesToCoreClause(&$typeClauses, string $typeIdList): bool {
    $typeClauses = (array) $typeClauses;
    foreach ($typeClauses as $index => $typeClause) {
      if (is_string($typeClause) && preg_match('/^IN \([\d, ]+\)$/', $typeClause)) {
        $typeClauses[$index] = [$typeClause, "IN ($typeIdList)"];

        return TRUE;
      }
    }

    return FALSE;
  }

  /**
   * Returns the ids of the CiviCase component activity types.
   *
   * @return int[]
   *   Activity type ids.
   */
  private function getCaseActivityTypeIds(): array {
    $componentId = CRM_Core_Component::getComponentID('CiviCase');
    if (!$componentId) {
      return [];
    }

    $typeIds = CRM_Core_DAO::executeQuery(
      'SELECT option_value.value
        FROM civicrm_option_value option_value
        INNER JOIN civicrm_option_group option_group
          ON option_group.id = option_value.option_group_id
          AND option_group.name = %1
        WHERE option_value.component_id = %2',
      [
        1 => ['activity_type', 'String'],
        2 => [$componentId, 'Integer'],
      ]
    )->fetchMap('value', 'value');

    return array_map('intval', array_values($typeIds));
  }

}
