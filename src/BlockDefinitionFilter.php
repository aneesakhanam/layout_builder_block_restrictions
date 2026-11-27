<?php

namespace Drupal\layout_builder_block_restrictions;

use Drupal\Core\Extension\ModuleHandlerInterface;
use Drupal\Core\Plugin\FilteredPluginManagerTrait;
use Drupal\Core\Theme\ThemeManagerInterface;

/**
 * Applies core's plugin filtering hooks to an already context-filtered list.
 */
final class BlockDefinitionFilter {

  use FilteredPluginManagerTrait;

  /**
   * Constructs the filter for one display's populated contexts.
   */
  public function __construct(
    private readonly array $definitions,
    protected readonly ModuleHandlerInterface $moduleHandler,
    protected readonly ThemeManagerInterface $themeManager,
  ) {}

  /**
   * Returns definitions already matched to the current display's contexts.
   */
  public function getDefinitions(): array {
    return $this->definitions;
  }

  /**
   * Returns the block plugin type for core's filtering hooks.
   */
  protected function getType(): string {
    return 'block';
  }

}
