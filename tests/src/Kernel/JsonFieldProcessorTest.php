<?php

namespace Drupal\Tests\json_field_processor\Kernel;

use Drupal\Core\Logger\RfcLoggerTrait;
use Drupal\Core\Session\AnonymousUserSession;
use Drupal\field\Entity\FieldConfig;
use Drupal\field\Entity\FieldStorageConfig;
use Drupal\json_field_processor\Entity\JSONFieldProcessorConfig;
use Drupal\KernelTests\KernelTestBase;
use Drupal\node\Entity\Node;
use Drupal\node\Entity\NodeType;
use Drupal\search_api\Entity\Index;
use Drupal\search_api\Entity\Server;
use Drupal\search_api\IndexInterface;
use Drupal\search_api\Item\Field;
use Drupal\search_api\Utility\Utility;
use Drupal\Tests\SchemaCheckTestTrait;
use Drupal\Tests\user\Traits\UserCreationTrait;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use Psr\Log\LoggerInterface;

/**
 * Tests indexing JSON data with the JSON Field Processor.
 *
 * Covers the Search API processor (values read from a JSON field with a
 * JMESPath expression), the configuration entity (schema, deletion) and its
 * access handler.
 *
 * @group json_field_processor
 */
#[Group('json_field_processor')]
#[RunTestsInSeparateProcesses]
class JsonFieldProcessorTest extends KernelTestBase implements LoggerInterface {

  use RfcLoggerTrait;
  use SchemaCheckTestTrait;
  use UserCreationTrait;

  /**
   * {@inheritdoc}
   */
  protected static $modules = [
    'system',
    'user',
    'node',
    'field',
    'text',
    'filter',
    'serialization',
    'json_field',
    'search_api',
    'search_api_db',
    'search_api_solr',
    'json_field_processor',
  ];

  /**
   * The JSON paths of the configurations, keyed by configuration ID.
   */
  const PATHS = [
    'scalar' => 'fileinfo.md5checksum',
    'number' => 'fileinfo.size',
    'flag' => 'fileinfo.valid',
    'list' => 'metadata.image.imageWidth',
    'object' => 'identification.identity',
    'missing' => 'fileinfo.doesNotExist',
  ];

  /**
   * The search index.
   *
   * @var \Drupal\search_api\IndexInterface
   */
  protected IndexInterface $index;

  /**
   * Messages logged on the json_field_processor channel.
   *
   * @var string[]
   */
  protected array $logged = [];

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();

    $this->installEntitySchema('user');
    $this->installEntitySchema('node');
    $this->installEntitySchema('search_api_task');
    $this->installSchema('node', ['node_access']);
    $this->installSchema('search_api', ['search_api_item']);
    $this->installConfig(['system', 'field', 'node', 'filter', 'search_api']);
    $this->container->get('logger.factory')->addLogger($this);

    NodeType::create(['type' => 'islandora_object', 'name' => 'Repository Item'])->save();
    FieldStorageConfig::create([
      'field_name' => 'field_fits',
      'entity_type' => 'node',
      'type' => 'json',
    ])->save();
    FieldConfig::create([
      'field_name' => 'field_fits',
      'entity_type' => 'node',
      'bundle' => 'islandora_object',
      'label' => 'FITS',
    ])->save();

    foreach (self::PATHS as $id => $path) {
      $this->createConfig($id, $path);
    }

