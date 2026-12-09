<?php

namespace Drupal\json_field_processor\Form;

use Drupal\Core\Entity\EntityConfirmFormBase;
use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\Url;

/**
 * Class JSONFieldProcessorConfigDeleteForm.
 *
 * Provides a confirm form for deleting the json_field_processor_config entity.
 * This form asks the user to confirm if they really want to delete the
 * json_field_processor_config.
 *
 * @ingroup config_entity_example
 */
class JSONFieldProcessorConfigDeleteForm extends EntityConfirmFormBase {

  /**
   * Gathers a confirmation question.
   *
   * The question is used as a title in our confirm form. For delete confirm
   * forms, this typically takes the form of "Are you sure you want to
   * delete...", including the entity label.
   *
   * @return string
   *   Translated string.
   */
  public function getQuestion() {
    return $this->t(
          'Are you sure you want to delete configuration %label? This will remove the corresponding field from your index.', [
            '%label' => $this->configurationName(),
          ]
      );
  }

  /**
   * Gather the confirmation text.
   *
   * The confirm text is used as the text in the button that confirms the
   * question posed by getQuestion().
   *
   * @return string
   *   Translated string.
   */
  public function getConfirmText() {
    return $this->t('Delete Configuration');
  }

  /**
   * Gets the cancel URL.
   *
   * Provides the URL to go to if the user cancels the action. For entity
   * delete forms, this is typically the route that points at the list
   * controller.
   *
   * @return \Drupal\Core\Url
   *   The URL to go to if the user cancels the deletion.
   */
  public function getCancelUrl() {
    return new Url('entity.json_field_processor_config.list');
  }

  /**
   * The submit handler for the confirm form.
   *
   * For entity delete forms, you use this to delete the entity in
   * $this->entity.
   *
   * @param array $form
   *   An associative array containing the structure of the form.
   * @param \Drupal\Core\Form\FormStateInterface $form_state
   *   An associative array containing the current state of the form.
   */
  public function submitForm(array &$form, FormStateInterface $form_state) {
    // Delete the entity.
    $this->entity->delete();

    // Set a message that the entity was deleted.
    $this->messenger()->addMessage(
          $this->t(
              'Configuration %label was deleted.', [
                '%label' => $this->configurationName(),
              ]
          )
      );

    // Redirect the user to the list controller when complete.
    $form_state->setRedirectUrl($this->getCancelUrl());
  }

  /**
   * Returns the name shown for the configuration: its field name.
   *
   * The label holds the JSON field's machine name, which all configurations
   * of one JSON field share, so it doesn't tell them apart.
   *
   * @return string
   *   The field name, or the ID when it has none.
   */
  protected function configurationName(): string {
    /** @var \Drupal\Core\Config\Entity\ConfigEntityInterface $entity */
    $entity = $this->entity;
    return (string) ($entity->get('field_name') ?: $entity->id());
  }

}
