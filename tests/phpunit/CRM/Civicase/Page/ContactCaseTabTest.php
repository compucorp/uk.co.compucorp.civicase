<?php

/**
 * Tests the case type category handling of the contact case tab.
 *
 * @group headless
 */
class CRM_Civicase_Page_ContactCaseTabTest extends BaseHeadlessTest {

  /**
   * Request values saved before each test.
   *
   * @var array
   */
  private $originalRequest;

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();
    $this->originalRequest = [$_GET, $_REQUEST];
  }

  /**
   * {@inheritdoc}
   */
  protected function tearDown(): void {
    [$_GET, $_REQUEST] = $this->originalRequest;
    parent::tearDown();
  }

  /**
   * Test the tab renders for an existing case type category.
   */
  public function testRendersTabForExistingCaseTypeCategory() {
    $casesCategory = CRM_Core_PseudoConstant::getKey('CRM_Case_BAO_CaseType', 'case_type_category', 'Cases');

    $html = $this->renderTab($casesCategory);

    $this->assertNotFalse(strpos($html, 'id="civicaseContactTab-' . $casesCategory . '"'));
  }

  /**
   * Test case type categories that are not existing option values are refused.
   *
   * @dataProvider invalidCaseTypeCategoryProvider
   */
  public function testRefusesInvalidCaseTypeCategory($caseTypeCategory) {
    $this->expectException(CRM_Core_Exception::class);

    $this->renderTab($caseTypeCategory);
  }

  /**
   * Case type categories the tab must refuse.
   *
   * @return array
   *   Test cases, each with the case type category to request.
   */
  public function invalidCaseTypeCategoryProvider() {
    return [
      'HTML markup' => ['"><img src=x onerror=alert(1)>'],
      'script string breakout' => ["');alert(1);//"],
      'unknown category' => ['999999'],
    ];
  }

  /**
   * Test the template escapes the category wherever it prints it.
   */
  public function testTemplateEscapesCaseTypeCategory() {
    $smarty = CRM_Core_Smarty::singleton();
    $smarty->assign('case_type_category', '"><img src=x onerror=alert(1)>\');alert(1);//');

    $html = $smarty->fetch('CRM/Civicase/Page/ContactCaseTab.tpl');

    // The element ID attribute is HTML-escaped.
    $this->assertNotFalse(strpos($html, 'id="civicaseContactTab-&quot;&gt;&lt;img'), $html);

    // No quote in the script is left unescaped to end a string early.
    $this->assertSame(0, preg_match('/(?<!\\\\)[\'"]\\);alert\\(1\\)/', $html), $html);

    // Angular parses the route template string as HTML, so once the
    // JavaScript escapes are undone it must still contain no markup.
    $this->assertSame(1, preg_match("/template: '((?:[^'\\\\]|\\\\.)*)'/", $html, $match), $html);
    $angularTemplate = stripcslashes($match[1]);
    $this->assertFalse(strpos($angularTemplate, '<img'), $angularTemplate);
    $this->assertNotFalse(strpos($angularTemplate, 'case-type-category="&quot;&gt;&lt;img'), $angularTemplate);
  }

  /**
   * Runs the tab page for a case type category and returns its HTML.
   *
   * @param string|int $caseTypeCategory
   *   The case type category to request.
   *
   * @return string
   *   The rendered tab template.
   */
  private function renderTab($caseTypeCategory) {
    $_GET = $_REQUEST = [
      'cid' => 1,
      'case_type_category' => (string) $caseTypeCategory,
    ];

    $page = new CRM_Civicase_Page_ContactCaseTab();
    $page->setEmbedded(TRUE);
    ob_start();
    try {
      $page->run();
    }
    finally {
      ob_end_clean();
    }

    return CRM_Core_Smarty::singleton()->fetch('CRM/Civicase/Page/ContactCaseTab.tpl');
  }

}
