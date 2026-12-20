<?php

use Civi\API\Event\AuthorizeEvent;
use Civi\Api4\Generic\AbstractAction;
use Civi\Api4\Query\Api4SelectQuery;
use CRM_Case_BAO_CaseType as CaseType;
use CRM_Civicase_Service_CaseCategoryPermission as CaseCategoryPermission;

/**
 * Lets case category users read cases through API4.
 *
 * Core only accepts the generic "Cases" permissions for API4 Case reads, and
 * hook_civicrm_alterAPIPermissions only runs for API3. So users with access to
 * other case categories only can't use SearchKit displays on cases.
 *
 * Only "get" queries on Case, CaseContact and CaseActivity are allowed. The
 * rows are then limited by the case category ACL clauses, see
 * CRM_Civicase_Hook_SelectWhereClause_RestrictCaseQueryByCaseCategoryPermissions
 * and RestrictCaseActivityQueryByCaseAccess in the same folder.
 *
 * Activity queries may also join to their cases, e.g. a SearchKit report of
 * activities with the case they are filed on.
 */
class CRM_Civicase_Event_Listener_CaseCategoryApiAuthorization {

  /**
   * API4 entities whose rows are limited by the case ACL clause.
   */
  const ENTITIES = ['Case', 'CaseContact', 'CaseActivity'];

  /**
   * Entities whose join access check an Activity query may pass.
   */
  const ACTIVITY_JOIN_ENTITIES = ['Case', 'CaseActivity'];

  /**
   * Case permissions that give API4 access to a case category.
   */
  const CASE_PERMISSIONS = [
    'access all cases and activities',
    'access my cases and activities',
  ];

  /**
   * Query parameters a join access check never has.
   */
  const QUERY_PARAMS = [
    'select',
    'where',
    'join',
    'groupBy',
    'having',
    'orderBy',
  ];

  /**
   * Authorizes API4 case reads for users with a case category permission.
   *
   * Runs after core's API4 permission check, so only the requests core
   * refused are checked.
   *
   * @param \Civi\API\Event\AuthorizeEvent $event
   *   API authorization event.
   */
  public static function onAuthorize(AuthorizeEvent $event): void {
    $apiRequest = $event->getApiRequest();
    if ($event->isAuthorized()) {
      return;
    }
    if (!self::isCaseQuery($apiRequest) && !self::isActivityCaseJoinCheck($apiRequest)) {
      return;
    }

    $contactId = (int) CRM_Core_Session::getLoggedInContactID();
    if ($contactId && self::hasCaseCategoryAccess($contactId)) {
      $event->authorize();
      $event->stopPropagation();
    }
  }

  /**
   * Whether the request is a permission checked API4 case query.
   *
   * Core checks join access with a bare "get" request (GetActions through
   * Kernel::runAuthorize), so a request without query parameters is refused.
   *
   * @param array|\Civi\Api4\Generic\AbstractAction $apiRequest
   *   API request.
   *
   * @return bool
   *   TRUE for API4 "get" queries on the case entities.
   */
  private static function isCaseQuery($apiRequest): bool {
    if (!self::isPermissionCheckedGet($apiRequest, self::ENTITIES)) {
      return FALSE;
    }

    $params = $apiRequest->getParams();
    foreach ((array) ($params['join'] ?? []) as $join) {
      if (!self::keepsCaseAcl(array_values((array) $join))) {
        return FALSE;
      }
    }

    foreach (self::QUERY_PARAMS as $param) {
      if (!empty($params[$param])) {
        return TRUE;
      }
    }

    return FALSE;
  }

  /**
   * Whether the request is a permission checked API4 "get" on the entities.
   *
   * @param array|\Civi\Api4\Generic\AbstractAction $apiRequest
   *   API request.
   * @param string[] $entities
   *   API4 entity names.
   *
   * @return bool
   *   TRUE for a permission checked "get" on one of the entities.
   */
  private static function isPermissionCheckedGet($apiRequest, array $entities): bool {
    return $apiRequest instanceof AbstractAction
      && $apiRequest->getCheckPermissions()
      && $apiRequest->getActionName() === 'get'
      && in_array($apiRequest->getEntityName(), $entities, TRUE);
  }

  /**
   * Whether the request is the join access check of an Activity query.
   *
   * Api4SelectQuery::checkEntityAccess() checks each joined entity with a bare
   * "get" request that says nothing about the query, so the query is read from
   * the call stack. Only Activity queries pass: core's civi_case extension
   * limits their rows to activities of cases the user can access, and the
   * joined cases get the case ACL clause.
   *
   * @param array|\Civi\Api4\Generic\AbstractAction $apiRequest
   *   API request.
   *
   * @return bool
   *   TRUE when an Activity query checks its join to Case or CaseActivity.
   */
  private static function isActivityCaseJoinCheck($apiRequest): bool {
    if (!self::isPermissionCheckedGet($apiRequest, self::ACTIVITY_JOIN_ENTITIES)) {
      return FALSE;
    }

    $params = $apiRequest->getParams();
    foreach (self::QUERY_PARAMS as $param) {
      if (!empty($params[$param])) {
        return FALSE;
      }
    }

    $query = self::getQueryCheckingEntityAccess();
    if (!$query || $query->getEntity() !== 'Activity' || !$query->getCheckPermissions()) {
      return FALSE;
    }

    foreach ((array) $query->getJoin() as $join) {
      $join = array_values((array) $join);
      if (!self::isActivityCaseJoin($join) && !self::keepsCaseAcl($join)) {
        return FALSE;
      }
    }

    return TRUE;
  }

