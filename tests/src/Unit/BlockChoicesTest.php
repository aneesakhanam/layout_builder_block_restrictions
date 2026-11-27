<?php

namespace Drupal\Tests\layout_builder_block_restrictions\Unit;

use Drupal\Core\Block\BlockManagerInterface;
use Drupal\Core\Cache\Context\CacheContextsManager;
use Drupal\Core\Entity\EntityInterface;
use Drupal\Core\Entity\EntityStorageInterface;
use Drupal\Core\Entity\EntityTypeInterface;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Extension\ModuleHandlerInterface;
use Drupal\Core\Layout\LayoutDefinition;
use Drupal\Core\Layout\LayoutInterface;
use Drupal\Core\Plugin\Context\ContextInterface;
use Drupal\Core\Plugin\Context\ContextRepositoryInterface;
use Drupal\Core\TypedData\DataDefinition;
use Drupal\Core\TypedData\TypedDataInterface;
use Drupal\Core\TypedData\TypedDataManagerInterface;
use Drupal\Core\Theme\ThemeManagerInterface;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\layout_builder\Section;
use Drupal\layout_builder\SectionStorage\SectionStorageManagerInterface;
use Drupal\layout_builder\SectionStorageInterface;
use Drupal\layout_builder_block_restrictions\BlockChoices;
use PHPUnit\Framework\TestCase;
use Symfony\Component\DependencyInjection\ContainerBuilder;

/**
 * Tests Layout Builder context, region, and inline-list filtering.
 *
 * @coversDefaultClass \Drupal\layout_builder_block_restrictions\BlockChoices
 * @group layout_builder_block_restrictions
 */
class BlockChoicesTest extends TestCase {

  /**
   * {@inheritdoc}
   */
  protected function tearDown(): void {
    \Drupal::unsetContainer();
    parent::tearDown();
  }

  /**
   * Tests only filtered choices survive, including region-specific choices.
   *
   * @covers ::getDefinitions
   */
  public function testFilteredChoices(): void {
    $container = new ContainerBuilder();
    $cache_contexts = $this->createMock(CacheContextsManager::class);
    $cache_contexts->method('assertValidTokens')->willReturn(TRUE);
    $container->set('cache_contexts_manager', $cache_contexts);
    $typed_data = $this->createMock(TypedDataManagerInterface::class);
    $typed_data->method('getDefaultConstraints')->willReturn([]);
    $typed_data->method('createDataDefinition')->willReturn(DataDefinition::create('entity:entity_view_display'));
    $typed_data->method('create')->willReturn($this->createMock(TypedDataInterface::class));
    $container->set('typed_data_manager', $typed_data);
    \Drupal::setContainer($container);

    $display = $this->createMock(EntityInterface::class);
    $entity_type = $this->createMock(EntityTypeInterface::class);
    $entity_type->method('id')->willReturn('entity_view_display');
    $entity_type->method('getLabel')->willReturn('Display');
    $display->method('getEntityType')->willReturn($entity_type);
    $display->method('getCacheContexts')->willReturn([]);
    $display->method('getCacheTags')->willReturn([]);
    $display->method('getCacheMaxAge')->willReturn(-1);
    $entity_storage = $this->createMock(EntityStorageInterface::class);
    $entity_storage->expects($this->once())->method('loadByProperties')->with([
      'status' => TRUE,
      'third_party_settings.layout_builder.enabled' => TRUE,
    ])->willReturn([$display]);
    $entity_manager = $this->createMock(EntityTypeManagerInterface::class);
    $entity_manager->method('getStorage')->with('entity_view_display')->willReturn($entity_storage);

    $global = $this->createMock(ContextInterface::class);
    $global->method('hasContextValue')->willReturn(TRUE);
    $empty = $this->createMock(ContextInterface::class);
    $empty->method('hasContextValue')->willReturn(FALSE);
    $preview = $this->createMock(ContextInterface::class);
    $contexts = $this->createMock(ContextRepositoryInterface::class);
    $contexts->method('getAvailableContexts')->willReturn(['global' => $global, 'empty' => $empty]);
    $contexts->method('getRuntimeContexts')->willReturn(['global' => $global, 'empty' => $empty]);
    $layout = $this->createMock(LayoutInterface::class);
    $layout->method('getPluginDefinition')->willReturn(new LayoutDefinition([
      'regions' => ['header' => [], 'content' => []],
    ]));
    $section = $this->createMock(Section::class);
    $section->method('getLayout')->willReturn($layout);
    $storage = $this->createMock(SectionStorageInterface::class);
    $storage->method('getContextsDuringPreview')->willReturn(['layout_builder.entity' => $preview]);
    $storage->method('getSections')->willReturn([$section]);
    $section_manager = $this->createMock(SectionStorageManagerInterface::class);
    $section_manager->expects($this->once())->method('load')->with('defaults', $this->callback(
      static fn(array $values) => isset($values['display']),
    ))->willReturn($storage);

    $blocks = $this->createMock(BlockManagerInterface::class);
    $blocks->expects($this->never())->method('getDefinitions');
    $blocks->expects($this->never())->method('getFilteredDefinitions');
    $blocks->expects($this->once())->method('getDefinitionsForContexts')->with([
      'global' => $global,
      'layout_builder.entity' => $preview,
    ])->willReturn([
      'views_block:news' => ['provider' => 'views'],
      'block_content:shared' => ['provider' => 'block_content'],
      'field_block:node:page:body' => ['provider' => 'layout_builder'],
      'inline_block:text' => ['provider' => 'layout_builder'],
      'forbidden_regular_block' => ['provider' => 'system'],
      'entity_view:node' => ['provider' => 'ctools'],
      'entity_field:node:body' => ['provider' => 'ctools_block'],
    ]);
    $modules = $this->createMock(ModuleHandlerInterface::class);
    $modules->expects($this->exactly(4))->method('alter')->willReturnCallback(
      function ($hooks, array &$definitions, $extra, $consumer) use ($storage) {
        $this->assertSame(['plugin_filter_block', 'plugin_filter_block__layout_builder'], $hooks);
        $this->assertSame('layout_builder', $consumer);
        $this->assertSame($storage, $extra['section_storage']);
        $this->assertArrayNotHasKey('field_block:comment:comment:body', $definitions);
        if (isset($extra['list'])) {
          $this->assertArrayNotHasKey('delta', $extra);
          $definitions = [
            'inline_block:text' => ['provider' => 'layout_builder'],
            // This must not undo a restriction from the main chooser list.
            'forbidden_regular_block' => ['provider' => 'system'],
          ];
          return;
        }
        $this->assertSame(0, $extra['delta']);
        if ($extra['region'] === 'header') {
          $definitions = ['views_block:news' => ['provider' => 'views']];
          return;
        }
        $definitions = [
          'block_content:shared' => ['provider' => 'block_content'],
          'field_block:node:page:body' => ['provider' => 'layout_builder'],
          'entity_view:node' => ['provider' => 'ctools'],
          'entity_field:node:body' => ['provider' => 'ctools_block'],
        ];
      },
    );
    $theme = $this->createMock(ThemeManagerInterface::class);
    $theme->expects($this->exactly(4))->method('alter');
    $choices = new BlockChoices($blocks, $entity_manager, $section_manager, $contexts, $modules, $theme);
    $this->assertSame([
      'views_block:news',
      'inline_block:text',
      'block_content:shared',
      'field_block:node:page:body',
      'entity_view:node',
      'entity_field:node:body',
    ], array_keys($choices->getDefinitions()));
  }