    $server = Server::create([
      'id' => 'server',
      'name' => 'Server',
      'status' => TRUE,
      'backend' => 'search_api_db',
      'backend_config' => ['min_chars' => 1, 'database' => 'default:default'],
    ]);
    $server->save();
    $this->index = Index::create([
      'id' => 'index',
      'name' => 'Index',
      'status' => TRUE,
      'server' => 'server',
      'datasource_settings' => ['entity:node' => []],
      'tracker_settings' => ['default' => []],
      'processor_settings' => ['json_field_processor' => []],
      'options' => ['index_directly' => FALSE],
    ]);
    foreach (array_keys(self::PATHS) as $id) {
      $this->addIndexField($id);
    }
    $this->index->save();
  }

  /**
   * Creates a configuration entity reading the field_fits JSON field.
   */
  protected function createConfig(string $id, string $path): JSONFieldProcessorConfig {
    $config = JSONFieldProcessorConfig::create([
      'id' => $id,
      'label' => 'field_fits',
      'field_name' => ucfirst($id),
      'json_path' => $path,
    ]);
    $config->save();
    return $config;
  }

  /**
   * Adds the property of a configuration to the index as a string field.
   */
  protected function addIndexField(string $id): void {
    $field = new Field($this->index, 'json_field_processor_' . $id);
    $field->setType('string');
    $field->setPropertyPath('json_field_processor_' . $id);
    $field->setLabel(ucfirst($id));
    $this->index->addField($field);
  }

  /**
   * Creates a repository item with the given FITS JSON text.
   */
  protected function createNode(?string $json): Node {
    $node = Node::create([
      'type' => 'islandora_object',
      'title' => 'Item',
      'field_fits' => $json,
    ]);
    $node->save();
    return $node;
  }

  /**
   * Returns the processor's values of an item, as Search API extracts them.
   *
   * @return array<string, array>
   *   The values of each json_field_processor_* field, keyed by config ID.
   */
  protected function extract(Node $node, ?IndexInterface $index = NULL): array {
    $index = $index ?? $this->index;
    $item = $this->container->get('search_api.fields_helper')->createItemFromObject(
      $index,
      $node->getTypedData(),
      Utility::createCombinedId('entity:node', $node->id() . ':en'),
    );
    $values = [];
    foreach ($item->getFields() as $field_id => $field) {
      if (str_starts_with($field_id, 'json_field_processor_')) {
        $values[substr($field_id, strlen('json_field_processor_'))] = $field->getValues();
      }
    }
    return $values;
  }

  /**
   * A FITS-like JSON document.
   */
  protected function fitsJson(): string {
    return json_encode([
      'fileinfo' => ['md5checksum' => 'c0ec9481', 'size' => 15348361, 'valid' => TRUE],
      'metadata' => ['image' => ['imageWidth' => ['2639', '6000']]],
      'identification' => [
        'identity' => ['@attributes' => ['format' => 'JPEG 2000 JP2', 'mimetype' => 'image/jp2']],
      ],
    ]);
  }

  /**
   * Scalars, lists and objects are indexed and can be searched.
   */
  public function testValuesFromJson(): void {
    $node = $this->createNode($this->fitsJson());

    $values = $this->extract($node);
    $this->assertSame(['c0ec9481'], $values['scalar']);
    $this->assertSame(['15348361'], $values['number']);
    $this->assertSame(['true'], $values['flag']);
    // A list of scalars gives one value per element, not one
    // '0: "2639", 1: "6000"' string.
    $this->assertSame(['2639', '6000'], $values['list']);
    // An object is flattened into one "key: value" string.
    $this->assertSame(['@attributes: [format: "JPEG 2000 JP2", mimetype: "image/jp2"]'], $values['object']);
    $this->assertSame([], $values['missing']);

    // End to end: index the item and search the indexed values.
    $this->assertSame(1, $this->index->indexItems());
    foreach (['scalar' => 'c0ec9481', 'list' => '6000', 'number' => '15348361'] as $id => $value) {
      $results = $this->index->query()
        ->addCondition('json_field_processor_' . $id, $value)
        ->execute();
      $this->assertEquals(1, $results->getResultCount(), "Search on $id");
    }
  }

  /**
   * The processor reads its configurations itself.
   *
   * Before, addFieldValues() used configurations that only
   * getPropertyDefinitions() loaded, so a processor instance on which that
   * hadn't run indexed nothing.
   */
  public function testFreshProcessorInstance(): void {
    $node = $this->createNode($this->fitsJson());
    $index = Index::load('index');
    /** @var \Drupal\search_api\Processor\ProcessorInterface $processor */
    $processor = $this->container->get('plugin.manager.search_api.processor')
      ->createInstance('json_field_processor', ['#index' => $index]);
    $item = $this->container->get('search_api.fields_helper')->createItemFromObject(
      $index,
      $node->getTypedData(),
      Utility::createCombinedId('entity:node', $node->id() . ':en'),
    );
    $item->setFields($index->getFields());
    $processor->addFieldValues($item);
    $this->assertSame(['c0ec9481'], $item->getField('json_field_processor_scalar')->getValues());
  }

  /**
   * A JSON path that can't be parsed doesn't stop indexing.
   */
  public function testMalformedPath(): void {
    $this->createConfig('broken', 'identification.identity[');
    $this->addIndexField('broken');
    $this->index->save();
    $node = $this->createNode($this->fitsJson());

    $values = $this->extract($node, Index::load('index'));
    $this->assertSame([], $values['broken']);
    $this->assertSame(['c0ec9481'], $values['scalar']);

    $index = Index::load('index');
    $this->assertSame(1, $index->indexItems());

    $warnings = array_filter($this->logged, fn ($message) => str_contains($message, 'broken'));
    $this->assertNotEmpty($warnings, 'The broken JSON path is logged.');
  }

  /**
   * Items without JSON, or with text that isn't JSON, get no values.
   */
  public function testEmptyAndInvalidJson(): void {
    foreach ([NULL, '', 'not json', 'null', '[]', '{}'] as $json) {
      $values = $this->extract($this->createNode($json));
      foreach ($values as $id => $field_values) {
        $this->assertSame([], $field_values, sprintf('%s for %s', $id, var_export($json, TRUE)));
      }
    }
  }

  /**
   * Deleting a configuration removes its field from the index.
   */
  public function testDeleteRemovesIndexField(): void {
    $this->assertArrayHasKey('json_field_processor_scalar', Index::load('index')->getFields());
    JSONFieldProcessorConfig::load('scalar')->delete();
    $this->assertArrayNotHasKey('json_field_processor_scalar', Index::load('index')->getFields());
    $this->assertArrayHasKey('json_field_processor_list', Index::load('index')->getFields());
  }

  /**
   * The configuration entities match their schema.
   */
  public function testConfigSchema(): void {
    $name = 'json_field_processor.json_field_processor_config.scalar';
    $typed_config = $this->container->get('config.typed');
    $this->assertTrue($typed_config->hasConfigSchema($name));
    $this->assertConfigSchema($typed_config, $name, $this->config($name)->get());
  }

  /**
   * Each permission grants the operation it is named after.
   */
  public function testAccess(): void {
    // User 1 has every permission, so create it first.
    $this->createUser();
    $config = JSONFieldProcessorConfig::load('scalar');
    $handler = $this->container->get('entity_type.manager')->getAccessControlHandler('json_field_processor_config');
    // Operations: view, update, delete, create.
    $expected = [
      'administer json field processor' => [TRUE, TRUE, TRUE, TRUE],
      'view json field processor configurations' => [TRUE, FALSE, FALSE, FALSE],
      'edit json field processor configurations' => [FALSE, TRUE, FALSE, FALSE],
      'delete json field processor configurations' => [FALSE, FALSE, TRUE, FALSE],
    ];
    foreach ($expected as $permission => $allowed_operations) {
      $account = $this->createUser([$permission]);
      $handler->resetCache();
      $operations = array_combine(['view', 'update', 'delete', 'create'], $allowed_operations);
      foreach ($operations as $operation => $allowed) {
        $result = $operation === 'create'
          ? $handler->createAccess(NULL, $account)
          : $config->access($operation, $account);
        $this->assertSame($allowed, $result, "$permission: $operation");
      }
    }
    $this->assertFalse($config->access('update', new AnonymousUserSession()));
  }

  /**
   * {@inheritdoc}
   */
  public function log($level, string|\Stringable $message, array $context = []): void {
    if (($context['channel'] ?? '') === 'json_field_processor') {
      $this->logged[] = strtr((string) $message, array_map('strval', array_filter($context, 'is_scalar')));
    }
  }

}
