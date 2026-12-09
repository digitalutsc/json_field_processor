<?php

namespace Drupal\json_field_processor\Form;

use Drupal\Core\Entity\EntityForm;
use Drupal\Core\Entity\EntityStorageInterface;
use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\Link;
use Drupal\Core\Entity\EntityTypeBundleInfoInterface;
use Drupal\Core\Entity\EntityFieldManagerInterface;
use JmesPath\Parser;
use JmesPath\SyntaxErrorException;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Class JSONFieldProcessorConfigFormBase.
 *
 * Typically, we need to build the same form for both adding a new entity,
 * and editing an existing entity. Instead of duplicating our form code,
 * we create a base class. Drupal never routes to this class directly,
 * but instead through the child classes of JSONFieldProcessorConfigAddForm
 * and JSONFieldProcessorConfigEditForm.
 *
 * @ingroup json_field_processor
 */
class JSONFieldProcessorConfigFormBase extends EntityForm {

  /**
   * Field types of the JSON Field module that hold JSON text.
   */
  const JSON_FIELD_TYPES = ['json', 'json_native', 'json_native_binary'];

  /**
   * An entity query factory for the json_field_processor_config entity type.
   *
   * @var \Drupal\Core\Entity\EntityStorageInterface
   */
  protected $entityStorage;

  /**
   * The bundle info services.
   *
   * @var \Drupal\Core\Entity\EntityTypeBundleInfoInterface
   */
  protected $bundleInfo;

  /**
   * The field manager service.
   *
   * @var \Drupal\Core\Entity\EntityFieldManagerInterface
   */
  protected $fieldManager;

  /**
   * Construct the JSONFieldProcessorConfigFormBase.
   *
   * @param \Drupal\Core\Entity\EntityStorageInterface $entity_storage
   *   An entity query factory for the json_field_processor_config entity type.
   * @param \Drupal\Core\Entity\EntityTypeBundleInfoInterface $bundle_info
   *   The bundle info services.
   * @param \Drupal\Core\Entity\EntityFieldManagerInterface $field_manager
   *   The field manager service.
   */
  public function __construct(
    EntityStorageInterface $entity_storage,
    EntityTypeBundleInfoInterface $bundle_info,
    EntityFieldManagerInterface $field_manager,
  ) {
    $this->entityStorage = $entity_storage;
    $this->bundleInfo = $bundle_info;
    $this->fieldManager = $field_manager;
  }

  /**
   * Factory method for JSONFieldProcessorConfigFormBase.
   *
   * @param \Symfony\Component\DependencyInjection\ContainerInterface $container
   *   The container.
   *
   * @return \Drupal\json_field_processor\Form\JSONFieldProcessorConfigFormBase
   *   The form object.
   */
  public static function create(ContainerInterface $container) {
    $form = new static(
      $container->get('entity_type.manager')->getStorage('json_field_processor_config'),
      $container->get('entity_type.bundle.info'),
      $container->get('entity_field.manager')
    );
    $form->setMessenger($container->get('messenger'));
    return $form;
  }

  /**
   * Overrides Drupal\Core\Entity\EntityFormController::form().
   *
   * Builds the entity add/edit form.
   *
   * @param array $form
   *   An associative array containing the structure of the form.
   * @param \Drupal\Core\Form\FormStateInterface $form_state
   *   An associative array containing the current state of the form.
   *
   * @return array
   *   An associative array containing the json_field_processor_config
   *   add/edit form.
   */
  public function buildForm(array $form, FormStateInterface $form_state) {
    // Get anything we need from the base class.
    $form = parent::buildForm($form, $form_state);

    // Drupal provides the entity to us as a class variable. If this is an
    // existing entity, it will be populated with existing values as class
    // variables. If this is a new entity, it will be a new object with the
    // class of our entity. Drupal knows which class to call from the
    // annotation on our JSONFieldProcessorConfig class.
    /** @var \Drupal\Core\Config\Entity\ConfigEntityInterface $json_field_processor_config */
    $json_field_processor_config = $this->entity;

    // Build the form.
    $form['field_name'] = [
      '#type' => 'textfield',
      '#title' => $this->t('Field Name'),
      '#maxlength' => 255,
      '#default_value' => $json_field_processor_config->get('field_name'),
      '#required' => TRUE,
    ];
    // Ensure the machine name depends on the field name.
    $form['id'] = [
      '#type' => 'machine_name',
      '#title' => $this->t('Machine name'),
      '#maxlength' => 128,
      '#default_value' => $json_field_processor_config->id(),
      '#machine_name' => [
      // Use 'field_name' as the source for the machine name.
        'source' => ['field_name'],
      // Uniqueness check.
        'exists' => [$this, 'exists'],
        'error' => 'The machine-readable name must be unique, and can only contain lowercase letters, numbers, and underscores.',
      ],
      // Disable editing for existing configurations.
      '#disabled' => !$json_field_processor_config->isNew(),
    ];
    $form['json_path'] = [
      '#type' => 'textfield',
      '#title' => $this->t('JSON Path'),
      '#maxlength' => 255,
      '#default_value' => $json_field_processor_config->get('json_path'),
      '#required' => TRUE,
    ];
    $form['label'] = [
      '#type' => 'textfield',
      '#title' => $this->t('Json Field Machine Name'),
      '#maxlength' => 255,
      '#default_value' => $json_field_processor_config->label(),
      '#required' => TRUE,
    ];

    $form['#validate'][] = '::validateForm';
    // Return the form.
    return $form;
  }