  /**
   * Tests no unfiltered fallback is used when no layouts are enabled.
   *
   * @covers ::getDefinitions
   */
  public function testNoEnabledLayouts(): void {
    $blocks = $this->createMock(BlockManagerInterface::class);
    $blocks->expects($this->never())->method('getDefinitions');
    $blocks->expects($this->never())->method('getFilteredDefinitions');
    $blocks->expects($this->never())->method('getDefinitionsForContexts');
    $entity_storage = $this->createMock(EntityStorageInterface::class);
    $entity_storage->method('loadByProperties')->willReturn([]);
    $entities = $this->createMock(EntityTypeManagerInterface::class);
    $entities->method('getStorage')->willReturn($entity_storage);
    $sections = $this->createMock(SectionStorageManagerInterface::class);
    $sections->expects($this->never())->method('load');
    $contexts = $this->createMock(ContextRepositoryInterface::class);
    $contexts->method('getAvailableContexts')->willReturn([]);
    $contexts->method('getRuntimeContexts')->willReturn([]);
    $modules = $this->createMock(ModuleHandlerInterface::class);
    $modules->expects($this->never())->method('alter');
    $theme = $this->createMock(ThemeManagerInterface::class);
    $theme->expects($this->never())->method('alter');
    $choices = new BlockChoices($blocks, $entities, $sections, $contexts, $modules, $theme);
    $this->assertSame([], $choices->getDefinitions());
  }

  /**
   * Tests category selection, including CTools and untranslated field labels.
   *
   * @covers ::filterCategories
   * @covers ::categoryKey
   */
  public function testCategorySelection(): void {
    $definitions = [
      'content' => [
        'category' => new TranslatableMarkup('@entity fields', ['@entity' => new TranslatableMarkup('Content')]),
      ],
      'comment' => ['category' => 'Comment fields'],
      'ctools' => ['category' => new TranslatableMarkup('Chaos Tools')],
      'views' => ['category' => 'Lists (Views)'],
      'other' => [],
    ];
    $this->assertSame($definitions, BlockChoices::filterCategories($definitions, []));
    $selected = BlockChoices::filterCategories($definitions, ['Content fields', 'Chaos Tools', 'Lists (Views)']);
    $this->assertSame(['content', 'ctools', 'views'], array_keys($selected));
    $this->assertSame([], BlockChoices::filterCategories($definitions, ['Unavailable category']));
    $this->assertSame(['other'], array_keys(BlockChoices::filterCategories($definitions, ['Other blocks'])));
  }

}