  /**
   * Returns the query whose checkEntityAccess() made the current request.
   *
   * @return \Civi\Api4\Query\Api4SelectQuery|null
   *   The query, or NULL when the request did not come from a join check.
   */
  private static function getQueryCheckingEntityAccess(): ?Api4SelectQuery {
    $frames = debug_backtrace(DEBUG_BACKTRACE_PROVIDE_OBJECT | DEBUG_BACKTRACE_IGNORE_ARGS);
    foreach ($frames as $frame) {
      $object = $frame['object'] ?? NULL;
      if ($object instanceof Api4SelectQuery) {
        return $frame['function'] === 'checkEntityAccess' ? $object : NULL;
      }
    }

    return NULL;
  }

  /**
   * Whether an explicit join links an activity to its cases.
   *
   * This is the join SearchKit builds for "Activity Case": Case through the
   * CaseActivity bridge, linked to the activity id, which core also uses when
   * the join gives no link. Core dedupes the case ACL of this join with the
   * activity's own ACL clause, which keeps the rows to activities with an
   * accessible case.
   *
   * A link to any other bare activity field is refused, as core would drop
   * the case ACL for it too. Other conditions only filter the joined rows.
   *
   * @param array $join
   *   API4 explicit join, read by position as core does.
   *
   * @return bool
   *   TRUE for a Case join through CaseActivity linked to the activity id.
   */
  private static function isActivityCaseJoin(array $join): bool {
    $target = is_string($join[0] ?? NULL) ? $join[0] : '';
    [$entity, $alias] = array_pad(explode(' AS ', $target), 2, NULL);
    if ($entity !== 'Case' || ($join[2] ?? NULL) !== 'CaseActivity') {
      return FALSE;
    }

    $activityLink = ($alias ?: 'case') . '.activity_id';
    foreach (array_slice($join, 3) as $condition) {
      $condition = array_pad(array_values((array) $condition), 3, NULL);
      [$sideA, $operator, $sideB] = $condition;
      $pairs = [[$sideA, $sideB], [$sideB, $sideA]];
      foreach ($pairs as [$joinSide, $otherSide]) {
        if ($operator !== '=' || $joinSide !== $activityLink || !is_string($otherSide)) {
          continue;
        }
        if ($otherSide !== 'id' && preg_match('/^[_a-z0-9]+$/i', $otherSide)) {
          return FALSE;
        }
      }
    }

    return TRUE;
  }

  /**
   * Whether an explicit join keeps the ACL of a joined case entity.
   *
   * Core skips the joined ACL when an explicit join links to a bare main
   * entity field (Api4SelectQuery.php:343-345 and the test at :546). So an
   * explicit case join must use a bridge linked to a non-bare expression.
   *
   * @param array $join
   *   API4 explicit join, read by position as core does.
   *
   * @return bool
   *   FALSE for a join to Case or CaseContact that could skip the case ACL.
   */
  private static function keepsCaseAcl(array $join): bool {
    $target = is_string($join[0] ?? NULL) ? $join[0] : '';
    [$entity, $alias] = array_pad(explode(' AS ', $target), 2, NULL);
    if (!in_array($entity, self::ENTITIES, TRUE)) {
      return TRUE;
    }

    $bridge = $join[2] ?? NULL;
    if (empty($bridge) || !is_string($bridge) || !CRM_Utils_Rule::alphanumeric($bridge)) {
      return FALSE;
    }

    $aliasPrefix = ($alias ?: strtolower($entity)) . '.';
    $isLinked = FALSE;
    foreach (array_slice($join, 3) as $condition) {
      $condition = array_pad(array_values((array) $condition), 3, NULL);
      [$sideA, $operator, $sideB] = $condition;
      if ($operator !== '=' || !is_string($sideA) || !is_string($sideB)) {
        continue;
      }
      $pairs = [[$sideA, $sideB], [$sideB, $sideA]];
      foreach ($pairs as [$joinSide, $otherSide]) {
        if (strpos($joinSide, $aliasPrefix) !== 0) {
          continue;
        }
        if (preg_match('/^[_a-z0-9]+$/i', $otherSide)) {
          return FALSE;
        }
        $isLinked = TRUE;
      }
    }

    return $isLinked;
  }

  /**
   * Whether the contact has a case permission in any case category.
   *
   * Cached per contact. The contact id is passed so the permission is not
   * rewritten to the category found in the current URL.
   *
   * @param int $contactId
   *   Contact id.
   *
   * @return bool
   *   TRUE when the contact can access at least one case category.
   */
  private static function hasCaseCategoryAccess(int $contactId): bool {
    if (isset(Civi::$statics[__CLASS__][$contactId])) {
      return Civi::$statics[__CLASS__][$contactId];
    }

    $hasAccess = FALSE;
    $caseTypeCategories = CaseType::buildOptions('case_type_category', 'validate');
    $caseCategoryPermission = new CaseCategoryPermission();
    foreach ($caseTypeCategories ?: [] as $categoryName) {
      foreach (self::CASE_PERMISSIONS as $permission) {
        $categoryPermission = $caseCategoryPermission->replaceWords($permission, $categoryName);
        if (CRM_Core_Permission::check($categoryPermission, $contactId)) {
          $hasAccess = TRUE;
          break 2;
        }
      }
    }

    Civi::$statics[__CLASS__][$contactId] = $hasAccess;

    return $hasAccess;
  }

}