  /**
   * Checks for an existing json_field_processor_config.
   *
   * @param string|int $entity_id
   *   The entity ID.
   * @param array $element
   *   The form element.
   * @param \Drupal\Core\Form\FormStateInterface $form_state
   *   The form state.
   *
   * @return bool
   *   TRUE if this format already exists, FALSE otherwise.
   */
  public function exists($entity_id, array $element, FormStateInterface $form_state) {
    // Use the query factory to build a new json_field_processor_config
    // entity query.
    $query = $this->entityStorage->getQuery();

    // Query the entity ID to see if it's in use.
    $result = $query->condition('id', $element['#field_prefix'] . $entity_id)
      ->accessCheck()
      ->execute();

    // We don't need to return the ID, only if it exists or not.
    return (bool) $result;
  }

  /**
   * Overrides Drupal\Core\Entity\EntityFormController::actions().
   *
   * To set the submit button text, we need to override actions().
   *
   * @param array $form
   *   An associative array containing the structure of the form.
   * @param \Drupal\Core\Form\FormStateInterface $form_state
   *   An associative array containing the current state of the form.
   *
   * @return array
   *   An array of supported actions for the current entity form.
   */
  protected function actions(array $form, FormStateInterface $form_state) {
    // Get the basic actions from the base class.
    $actions = parent::actions($form, $form_state);

    // Change the submit button text.
    $actions['submit']['#value'] = $this->t('Save');

    // Return the result.
    return $actions;
  }

  /**
   * {@inheritdoc}
   */
  public function validateForm(array &$form, FormStateInterface $form_state) {
    parent::validateForm($form, $form_state);

    // The JSON path must be a valid JMESPath expression: one that isn't would
    // throw while items are indexed.
    $json_path = (string) $form_state->getValue('json_path');
    if ($json_path !== '') {
      try {
        (new Parser())->parse($json_path);
      }
      catch (SyntaxErrorException $e) {
        $form_state->setErrorByName('json_path', $this->t('The JSON path is not a valid JMESPath expression: @message', [
          '@message' => $e->getMessage(),
        ]));
      }
    }

    // The JSON field must be a JSON field (from the JSON Field module) on a
    // node or media type.
    $entered_name = (string) $form_state->getValue('label');
    $found = FALSE;
    foreach (['node', 'media'] as $entity_type_id) {
      foreach (array_keys($this->bundleInfo->getBundleInfo($entity_type_id)) as $bundle) {
        $definition = $this->fieldManager->getFieldDefinitions($entity_type_id, $bundle)[$entered_name] ?? NULL;
        if ($definition) {
          $found = TRUE;
          if (in_array($definition->getType(), self::JSON_FIELD_TYPES, TRUE)) {
            return;
          }
        }
      }
    }
    if ($found) {
      $form_state->setErrorByName('label', $this->t('The field "%name" is not a JSON field.', ['%name' => $entered_name]));
    }
    else {
      $form_state->setErrorByName('label', $this->t('The field with machine name "%name" does not exist on the node or media entities.', ['%name' => $entered_name]));
    }
  }

  /**
   * Overrides Drupal\Core\Entity\EntityFormController::save().
   *
   * Saves the entity. This is called after submit() has built the entity from
   * the form values. Do not override submit() as save() is the preferred
   * method for entity form controllers.
   *
   * @param array $form
   *   An associative array containing the structure of the form.
   * @param \Drupal\Core\Form\FormStateInterface $form_state
   *   An associative array containing the current state of the form.
   */
  public function save(array $form, FormStateInterface $form_state) {
    // EntityForm provides us with the entity we're working on.
    /** @var \Drupal\Core\Config\Entity\ConfigEntityInterface $json_field_processor_config */
    $json_field_processor_config = $this->getEntity();

    // Drupal already populated the form values in the entity object. Each
    // form field was saved as a public variable in the entity class. PHP
    // allows Drupal to do this even if the method is not defined ahead of
    // time.
    $status = $json_field_processor_config->save();

    // Grab the URL of the new entity. We'll use it in the message.
    $url = $json_field_processor_config->toUrl();

    // Create an edit link.
    $edit_link = Link::fromTextAndUrl($this->t('Edit'), $url)->toString();

    // Name the configuration by its field name: the label holds the JSON
    // field's machine name, which all configurations of one field share.
    $args = [
      '%label' => $json_field_processor_config->get('field_name') ?: $json_field_processor_config->id(),
      'link' => $edit_link,
    ];
    if ($status == SAVED_UPDATED) {
      $this->messenger()->addMessage($this->t('JSON Field Processor Configuration %label has been updated.', ['%label' => $args['%label']]));
      $this->logger('json_field_processor')->notice('JSON Field Processor Configuration %label has been updated.', $args);
    }
    else {
      $this->messenger()->addMessage($this->t('JSON Field Processor Configuration %label has been added.', ['%label' => $args['%label']]));
      $this->logger('json_field_processor')->notice('JSON Field Processor Configuration %label has been added.', $args);
    }

    // Redirect the user back to the listing route after the save operation.
    $form_state->setRedirect('entity.json_field_processor_config.list');

    return $status;
  }

}
