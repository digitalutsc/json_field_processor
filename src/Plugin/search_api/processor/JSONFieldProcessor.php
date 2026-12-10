<?php

namespace Drupal\json_field_processor\Plugin\search_api\processor;

use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Entity\FieldableEntityInterface;
use Drupal\search_api\Datasource\DatasourceInterface;
use Drupal\search_api\Item\ItemInterface;
use Drupal\search_api\Processor\ProcessorPluginBase;
use Drupal\search_api\Processor\ProcessorProperty;
use JmesPath\Env as JmesPath;
use Psr\Log\LoggerInterface;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Indexes values read with a JMESPath expression from a JSON field.
 *
 * Each JSON Field Processor configuration entity adds one property,
 * "json_field_processor_<id>", whose values come from evaluating the
 * configuration's JSON path against the JSON field it names.
 *
 * @SearchApiProcessor(
 *   id = "json_field_processor",
 *   label = @Translation("Json Field Data"),
 *   description = @Translation("Add index for JSON data of a node or media item"),
 *   stages = {
 *     "add_properties" = 0,
 *   },
 *   hidden = false,
 * )
 */
class JSONFieldProcessor extends ProcessorPluginBase {

  /**
   * Prefix of the property names this processor defines.
   */
  const PROPERTY_PREFIX = 'json_field_processor_';

  /**
   * Datasources whose items are processed.
   */
  const DATASOURCES = ['entity:node', 'entity:media'];

  /**
   * The entity type manager.
   *
   * @var \Drupal\Core\Entity\EntityTypeManagerInterface
   */
  protected $entityTypeManager;

  /**
   * The logger.
   *
   * @var \Psr\Log\LoggerInterface
   */
  protected $logger;

