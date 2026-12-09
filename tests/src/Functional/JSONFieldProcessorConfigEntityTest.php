<?php

namespace Drupal\Tests\json_field_processor\Functional;

use Drupal\Core\Url;
use Drupal\field\Entity\FieldConfig;
use Drupal\field\Entity\FieldStorageConfig;
use Drupal\json_field_processor\Entity\JSONFieldProcessorConfig;
use Drupal\node\Entity\NodeType;
use Drupal\Tests\BrowserTestBase;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Tests the pages that manage JSON Field Processor configurations.
 *
 * @group json_field_processor
 */
#[Group('json_field_processor')]
#[RunTestsInSeparateProcesses]
class JSONFieldProcessorConfigEntityTest extends BrowserTestBase {

  /**
   * {@inheritdoc}
   */
  protected $defaultTheme = 'stark';

  /**
   * {@inheritdoc}
   */
  protected static $modules = ['block', 'json_field_processor', 'node'];

  /**
   * The list page.
   */
  const LIST_PATH = '/admin/json-field-processor/json_field_processor_config';

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();
    // The "Add" link on the list page is a local action.
    $this->drupalPlaceBlock('local_actions_block');

    // A node type with a JSON field, the kind of field a configuration reads.
    NodeType::create(['type' => 'islandora_object', 'name' => 'Repository Item'])->save();
    FieldStorageConfig::create([
      'field_name' => 'field_json_data',
      'entity_type' => 'node',
      'type' => 'json',
    ])->save();
    FieldConfig::create([
      'field_name' => 'field_json_data',
      'entity_type' => 'node',
      'bundle' => 'islandora_object',
      'label' => 'JSON data',
    ])->save();
  }

  /**
   * Creates, lists, edits and deletes configurations through the pages.
   */
  public function testManageConfigurations(): void {
    $assert = $this->assertSession();
    $forbidden_paths = [self::LIST_PATH, self::LIST_PATH . '/add'];

    // Anonymous users and users without permission are denied.
    foreach ($forbidden_paths as $path) {
      $this->drupalGet($path);
      $assert->statusCodeEquals(403);
    }
    $this->drupalLogin($this->drupalCreateUser());
    foreach ($forbidden_paths as $path) {
      $this->drupalGet($path);
      $assert->statusCodeEquals(403);
    }

    // Administrators may open them.
    $this->drupalLogin($this->drupalCreateUser(['administer json field processor']));
    foreach ($forbidden_paths as $path) {
      $this->drupalGet($path);
      $assert->statusCodeEquals(200);
    }

    // Create a configuration from the list page.
    $this->drupalGet(self::LIST_PATH);
    $this->clickLink('Add JSON Field Processor Configuration');
    $this->submitForm([
      'field_name' => 'Test Field Name',
      'id' => 'json_field_processor_config_01',
      'json_path' => 'data.test',
      'label' => 'field_json_data',
    ], 'Create JSON Field Processor Configuration');
    $assert->addressEquals(self::LIST_PATH);
    $assert->pageTextContains('Test Field Name');
    $assert->pageTextContains('data.test');
    $assert->pageTextContains('field_json_data');

    // The edit form shows the saved values.
    $this->drupalGet(self::LIST_PATH . '/json_field_processor_config_01/edit');
    $assert->fieldValueEquals('label', 'field_json_data');
    $assert->fieldValueEquals('field_name', 'Test Field Name');
    $assert->fieldValueEquals('json_path', 'data.test');
    $assert->buttonExists('Update Configuration');

    // A second configuration, then the links on the list page.
    $this->drupalGet(self::LIST_PATH . '/add');
    $this->submitForm([
      'field_name' => 'Robby Field Name',
      'id' => 'robby',
      'json_path' => 'data.robby[0]."@attributes".format',
      'label' => 'field_json_data',
    ], 'Create JSON Field Processor Configuration');
    $this->drupalGet(Url::fromRoute('entity.json_field_processor_config.list'));
    $assert->pageTextContains('Robby Field Name');
    $assert->linkByHrefExists(self::LIST_PATH . '/add');
    $assert->linkByHrefExists(self::LIST_PATH . '/robby/edit');
    $assert->linkByHrefExists(self::LIST_PATH . '/robby/delete');

    // The delete page: Cancel goes back to the list; deleting removes it.
    $this->drupalGet(self::LIST_PATH . '/robby/delete');
    // The page names the configuration, not the JSON field it reads.
    $assert->pageTextContains('Are you sure you want to delete configuration Robby Field Name?');
    $cancel = $this->xpath('//a[@id="edit-cancel" and contains(@href, :path)]', [':path' => self::LIST_PATH]);
    $this->assertCount(1, $cancel);
    $this->submitForm([], 'Delete Configuration');
    $assert->pageTextContains('Configuration Robby Field Name was deleted.');
    $this->assertNull(JSONFieldProcessorConfig::load('robby'));
    $this->assertNotNull(JSONFieldProcessorConfig::load('json_field_processor_config_01'));
  }

  /**
   * The form refuses a JSON path or a field that can't work.
   */
  public function testValidation(): void {
    $assert = $this->assertSession();
    $this->drupalLogin($this->drupalCreateUser(['administer json field processor']));
    $cases = [
      'malformed JSON path' => [
        ['json_path' => 'identification.identity[', 'label' => 'field_json_data'],
        'The JSON path is not a valid JMESPath expression',
      ],
      'field that does not exist' => [
        ['json_path' => 'a.b', 'label' => 'field_does_not_exist'],
        'does not exist on the node or media entities',
      ],
      'field that is not a JSON field' => [
        ['json_path' => 'a.b', 'label' => 'title'],
        'is not a JSON field',
      ],
    ];
    foreach ($cases as $case => [$values, $message]) {
      $this->drupalGet(self::LIST_PATH . '/add');
      $this->submitForm($values + ['field_name' => 'Bad', 'id' => 'bad'], 'Create JSON Field Processor Configuration');
      $assert->pageTextContains($message);
      $this->assertNull(JSONFieldProcessorConfig::load('bad'), $case);
    }
  }

  /**
   * The edit and delete permissions open the matching pages only.
   */
  public function testOperationPermissions(): void {
    JSONFieldProcessorConfig::create([
      'id' => 'existing',
      'label' => 'field_json_data',
      'field_name' => 'Existing',
      'json_path' => 'a.b',
    ])->save();
    $edit = self::LIST_PATH . '/existing/edit';
    $delete = self::LIST_PATH . '/existing/delete';
    $expected = [
      'edit json field processor configurations' => [$edit => 200, $delete => 403],
      'delete json field processor configurations' => [$edit => 403, $delete => 200],
    ];
    foreach ($expected as $permission => $paths) {
      $this->drupalLogin($this->drupalCreateUser([$permission]));
      foreach ($paths as $path => $status) {
        $this->drupalGet($path);
        $this->assertSession()->statusCodeEquals($status);
      }
    }
  }

}
