<?php

namespace Drupal\layout_builder_block_restrictions\Access;

use Drupal\block_content\BlockContentInterface;
use Drupal\Core\Access\AccessResult;
use Drupal\Core\Access\AccessResultInterface;
use Drupal\Core\Config\ConfigFactoryInterface;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Routing\Access\AccessInterface;
use Drupal\Core\Session\AccountInterface;
use Drupal\layout_builder\SectionStorageInterface;

/**
 * Applies configured role locks to block plugins and custom block entities.
 */
final class BlockPolicy implements AccessInterface {

  /**
   * Constructs the policy.
   */
  public function __construct(
    private readonly ConfigFactoryInterface $configFactory,
    private readonly EntityTypeManagerInterface $entityTypeManager,
  ) {}

  /**
   * Returns whether any target is locked for this account.
   */
  private function matches(array $targets, AccountInterface $account): bool {
    if ($account->hasPermission('bypass layout builder block restrictions')) {
      return FALSE;
    }
    foreach ($this->configFactory->get('layout_builder_block_restrictions.settings')->get('rules') ?? [] as $rule) {
      if (in_array($rule['target'], $targets, TRUE) && array_intersect($account->getRoles(), $rule['roles'])) {
        return TRUE;
      }
    }
    return FALSE;
  }

  /**
   * Checks a plugin ID, including reusable blocks matched by their block type.
   */
  public function isLocked(string $plugin_id, AccountInterface $account): bool {
    $targets = [$plugin_id];
    if (str_starts_with($plugin_id, 'inline_block:')) {
      $targets[] = 'block_type:' . substr($plugin_id, strlen('inline_block:'));
    }
    elseif (str_starts_with($plugin_id, 'block_content:')) {
      $blocks = $this->entityTypeManager->getStorage('block_content')->loadByProperties([
        'uuid' => substr($plugin_id, strlen('block_content:')),
      ]);
      foreach ($blocks as $block) {
        $targets[] = 'block_type:' . $block->bundle();
      }
    }
    return $this->matches($targets, $account);
  }

  /**
   * Restricts direct update and delete operations on matching custom blocks.
   */
  public function entityAccess(BlockContentInterface $block, string $operation, AccountInterface $account): AccessResultInterface {
    $locked = in_array($operation, ['update', 'delete'], TRUE) && $this->matches([
      'block_type:' . $block->bundle(),
      'block_content:' . $block->uuid(),
    ], $account);
    return AccessResult::forbiddenIf($locked)
      ->addCacheContexts(['user.roles', 'user.permissions'])
      ->addCacheableDependency($block)
      ->addCacheableDependency($this->configFactory->get('layout_builder_block_restrictions.settings'));
  }

  /**
   * Checks configure, move, remove, and removal of a containing section.
   */
  public function access(SectionStorageInterface $section_storage, AccountInterface $account, ?int $delta = NULL, ?string $uuid = NULL, ?int $delta_from = NULL, ?string $block_uuid = NULL): AccessResultInterface {
    $delta ??= $delta_from;
    $uuid ??= $block_uuid;
    $locked = FALSE;
    try {
      if ($delta === NULL) {
        $locked = TRUE;
      }
      else {
        $section = $section_storage->getSection($delta);
        $components = $uuid === NULL ? $section->getComponents() : [$section->getComponent($uuid)];
        foreach ($components as $component) {
          if ($this->isLocked($component->getPluginId(), $account)) {
            $locked = TRUE;
            break;
          }
        }
      }
    }
    catch (\OutOfBoundsException | \InvalidArgumentException $exception) {
      $locked = TRUE;
    }
    // Tempstore layouts differ per user and may contain unsaved changes.
    return ($locked ? AccessResult::forbidden() : AccessResult::allowed())
      ->addCacheContexts(['user.roles', 'user.permissions'])
      ->addCacheableDependency($this->configFactory->get('layout_builder_block_restrictions.settings'))
      ->setCacheMaxAge(0);
  }

}
