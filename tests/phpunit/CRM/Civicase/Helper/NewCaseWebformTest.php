<?php

use CRM_Civicase_Helper_NewCaseWebform as NewCaseWebform;
use CRM_Civicase_Service_CaseCategorySetting as CaseCategorySetting;

/**
 * Tests CRM_Civicase_Helper_NewCaseWebform.
 *
 * @group headless
 */
class CRM_Civicase_Helper_NewCaseWebformTest extends BaseHeadlessTest {

  /**
   * Test that an unknown webform gives no client instead of a fatal error.
   *
   * The tests run on a CMS without node_load(), like Drupal 8+, so this
   * checks the webform lookup does not call it there.
   */
  public function testGetCaseWebformClientIdReturnsZeroForUnknownWebform() {
    $this->assertEquals(0, NewCaseWebform::getCaseWebformClientId('unknown_webform'));
  }

  /**
   * Test that a URL without a webform id gives no client.
   *
   * @dataProvider urlsWithoutWebformIdProvider
   */
  public function testGetClientIdFromWebformUrlReturnsNullWithoutWebformId($url) {
    $this->assertNull(NewCaseWebform::getClientIdFromWebformUrl($url));
  }

  /**
   * Test that webform URLs with a query string or a trailing slash work.
   *
   * @dataProvider webformUrlsProvider
   */
  public function testGetClientIdFromWebformUrlReturnsZeroForUnknownWebform($url) {
    $this->assertEquals(0, NewCaseWebform::getClientIdFromWebformUrl($url));
  }

  /**
   * Test that the default client parameter is used for an unknown webform.
   */
  public function testAddWebformDataToOptionsFallsBackToDefaultClient() {
    $caseCategorySetting = new CaseCategorySetting();
    foreach ($caseCategorySetting->getCaseWebformSetting('Cases') as $settingName => $setting) {
      Civi::settings()->set($settingName, $setting['is_webform_url'] ? '/form/unknown_webform' : TRUE);
    }

    $options = [];
    NewCaseWebform::addWebformDataToOptions($options, $caseCategorySetting);

    $this->assertEquals('/form/unknown_webform', $options['caseCategoryWebformSettings']['cases']['newCaseWebformUrl']);
    $this->assertEquals('cid', $options['caseCategoryWebformSettings']['cases']['newCaseWebformClient']);
  }

  /**
   * Provides URLs that have no webform id.
   *
   * @return array
   *   URLs.
   */
  public function urlsWithoutWebformIdProvider() {
    return [
      [''],
      ['/'],
      ['?cid=1'],
    ];
  }

  /**
   * Provides webform URLs.
   *
   * @return array
   *   URLs.
   */
  public function webformUrlsProvider() {
    return [
      ['/form/unknown_webform'],
      ['/form/unknown_webform/'],
      ['/form/unknown_webform?cid2=5'],
      ['https://example.org/form/unknown_webform#top'],
      ['/node/999999'],
    ];
  }

}
