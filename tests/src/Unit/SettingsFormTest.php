<?php

namespace Drupal\Tests\layout_builder_block_restrictions\Unit;

use Drupal\Core\Block\BlockManagerInterface;
use Drupal\Core\Config\Config;
use Drupal\Core\Config\ConfigFactoryInterface;
use Drupal\Core\Config\TypedConfigManagerInterface;
use Drupal\Core\Entity\EntityStorageInterface;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Extension\ModuleHandlerInterface;
use Drupal\Core\Form\FormState;
use Drupal\Core\Messenger\MessengerInterface;
use Drupal\Core\Plugin\Context\ContextRepositoryInterface;
use Drupal\Core\StringTranslation\TranslationInterface;
use Drupal\Core\Theme\ThemeManagerInterface;
use Drupal\layout_builder\SectionStorage\SectionStorageManagerInterface;
use Drupal\layout_builder_block_restrictions\BlockChoices;
use Drupal\layout_builder_block_restrictions\Form\SettingsForm;
use PHPUnit\Framework\TestCase;

/**
 * Tests removing and adding rules without losing unsaved edits.
 *
 * @coversDefaultClass \Drupal\layout_builder_block_restrictions\Form\SettingsForm
 * @group layout_builder_block_restrictions
 */
class SettingsFormTest extends TestCase {

  /**
   * Builds a form with isolated configuration and an empty block catalog.
   */
  private function createForm(Config $config): SettingsForm {
    $factory = $this->createMock(ConfigFactoryInterface::class);
    $factory->method('getEditable')->willReturn($config);
    $storage = $this->createMock(EntityStorageInterface::class);
    $storage->method('loadMultiple')->willReturn([]);
    $storage->method('loadByProperties')->willReturn([]);
    $entities = $this->createMock(EntityTypeManagerInterface::class);
    $entities->method('getStorage')->willReturn($storage);
    $contexts = $this->createMock(ContextRepositoryInterface::class);
    $contexts->method('getAvailableContexts')->willReturn([]);
    $contexts->method('getRuntimeContexts')->willReturn([]);
    $choices = new BlockChoices(
      $this->createMock(BlockManagerInterface::class),
      $entities,
      $this->createMock(SectionStorageManagerInterface::class),
      $contexts,
      $this->createMock(ModuleHandlerInterface::class),
      $this->createMock(ThemeManagerInterface::class),
    );
    $form = new SettingsForm($factory, $this->createMock(TypedConfigManagerInterface::class), $choices, $entities);
    $form->setStringTranslation($this->createMock(TranslationInterface::class));
    $form->setMessenger($this->createMock(MessengerInterface::class));
    return $form;
  }

  /**
   * Tests removal preserves other edits and adding does not revive a row.
   *
   * @covers ::buildForm
   * @covers ::removeRule
   * @covers ::addRule
   */
  public function testRemoveThenAdd(): void {
    $rules = [
      ['target' => 'block_type:first', 'roles' => ['editor']],
      ['target' => 'block_type:second', 'roles' => ['editor']],
      ['target' => 'block_type:third', 'roles' => ['editor']],
    ];
    $config = $this->createMock(Config::class);
    $config->method('get')->willReturnMap([['rules', $rules], ['allowed_categories', []]]);
    $config->expects($this->never())->method('save');
    $object = $this->createForm($config);
    $state = new FormState();
    $form = $object->buildForm([], $state);
    $input = ['rules' => $rules, 'other' => 'unchanged'];
    $input['rules'][0]['roles'] = ['publisher'];
    $state->setUserInput($input);
    $button = $form['rules'][1]['remove'];
    $this->assertSame([], $button['#limit_validation_errors']);
    $state->setTriggeringElement($button);
    $object->removeRule($form, $state);
    unset($input['rules'][1]);
    $this->assertSame($input, $state->getUserInput());
    $this->assertTrue($state->isRebuilding());
    $form = $object->buildForm([], $state);
    $this->assertArrayNotHasKey(1, $form['rules']);
    $this->assertArrayHasKey(2, $form['rules']);
    $object->addRule($form, $state);
    $form = $object->buildForm([], $state);
    $this->assertArrayHasKey(4, $form['rules']);
    $this->assertArrayNotHasKey(1, $form['rules']);
    $this->assertSame($input, $state->getUserInput());
  }

  /**
   * Tests save omits removed rows even if stale values remain in form state.
   *
   * @covers ::submitForm
   */
  public function testSaveRemovedRule(): void {
    $config = $this->createMock(Config::class);
    $config->expects($this->once())->method('set')->with('rules', [
      ['target' => 'block_type:keep', 'roles' => ['publisher']],
    ])->willReturnSelf();
    $config->expects($this->once())->method('save')->willReturnSelf();
    $object = $this->createForm($config);
    $state = new FormState();
    $state->set('removed_rules', [1 => TRUE]);
    $state->setValue('rules', [
      0 => ['target' => 'block_type:keep', 'roles' => ['publisher' => 'publisher']],
      1 => ['target' => 'block_type:remove', 'roles' => ['editor']],
      3 => ['target' => '', 'roles' => []],
    ]);
    $form = [];
    $object->submitForm($form, $state);
  }

}