  /**
   * Configurations whose JSON path failed, so each is logged only once.
   *
   * @var array<string, bool>
   */
  protected $reported = [];

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container, array $configuration, $plugin_id, $plugin_definition) {
    /** @var static $processor */
    $processor = parent::create($container, $configuration, $plugin_id, $plugin_definition);
    $processor->setEntityTypeManager($container->get('entity_type.manager'));
    $processor->setLogger($container->get('logger.factory')->get('json_field_processor'));
    return $processor;
  }

  /**
   * Sets the entity type manager.
   *
   * @param \Drupal\Core\Entity\EntityTypeManagerInterface $entity_type_manager
   *   The entity type manager.
   *
   * @return $this
   */
  public function setEntityTypeManager(EntityTypeManagerInterface $entity_type_manager) {
    $this->entityTypeManager = $entity_type_manager;
    return $this;
  }

  /**
   * Sets the logger.
   *
   * @param \Psr\Log\LoggerInterface $logger
   *   The logger.
   *
   * @return $this
   */
  public function setLogger(LoggerInterface $logger) {
    $this->logger = $logger;
    return $this;
  }

  /**
   * Returns the JSON Field Processor configurations.
   *
   * They are read on every call (the entity storage caches them), so the
   * processor never depends on getPropertyDefinitions() having run first.
   *
   * @return array<string, array{json_field: string, json_path: string}>
   *   Keyed by configuration ID: the JSON field's machine name (stored as
   *   the configuration's label) and the JSON path.
   */
  protected function getJsonFieldConfigurations(): array {
    $configurations = [];
    $storage = $this->entityTypeManager->getStorage('json_field_processor_config');
    /** @var \Drupal\Core\Config\Entity\ConfigEntityInterface $config */
    foreach ($storage->loadMultiple() as $id => $config) {
      $configurations[$id] = [
        'json_field' => (string) $config->label(),
        'json_path' => (string) $config->get('json_path'),
      ];
    }
    return $configurations;
  }

  /**
   * {@inheritdoc}
   */
  public function getPropertyDefinitions(?DatasourceInterface $datasource = NULL) {
    $properties = [];

    if (!$datasource) {
      foreach ($this->getJsonFieldConfigurations() as $id => $configuration) {
        $definition = [
          'label' => $this->t('Field: @label', ['@label' => $configuration['json_path']]),
          'description' => $this->t('Json Data of Islandora Site to be indexed to Solr'),
          'type' => 'string',
          'processor_id' => $this->getPluginId(),
          'is_list' => TRUE,
        ];
        $properties[self::PROPERTY_PREFIX . $id] = new ProcessorProperty($definition);
      }
    }

    return $properties;
  }

  /**
   * {@inheritdoc}
   */
  public function addFieldValues(ItemInterface $item) {
    if (!in_array($item->getDatasourceId(), self::DATASOURCES, TRUE)) {
      return;
    }
    $entity = $item->getOriginalObject()->getValue();
    if (!$entity instanceof FieldableEntityInterface) {
      return;
    }

    foreach ($this->getJsonFieldConfigurations() as $id => $configuration) {
      $fields = $this->getFieldsHelper()
        ->filterForPropertyPath($item->getFields(), NULL, self::PROPERTY_PREFIX . $id);
      if (!$fields || !$entity->hasField($configuration['json_field'])) {
        continue;
      }
      try {
        $values = $this->extractValues($entity->get($configuration['json_field'])->value, $configuration['json_path']);
      }
      catch (\Exception $e) {
        // A JSON path that can't be evaluated must not stop the indexing of
        // the item (or of the whole batch): skip this field and say why once.
        if (empty($this->reported[$id])) {
          $this->reported[$id] = TRUE;
          $this->logger->warning('JSON Field Processor configuration %id: the JSON path %path could not be evaluated, so its field is left empty: @message', [
            '%id' => $id,
            '%path' => $configuration['json_path'],
            '@message' => $e->getMessage(),
          ]);
        }
        continue;
      }
      foreach ($fields as $field) {
        foreach ($values as $value) {
          $field->addValue($value);
        }
      }
    }
  }

  /**
   * Evaluates a JSON path against a JSON string.
   *
   * @param string|null $json
   *   The JSON text of the field.
   * @param string $json_path
   *   The JMESPath expression.
   *
   * @return string[]
   *   The values to index. A scalar gives one value. A list of scalars gives
   *   one value per element. Anything else (an object, or a list holding
   *   objects or lists) is flattened into one "key: value, ..." string.
   *
   * @throws \Exception
   *   When the JSON path can't be parsed or evaluated.
   */
  protected function extractValues(?string $json, string $json_path): array {
    if ($json === NULL || $json === '') {
      return [];
    }
    $data = json_decode($json, TRUE);
    if ($data === NULL && json_last_error() !== JSON_ERROR_NONE) {
      return [];
    }

    $result = JmesPath::search($json_path, $data);
    if ($result === NULL) {
      return [];
    }
    if (!is_array($result)) {
      return [$this->scalarToString($result)];
    }
    if (array_is_list($result) && !array_filter($result, 'is_array')) {
      return array_values(array_map(
        [$this, 'scalarToString'],
        array_filter($result, fn ($value) => $value !== NULL),
      ));
    }
    return $result ? [$this->flattenJson($result)] : [];
  }

  /**
   * Converts a scalar JSON value to the string that is indexed.
   *
   * @param mixed $value
   *   A string, number or boolean.
   *
   * @return string
   *   The value as a string; booleans become "true" or "false".
   */
  protected function scalarToString($value): string {
    if (is_bool($value)) {
      return $value ? 'true' : 'false';
    }
    return (string) $value;
  }

  /**
   * Flattens a JSON structure into a "key: value, key: value" string.
   *
   * @param array $data
   *   The decoded JSON data to flatten.
   *
   * @return string
   *   The flattened key: value pairs.
   */
  protected function flattenJson(array $data): string {
    $result = [];
    foreach ($data as $key => $value) {
      if (is_array($value)) {
        $result[] = $key . ': [' . $this->flattenJson($value) . ']';
      }
      elseif (is_string($value)) {
        $result[] = $key . ': "' . addslashes($value) . '"';
      }
      elseif ($value === NULL) {
        $result[] = $key . ': null';
      }
      else {
        $result[] = $key . ': ' . $this->scalarToString($value);
      }
    }
    return implode(', ', $result);
  }

}
