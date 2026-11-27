<?php

namespace Drupal\layout_builder_block_restrictions\Form;

use Drupal\Core\Config\ConfigFactoryInterface;
use Drupal\Core\Config\TypedConfigManagerInterface;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Form\ConfigFormBase;
use Drupal\Core\Form\FormStateInterface;
use Drupal\layout_builder_block_restrictions\BlockChoices;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Configures role locks without site-specific block or role names.
 */
final class SettingsForm extends ConfigFormBase {

  /**
   * Constructs the settings form.
   */
  public function __construct(
    ConfigFactoryInterface $config_factory,
    TypedConfigManagerInterface $typed_config_manager,
    private readonly BlockChoices $blockChoices,
    private readonly EntityTypeManagerInterface $entityTypeManager,
  ) {
    parent::__construct($config_factory, $typed_config_manager);
  }

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container) {
    return new static($container->get('config.factory'), $container->get('config.typed'), $container->get('layout_builder_block_restrictions.block_choices'), $container->get('entity_type.manager'));
  }

  /**
   * {@inheritdoc}
   */
  public function getFormId() {
    return 'layout_builder_block_restrictions_settings';
  }

  /**
   * {@inheritdoc}
   */
  protected function getEditableConfigNames() {
    return ['layout_builder_block_restrictions.settings'];
  }

  /**
   * Groups Layout Builder choices from the site's configured categories.
   */
  private function targetOptions(): array {
    $options = [];
    $types = $this->entityTypeManager->getStorage('block_content_type')->loadMultiple();
    $allowed_categories = $this->config('layout_builder_block_restrictions.settings')->get('allowed_categories') ?? [];
    $definitions = $this->blockChoices->getDefinitions();
    foreach ($definitions as $id => &$definition) {
      if (str_starts_with($id, 'inline_block:')) {
        $definition['category'] = $this->t('Custom block');
      }
    }
    unset($definition);
    $definitions = BlockChoices::filterCategories($definitions, $allowed_categories);
    foreach ($definitions as $id => $definition) {
      $category = $definition['category'] ?? $this->t('Other blocks');
      if (str_starts_with($id, 'inline_block:')) {
        $bundle = substr($id, strlen('inline_block:'));
        if (isset($types[$bundle])) {
          $options[(string) $category]['block_type:' . $bundle] = $types[$bundle]->label();
        }
        continue;
      }
      $options[(string) $category][$id] = (string) $definition['admin_label'] . ' (' . $id . ')';
    }
    ksort($options);
    foreach ($options as &$group) {
      asort($group);
    }
    return $options;
  }

  /**
   * {@inheritdoc}
   */
  public function buildForm(array $form, FormStateInterface $form_state) {
    $rules = $this->config('layout_builder_block_restrictions.settings')->get('rules') ?? [];
    $roles = [];
    foreach ($this->entityTypeManager->getStorage('user_role')->loadMultiple() as $role) {
      $roles[$role->id()] = $role->label();
    }
    $options = $this->targetOptions();
    $form['explanation'] = ['#markup' => $this->t('Selected roles cannot configure, move, or remove matching blocks, or delete a section containing them. Block type rules cover inline and reusable blocks. A match in any role restricts the account unless it has the bypass permission. Use Remove to discard a rule row, then Save configuration to apply the change. Empty rows are also removed on save. These rules do not hide published content or prevent adding new blocks.')];
    $form['available_blocks'] = ['#markup' => $this->t('Choices combine the blocks offered by Layout Builder across enabled content displays and their configured regions, limited to this site’s configured categories. Availability can differ between pages.')];
    $form['rules'] = [
      '#type' => 'table',
      '#header' => [$this->t('Block'), $this->t('Restricted roles'), $this->t('Operations')],
      '#tree' => TRUE,
    ];
    $count = $form_state->get('rule_count') ?? count($rules) + 1;
    $form_state->set('rule_count', $count);
    $removed = $form_state->get('removed_rules') ?? [];
    for ($i = 0; $i < $count; $i++) {
      if (isset($removed[$i])) {
        continue;
      }
      $form['rules'][$i]['target'] = [
        '#type' => 'select',
        '#title' => $this->t('Block for rule @number', ['@number' => $i + 1]),
        '#title_display' => 'invisible',
        '#options' => $options,
        '#empty_option' => $this->t('- No restriction -'),
        '#default_value' => $rules[$i]['target'] ?? '',
      ];
      $form['rules'][$i]['roles'] = [
        '#type' => 'select',
        '#title' => $this->t('Restricted roles for rule @number', ['@number' => $i + 1]),
        '#title_display' => 'invisible',
        '#multiple' => TRUE,
        '#options' => $roles,
        '#default_value' => $rules[$i]['roles'] ?? [],
        '#size' => min(6, count($roles)),
      ];
      $form['rules'][$i]['remove'] = [
        '#type' => 'submit',
        '#value' => $this->t('Remove'),
        '#name' => 'remove_rule_' . $i,
        '#rule_index' => $i,
        '#attributes' => ['aria-label' => $this->t('Remove rule @number', ['@number' => $i + 1])],
        '#submit' => ['::removeRule'],
        '#limit_validation_errors' => [],
      ];
    }
    $form['add_rule'] = [
      '#type' => 'submit',
      '#value' => $this->t('Add another rule'),
      '#submit' => ['::addRule'],
      '#limit_validation_errors' => [],
    ];
    return parent::buildForm($form, $form_state);
  }

  /**
   * Adds a rule row while preserving unsaved form input.
   */
  public function addRule(array &$form, FormStateInterface $form_state): void {
    $form_state->set('rule_count', ($form_state->get('rule_count') ?? 0) + 1);
    $form_state->setRebuild();
  }

  /**
   * Removes one row without saving configuration or changing other form input.
   */
  public function removeRule(array &$form, FormStateInterface $form_state): void {
    $index = $form_state->getTriggeringElement()['#rule_index'];
    $removed = $form_state->get('removed_rules') ?? [];
    $removed[$index] = TRUE;
    $form_state->set('removed_rules', $removed);
    $input = (array) $form_state->getUserInput();
    unset($input['rules'][$index]);
    $form_state->setUserInput($input);
    $form_state->setRebuild();
  }

  /**
   * {@inheritdoc}
   */
  public function validateForm(array &$form, FormStateInterface $form_state) {
    parent::validateForm($form, $form_state);
    foreach ($form_state->getValue('rules', []) as $index => $rule) {
      if (!empty($rule['target']) && empty($rule['roles'])) {
        $form_state->setErrorByName('rules][' . $index . '][roles', $this->t('Select at least one restricted role, or clear the block selection.'));
      }
    }
  }

  /**
   * {@inheritdoc}
   */
  public function submitForm(array &$form, FormStateInterface $form_state) {
    $rules = [];
    $removed = $form_state->get('removed_rules') ?? [];
    foreach ($form_state->getValue('rules', []) as $index => $rule) {
      if (isset($removed[$index])) {
        continue;
      }
      if (!empty($rule['target']) && !empty($rule['roles'])) {
        $rules[] = ['target' => $rule['target'], 'roles' => array_values($rule['roles'])];
      }
    }
    $this->config('layout_builder_block_restrictions.settings')->set('rules', $rules)->save();
    parent::submitForm($form, $form_state);
  }

}
