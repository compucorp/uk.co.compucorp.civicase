<?php

/**
 * Limits case activity links to the cases the user can access.
 *
 * Core has no ACL clause for CaseActivity, as its API4 permissions only let
 * users with the generic case permissions read it. Case category users can
 * read it too (see CRM_Civicase_Event_Listener_CaseCategoryApiAuthorization),
 * so their rows get the case ACL, as core does for CaseContact.
 */
class CRM_Civicase_Hook_SelectWhereClause_RestrictCaseActivityQueryByCaseAccess {

  /**
   * Generic case permissions that already let core users read CaseActivity.
   */
  const CASE_PERMISSIONS = [
    'access all cases and activities',
    'access my cases and activities',
  ];

  /**
   * Adds the case ACL to CaseActivity queries of case category users.
   *
   * @param string|object $entity
   *   Entity name, or the DAO when core gives no name.
   * @param array $clauses
   *   Where clauses.
   * @param int|null $contactId
   *   Contact to build the clause for. Defaults to the logged in contact.
   */
  public function run($entity, array &$clauses, ?int $contactId = NULL): void {
    if ($entity !== 'CaseActivity') {
      return;
    }

    // The contact id is passed so the permission is not rewritten to the
    // case category found in the current URL.
    $contactId = $contactId ?: CRM_Core_Session::getLoggedInContactID();
    if (CRM_Core_Permission::check([self::CASE_PERMISSIONS], $contactId)) {
      return;
    }

    $caseClauses = CRM_Utils_SQL::mergeSubquery('Case');
    if ($caseClauses) {
      $clauses['case_id'] = array_merge((array) ($clauses['case_id'] ?? []), $caseClauses);
    }
  }

}
