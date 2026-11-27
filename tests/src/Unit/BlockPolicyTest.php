<?php

namespace Drupal\Tests\layout_builder_block_restrictions\Unit;

use Drupal\block_content\BlockContentInterface;
use Drupal\Core\Entity\EntityStorageInterface;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Config\ConfigFactoryInterface;
use Drupal\Core\Config\ImmutableConfig;
use Drupal\Core\Cache\Context\CacheContextsManager;
use Drupal\Core\Session\AccountInterface;
use Drupal\layout_builder\Section;
use Drupal\layout_builder\SectionComponent;
use Drupal\layout_builder\SectionStorageInterface;
use Drupal\layout_builder_block_restrictions\Access\BlockPolicy;
use PHPUnit\Framework\TestCase;
use Symfony\Component\DependencyInjection\ContainerBuilder;

/**
 * Tests configurable block and role boundaries.
 *
 * @coversDefaultClass \Drupal\layout_builder_block_restrictions\Access\BlockPolicy
 * @group layout_builder_block_restrictions
 */
class BlockPolicyTest extends TestCase {

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();
    $contexts = $this->createMock(CacheContextsManager::class);
    $contexts->method('assertValidTokens')->willReturn(TRUE);
    $container = new ContainerBuilder();
    $container->set('cache_contexts_manager', $contexts);
    \Drupal::setContainer($container);
  }

  /**
   * {@inheritdoc}
   */
  protected function tearDown(): void {
    \Drupal::unsetContainer();
    parent::tearDown();
  }

  /**
   * Tests plugin, entity, section, and operation access consistently.
   *
   * @dataProvider policyCases
   * @covers ::isLocked
   * @covers ::access
   * @covers ::entityAccess
   */
  public function testPolicy(string $target, string $plugin, array $roles, bool $bypass, bool $locked): void {
    $settings = $this->createMock(ImmutableConfig::class);
    $settings->method('get')->with('rules')->willReturn([
      ['target' => $target, 'roles' => ['editor']],
    ]);
    $settings->method('getCacheTags')->willReturn(['config:layout_builder_block_restrictions.settings']);
    $settings->method('getCacheContexts')->willReturn([]);
    $settings->method('getCacheMaxAge')->willReturn(-1);
    $config = $this->createMock(ConfigFactoryInterface::class);
    $config->method('get')->with('layout_builder_block_restrictions.settings')->willReturn($settings);
    $account = $this->createMock(AccountInterface::class);
    $account->method('getRoles')->willReturn($roles);
    $account->method('hasPermission')->with('bypass layout builder block restrictions')->willReturn($bypass);
    $block = $this->createMock(BlockContentInterface::class);
    $block->method('bundle')->willReturn('menu');
    $block->method('uuid')->willReturn('selected');
    $block->method('getCacheTags')->willReturn(['block_content:1']);
    $block->method('getCacheContexts')->willReturn([]);
    $block->method('getCacheMaxAge')->willReturn(-1);
    $storage = $this->createMock(EntityStorageInterface::class);
    $storage->method('loadByProperties')->willReturn([$block]);
    $manager = $this->createMock(EntityTypeManagerInterface::class);
    $manager->method('getStorage')->with('block_content')->willReturn($storage);
    $policy = new BlockPolicy($config, $manager);
    $this->assertSame($locked, $policy->isLocked($plugin, $account));
    $section = new Section('layout_onecol', [], [
      new SectionComponent('component', 'content', ['id' => $plugin]),
    ]);
    $layout = $this->createMock(SectionStorageInterface::class);
    $layout->method('getSection')->with(0)->willReturn($section);
    $operations = [[0, 'component'], [NULL, NULL, 0, 'component'], [0]];
    foreach ($operations as $arguments) {
      $result = $policy->access($layout, $account, ...$arguments);
      $this->assertSame($locked, $result->isForbidden());
      $this->assertSame(!$locked, $result->isAllowed());
      $this->assertSame(0, $result->getCacheMaxAge());
      $this->assertContains('user.roles', $result->getCacheContexts());
      $this->assertContains('user.permissions', $result->getCacheContexts());
      $this->assertContains('config:layout_builder_block_restrictions.settings', $result->getCacheTags());
    }
    $this->assertTrue($policy->access($layout, $account, 0, 'missing')->isForbidden());
    $this->assertTrue($policy->access($layout, $account)->isForbidden());
    $this->assertTrue($policy->entityAccess($block, 'view', $account)->isNeutral());
    $entity_targets = ['block_type:menu', 'block_content:selected'];
    $entity_locked = !$bypass && in_array('editor', $roles, TRUE) && in_array($target, $entity_targets, TRUE);
    foreach (['update', 'delete'] as $operation) {
      $result = $policy->entityAccess($block, $operation, $account);
      $this->assertSame($entity_locked, $result->isForbidden());
      $this->assertContains('config:layout_builder_block_restrictions.settings', $result->getCacheTags());
    }
  }

  /**
   * Provides block types, reusable instances, other plugins, and role cases.
   */
  public static function policyCases(): array {
    return [
      'inline type' => ['block_type:menu', 'inline_block:menu', ['editor'], FALSE, TRUE],
      'shared type' => ['block_type:menu', 'block_content:selected', ['editor'], FALSE, TRUE],
      'specific reusable block' => ['block_content:selected', 'block_content:selected', ['editor'], FALSE, TRUE],
      'other reusable block' => ['block_content:other', 'block_content:selected', ['editor'], FALSE, FALSE],
      'other block type' => ['block_type:text', 'inline_block:menu', ['editor'], FALSE, FALSE],
      'views plugin' => ['views_block:news-block_1', 'views_block:news-block_1', ['editor'], FALSE, TRUE],
      'other role' => ['block_type:menu', 'inline_block:menu', ['publisher'], FALSE, FALSE],
      'multiple roles' => ['block_type:menu', 'inline_block:menu', ['publisher', 'editor'], FALSE, TRUE],
      'explicit bypass' => ['block_type:menu', 'inline_block:menu', ['editor'], TRUE, FALSE],
    ];
  }

}
