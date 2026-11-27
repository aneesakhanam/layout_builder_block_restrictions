<?php

namespace Drupal\layout_builder_block_restrictions;

use Drupal\Component\Render\FormattableMarkup;
use Drupal\Core\Block\BlockManagerInterface;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Extension\ModuleHandlerInterface;
use Drupal\Core\Plugin\Context\ContextInterface;
use Drupal\Core\Plugin\Context\ContextRepositoryInterface;
use Drupal\Core\Plugin\Context\EntityContext;
use Drupal\Core\Theme\ThemeManagerInterface;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\layout_builder\SectionStorage\SectionStorageManagerInterface;

/**
 * Discovers blocks through Layout Builder's context and restriction filters.
 */
final class BlockChoices {

  /**
   * Constructs the block choice provider.
   */
  public function __construct(
    private readonly BlockManagerInterface $blockManager,
    private readonly EntityTypeManagerInterface $entityTypeManager,
    private readonly SectionStorageManagerInterface $sectionStorageManager,
    private readonly ContextRepositoryInterface $contextRepository,
    private readonly ModuleHandlerInterface $moduleHandler,
    private readonly ThemeManagerInterface $themeManager,
  ) {}

  /**
   * Returns the union of blocks offered by enabled default layout displays.
   */
  public function getDefinitions(): array {
    $context_ids = array_keys($this->contextRepository->getAvailableContexts());
    $global_contexts = array_filter(
      $this->contextRepository->getRuntimeContexts($context_ids),
      static fn(ContextInterface $context) => $context->hasContextValue(),
    );
    $displays = $this->entityTypeManager->getStorage('entity_view_display')->loadByProperties([
      'status' => TRUE,
      'third_party_settings.layout_builder.enabled' => TRUE,
    ]);
    $definitions = [];
    foreach ($displays as $display) {
      $storage = $this->sectionStorageManager->load('defaults', [
        'display' => EntityContext::fromEntity($display),
      ]);
      if (!$storage) {
        continue;
      }
      $contexts = $global_contexts + $storage->getContextsDuringPreview();
      // Context matching is identical for every region of this display.
      $filter = new BlockDefinitionFilter(
        $this->blockManager->getDefinitionsForContexts($contexts),
        $this->moduleHandler,
        $this->themeManager,
      );
      foreach ($storage->getSections() as $delta => $section) {
        $regions = $section->getLayout()->getPluginDefinition()->getRegions();
        foreach (array_keys($regions) as $region) {
          $extra = [
            'section_storage' => $storage,
            'delta' => $delta,
            'region' => $region,
          ];
          // Match both the Add block list and the Create content block list.
          $definitions += $filter->getFilteredDefinitions('layout_builder', NULL, $extra);
          $inline = $filter->getFilteredDefinitions('layout_builder', NULL, [
            'section_storage' => $storage,
            'region' => $region,
            'list' => 'inline_blocks',
          ]);
          foreach ($inline as $id => $definition) {
            if (str_starts_with($id, 'inline_block:')) {
              $definitions[$id] = $definition;
            }
          }
        }
      }
    }
    return $definitions;
  }

  /**
   * Filters offered blocks by site-configured, untranslated category labels.
   */
  public static function filterCategories(array $definitions, array $allowed_categories): array {
    if (!$allowed_categories) {
      return $definitions;
    }
    return array_filter($definitions, static fn(array $definition) => in_array(
      self::categoryKey($definition['category'] ?? 'Other blocks'),
      $allowed_categories,
      TRUE,
    ));
  }

  /**
   * Gets a stable category label without translating it for the current user.
   */
  public static function categoryKey($category): string {
    if ($category instanceof TranslatableMarkup) {
      $arguments = array_map([self::class, 'categoryKey'], $category->getArguments());
      return (string) new FormattableMarkup($category->getUntranslatedString(), $arguments);
    }
    return (string) $category;
  }

}
