<?php

/*
 * This file is part of the Austral ContentBlock Bundle package.
 *
 * (c) Austral <support@austral.dev>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

declare(strict_types=1);

namespace Austral\ContentBlockBundle\Tests\DependencyInjection;

use Austral\ContentBlockBundle\DependencyInjection\Configuration;
use Austral\ContentBlockBundle\Style\StyleResolver;
use Austral\ContentBlockBundle\Tests\Fixtures\Entity\Component;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Config\Definition\Exception\InvalidConfigurationException;
use Symfony\Component\Config\Definition\Processor;
use Symfony\Component\Yaml\Yaml;

/**
 * The configuration austral_content_block.
 */
#[CoversClass(Configuration::class)]
final class ConfigurationTest extends TestCase
{
  /**
   * testTheDefaults
   *
   * @return void
   */
  public function testTheDefaults(): void
  {
    self::assertSame([
      'entities' => [
        'component' => 'App\Entity\Austral\ContentBlockBundle\Component',
        'component_value' => 'App\Entity\Austral\ContentBlockBundle\ComponentValue',
        'editor_component' => 'App\Entity\Austral\ContentBlockBundle\EditorComponent',
        'editor_component_type' => 'App\Entity\Austral\ContentBlockBundle\EditorComponentType',
        'library' => 'App\Entity\Austral\ContentBlockBundle\Library',
        'library_translate' => 'App\Entity\Austral\ContentBlockBundle\LibraryTranslate',
        'navigation' => 'App\Entity\Austral\ContentBlockBundle\Navigation',
        'navigation_translate' => 'App\Entity\Austral\ContentBlockBundle\NavigationTranslate',
      ],
      'channels' => ['web' => ['format' => 'html', 'label' => 'content_block.channels.web']],
      'template_root' => 'content-block/',
      'template_namespaces' => ['AustralContentBlock'],
      'breakpoints' => ['lg' => ['label' => 'content_block.breakpoints.lg']],
      'categories' => [
        'container' => ['label' => 'content_block.categories.container'],
        'text' => ['label' => 'content_block.categories.text'],
        'media' => ['label' => 'content_block.categories.media'],
        'layout' => ['label' => 'content_block.categories.layout'],
        'other' => ['label' => 'content_block.categories.other'],
      ],
      'title_tags' => ['h1', 'h2', 'h3', 'h4', 'h5', 'h6', 'p', 'span'],
      'areas' => [],
      'style_axes' => Configuration::DEFAULT_STYLE_AXES,
      'layout_max_depth' => 2,
      'cache' => ['enabled' => false],
      'preview' => ['build' => null, 'entries' => [], 'scripts' => false],
      'embed' => ['allowed_hosts' => ['www.youtube.com', 'youtube.com', 'youtu.be', 'www.youtube-nocookie.com', 'youtube-nocookie.com', 'vimeo.com', 'player.vimeo.com', 'www.google.com', 'www.openstreetmap.org']],
      'wysiwyg' => ['sanitizer' => null],
      'mcp' => ['models' => false],
    ], self::process([]));
  }

  /**
   * testTheAssetsOfThePreview
   * The entries of the build of the site, and their scripts, in the preview of a block.
   *
   * @return void
   */
  public function testTheAssetsOfThePreview(): void
  {
    $preview = ['build' => '%kernel.project_dir%/public/build/site/entrypoints.json', 'entries' => ['site'], 'scripts' => true];
    self::assertSame($preview, self::process([['preview' => $preview]])['preview']);
  }

  /**
   * testTheDefaultStyleAxes
   * Not responsive: appearance, color, background.
   *
   * @return void
   */
  public function testTheDefaultStyleAxes(): void
  {
    $axes = self::process([])['style_axes'];

    self::assertSame(['appearance', 'color', 'size', 'align', 'spacing', 'width', 'background', 'ratio', 'fit', 'orientation', 'visibility'], array_keys($axes));
    self::assertSame(['appearance', 'color', 'background'], array_keys(array_filter($axes, static fn (array $axis): bool => !$axis['responsive'])));
  }

  /**
   * testTheChannelsOfTheProjectAreAddedToTheWebsite
   *
   * @return void
   */
  public function testTheChannelsOfTheProjectAreAddedToTheWebsite(): void
  {
    $config = self::process([Yaml::parse(<<<'YAML'
      channels:
        email:
          label: Email
        mobile-app:
          format: json
      YAML)]);

    // assertEquals: the order of the keys of a channel does not matter
    self::assertEquals([
      'web' => ['format' => 'html', 'label' => 'content_block.channels.web'],
      'email' => ['format' => 'html', 'label' => 'Email'],
      'mobile-app' => ['format' => 'json', 'label' => null],
    ], $config['channels'], 'html by default, the name as label; "mobile-app" is kept as written.');
  }

  /**
   * testTheChannelsOfSeveralFilesAreMerged
   *
   * @return void
   */
  public function testTheChannelsOfSeveralFilesAreMerged(): void
  {
    $config = self::process([
      ['channels' => ['email' => ['label' => 'Email']]],
      ['channels' => ['app' => ['format' => 'json'], 'web' => ['label' => 'Site']]],
    ]);

    self::assertEquals([
      'web' => ['format' => 'html', 'label' => 'Site'],
      'email' => ['format' => 'html', 'label' => 'Email'],
      'app' => ['format' => 'json', 'label' => null],
    ], $config['channels']);
  }

  /**
   * testTheBreakpointsOfTheProjectAreAdded
   * From the smallest to the largest: the default "lg" after the usual smaller names, before the others.
   *
   * @return void
   */
  public function testTheBreakpointsOfTheProjectAreAdded(): void
  {
    $config = self::process([['breakpoints' => ['md' => ['label' => 'Tablet']]], ['breakpoints' => ['xl' => []]]]);

    self::assertSame(['md' => ['label' => 'Tablet'], 'lg' => ['label' => 'content_block.breakpoints.lg'], 'xl' => ['label' => null]], $config['breakpoints']);
  }

  /**
   * testTheOrderOfTheProjectIsKept
   * A project that writes "lg" gives the order; the class of a larger breakpoint is never missing.
   *
   * @return void
   */
  public function testTheOrderOfTheProjectIsKept(): void
  {
    $config = self::process([['breakpoints' => ['tablet' => ['label' => 'Tablet'], 'lg' => ['label' => 'Desktop'], 'wide' => []]]]);
    self::assertSame(['tablet' => ['label' => 'Tablet'], 'lg' => ['label' => 'Desktop'], 'wide' => ['label' => null]], $config['breakpoints']);

    foreach ([['md' => []], ['md' => [], 'lg' => []]] as $breakpoints)
    {
      $config = self::process([['breakpoints' => $breakpoints]]);
      $component = new Component();
      $component->setStyles(['align' => ['base' => 'center', 'md' => 'left', 'lg' => 'center']]);
      self::assertSame(['align-center', 'align-md-left', 'align-lg-center'], new StyleResolver($config['breakpoints'], $config['style_axes'])->resolve($component, null)['classes']);
    }
  }

  /**
   * testTheCategoriesOfTheProjectAreMerged
   * A project adds categories and changes the label of a default one; the defaults are kept.
   *
   * @return void
   */
  public function testTheCategoriesOfTheProjectAreMerged(): void
  {
    $config = self::process([Yaml::parse(<<<'YAML'
      categories:
        slider:
          label: Sliders
        text:
          label: app.categories.texts
      YAML), ['categories' => ['form' => []]]]);

    self::assertSame([
      'container' => ['label' => 'content_block.categories.container'],
      'text' => ['label' => 'app.categories.texts'],
      'media' => ['label' => 'content_block.categories.media'],
      'layout' => ['label' => 'content_block.categories.layout'],
      'other' => ['label' => 'content_block.categories.other'],
      'slider' => ['label' => 'Sliders'],
      'form' => ['label' => null],
    ], $config['categories'], 'The defaults first, a label changed in place, the name as label by default.');
  }

  /**
   * testTheTitleTagsOfTheProjectReplaceTheDefaults
   * The list of the project replaces the default one and the one of an earlier file: lowercase, without duplicate,
   * in its order.
   *
   * @return void
   */
  public function testTheTitleTagsOfTheProjectReplaceTheDefaults(): void
  {
    $config = self::process([['title_tags' => ['h1', 'div']], ['title_tags' => ['H3', ' p ', 'h2', 'h3']]]);

    self::assertSame(['h3', 'p', 'h2'], $config['title_tags']);
  }

  /**
   * testTheAreasOfTheOwners
   * The areas by short classname of the owner: trimmed, without duplicate in a file, added by owner.
   *
   * @return void
   */
  public function testTheAreasOfTheOwners(): void
  {
    $config = self::process([['areas' => ['Page' => ['sidebar']]], ['areas' => ['Page' => [' footer ', 'footer'], 'Service' => ['aside']]]]);

    self::assertSame(['Page' => ['sidebar', 'footer'], 'Service' => ['aside']], array_map(array_keys(...), $config['areas']), 'The areas of an owner of several files are added.');
    self::assertSame(['containers' => [], 'max' => null, 'auto' => null], $config['areas']['Page']['sidebar'], 'No limit by default.');
  }

  /**
   * testTheLimitsOfTheAreas
   * An area is declared in a list or with its limits; the limits of a later file replace those of an earlier one.
   *
   * @return void
   */
  public function testTheLimitsOfTheAreas(): void
  {
    $config = self::process([
      ['areas' => ['Page' => ['hero' => ['containers' => ['hero-banner'], 'max' => 1], 'side-bar' => null]]],
      ['areas' => ['Page' => ['hero' => ['containers' => ['hero', 'slider']]]]],
      ['areas' => ['Page' => ['hero']]],
    ]);

    self::assertSame(['hero' => ['containers' => ['hero', 'slider'], 'max' => 1, 'auto' => null], 'side-bar' => ['containers' => [], 'max' => null, 'auto' => null]], $config['areas']['Page']);
  }

  /**
   * testTheContainerAddedToAnArea
   * The container "auto" of an area: one of its containers, or any container when the area accepts all.
   *
   * @return void
   */
  public function testTheContainerAddedToAnArea(): void
  {
    $config = self::process([['areas' => ['Page' => ['hero' => ['containers' => ['hero-banner'], 'max' => 1, 'auto' => 'hero-banner'], 'top' => ['auto' => 'slider']]]]]);

    self::assertSame('hero-banner', $config['areas']['Page']['hero']['auto']);
    self::assertSame('slider', $config['areas']['Page']['top']['auto']);
  }

  /**
   * testTheStyleAxesOfTheProjectAreMerged
   * A project adds an axis, changes a default one, removes another one with "enabled: false".
   *
   * @return void
   */
  public function testTheStyleAxesOfTheProjectAreMerged(): void
  {
    $config = self::process([
      Yaml::parse(<<<'YAML'
        style_axes:
          shadow:
            values: [none, soft, strong]
          visibility:
            enabled: false
        YAML),
      ['style_axes' => ['color' => ['values' => ['brand', 'accent_2']]]],
    ]);
    $axes = $config['style_axes'];

    self::assertEquals(['enabled' => true, 'responsive' => false, 'values' => ['none', 'soft', 'strong']], $axes['shadow'], 'Not responsive by default.');
    self::assertArrayNotHasKey('visibility', $axes);
    self::assertEquals(['enabled' => true, 'responsive' => false, 'values' => ['brand', 'accent_2']], $axes['color'], 'A default axis given by the project is replaced.');
    self::assertSame(Configuration::DEFAULT_STYLE_AXES['align'], $axes['align']);
    self::assertSame(['appearance', 'color', 'size', 'align', 'spacing', 'width', 'background', 'ratio', 'fit', 'orientation', 'shadow'], array_keys($axes));
  }

  /**
   * testChangingTheValuesOfADefaultAxisKeepsItResponsive
   * A project that only changes the values of "align" keeps a responsive axis (mobile first, align-lg-left).
   *
   * @return void
   */
  public function testChangingTheValuesOfADefaultAxisKeepsItResponsive(): void
  {
    $axes = self::process([['style_axes' => ['align' => ['values' => ['start', 'end']]]]])['style_axes'];

    self::assertSame(['start', 'end'], $axes['align']['values']);
    self::assertTrue($axes['align']['responsive'], 'The nature of a default axis is kept when only its values change.');
  }

  /**
   * testTheValuesOfAnAxisGivenInTwoFilesAreAdded
   * Lists are merged by Symfony: the values of the second file are added to the first ones.
   *
   * @return void
   */
  public function testTheValuesOfAnAxisGivenInTwoFilesAreAdded(): void
  {
    $config = self::process([
      ['style_axes' => ['shadow' => ['values' => ['soft']]]],
      ['style_axes' => ['shadow' => ['responsive' => true, 'values' => ['strong']]]],
    ]);

    self::assertEquals(['enabled' => true, 'responsive' => true, 'values' => ['soft', 'strong']], $config['style_axes']['shadow']);
  }

  /**
   * testTheTemplateRootEndsWithASlash
   *
   * @return void
   */
  public function testTheTemplateRootEndsWithASlash(): void
  {
    self::assertSame('blocks/', self::process([['template_root' => 'blocks']])['template_root']);
    self::assertSame('front/blocks/', self::process([['template_root' => 'front/blocks//']])['template_root']);
  }

  /**
   * testTheOtherOptions
   *
   * @return void
   */
  public function testTheOtherOptions(): void
  {
    $config = self::process([[
      'entities' => ['component' => 'App\Entity\Block'],
      'layout_max_depth' => 1,
      'cache' => ['enabled' => true],
      'embed' => ['allowed_hosts' => ['maps.example.com', 'WWW.Example.org']],
      'mcp' => ['models' => true],
    ]]);

    self::assertSame('App\Entity\Block', $config['entities']['component']);
    self::assertSame('App\Entity\Austral\ContentBlockBundle\Navigation', $config['entities']['navigation']);
    self::assertSame(1, $config['layout_max_depth']);
    self::assertTrue($config['cache']['enabled']);
    self::assertSame(['maps.example.com', 'WWW.Example.org'], $config['embed']['allowed_hosts'], 'The hosts of the project replace the default ones.');
    self::assertTrue($config['mcp']['models']);
  }

  /**
   * @return iterable<string, array{array<string, mixed>, string}>
   */
  public static function invalidConfigurations(): iterable
  {
    yield 'channel name with uppercase' => [['channels' => ['Email' => []]], 'The names of "austral_content_block.channels" contain only lowercase letters'];
    yield 'channel name starting with a digit' => [['channels' => ['2email' => []]], 'The names of "austral_content_block.channels"'];
    yield 'channel name with a space' => [['channels' => ['my channel' => []]], 'The names of "austral_content_block.channels"'];
    yield 'unknown format' => [['channels' => ['pdf' => ['format' => 'pdf']]], 'The value "pdf" is not allowed for path "austral_content_block.channels.pdf.format"'];
    yield 'template root with ..' => [['template_root' => '../templates'], '"austral_content_block.template_root" is a relative folder without ".."'];
    yield 'absolute template root' => [['template_root' => '/var/templates'], '"austral_content_block.template_root" is a relative folder without ".."'];
    yield 'empty template root' => [['template_root' => ''], 'The path "austral_content_block.template_root" cannot contain an empty value'];
    yield 'breakpoint "base"' => [['breakpoints' => ['base' => []]], 'and are not "base"'];
    yield 'breakpoint with a dot' => [['breakpoints' => ['l.g' => []]], 'The names of "austral_content_block.breakpoints"'];
    yield 'category with a space' => [['categories' => ['my category' => []]], 'The names of "austral_content_block.categories"'];
    yield 'category with uppercase' => [['categories' => ['Slider' => []]], 'The names of "austral_content_block.categories"'];
    yield 'axis name with uppercase' => [['style_axes' => ['Shadow' => ['values' => ['soft']]]], 'The names of "austral_content_block.style_axes"'];
    yield 'axis value with a space' => [['style_axes' => ['shadow' => ['values' => ['very soft']]]], 'The values of a style axis contain only lowercase letters'];
    yield 'axis value starting with a digit' => [['style_axes' => ['spacing' => ['values' => ['2']]]], 'The values of a style axis'];
    yield 'axis value with a class injection' => [['style_axes' => ['color' => ['values' => ['red" onclick="x']]]], 'The values of a style axis'];
    yield 'layout depth 0' => [['layout_max_depth' => 0], 'The value 0 is too small for path "austral_content_block.layout_max_depth"'];
    yield 'embed host with a scheme' => [['embed' => ['allowed_hosts' => ['https://www.youtube.com']]], '"austral_content_block.embed.allowed_hosts" contains host names only'];
    yield 'embed host with a path' => [['embed' => ['allowed_hosts' => ['www.youtube.com/embed']]], 'contains host names only'];
    yield 'embed host with a port' => [['embed' => ['allowed_hosts' => ['example.com:8080']]], 'contains host names only'];
    yield 'embed host with a wildcard' => [['embed' => ['allowed_hosts' => ['*.example.com']]], 'contains host names only'];
    yield 'embed host without domain' => [['embed' => ['allowed_hosts' => ['localhost']]], 'contains host names only'];
    yield 'empty entity class' => [['entities' => ['component' => '']], 'The path "austral_content_block.entities.component" cannot contain an empty value'];
    yield 'channel name with a trailing new line' => [['channels' => ["email\n" => []]], 'The names of "austral_content_block.channels"'];
    yield 'axis value with a trailing new line' => [['style_axes' => ['shadow' => ['values' => ["soft\n"]]]], 'The values of a style axis'];
    yield 'embed host with a trailing new line' => [['embed' => ['allowed_hosts' => ["www.youtube.com\n"]]], 'contains host names only'];
    yield 'links removed (attribute ContentBlockTarget)' => [['links' => ['allowed_entities' => ['Page']]], 'Unrecognized option "links" under "austral_content_block"'];
    yield 'namespace starting with a digit' => [['template_namespaces' => ['@1x']], '"austral_content_block.template_namespaces" contains Twig namespaces only'];
    yield 'namespace with a path' => [['template_namespaces' => ['A/B']], 'contains Twig namespaces only'];
    yield 'namespace with a trailing new line' => [['template_namespaces' => ["App\n"]], 'contains Twig namespaces only'];
    yield 'namespace with a dash' => [['template_namespaces' => ['My-App']], 'contains Twig namespaces only'];
    yield 'title tag not allowed' => [['title_tags' => ['h2', 'script']], '"austral_content_block.title_tags" is a non empty list of the tags h1, h2, h3, h4, h5, h6, p, span, div, strong'];
    yield 'empty title tags' => [['title_tags' => []], '"austral_content_block.title_tags" is a non empty list of the tags'];
    yield 'area with a space' => [['areas' => ['Page' => ['side bar']]], 'The areas of "austral_content_block.areas" are names'];
    yield 'area with limits and a space' => [['areas' => ['Page' => ['side bar' => ['max' => 1]]]], 'The areas of "austral_content_block.areas" are names'];
    yield 'auto container not accepted by the area' => [['areas' => ['Page' => ['hero' => ['containers' => ['hero-banner'], 'auto' => 'slider']]]], 'The container "auto" of an area of "austral_content_block.areas" is one of its "containers"'];
    yield 'maximum 0' => [['areas' => ['Page' => ['hero' => ['max' => 0]]]], 'The value 0 is too small for path "austral_content_block.areas.Page.hero.max"'];
    yield 'owner not a classname' => [['areas' => ['App\\Entity\\Page' => ['sidebar']]], 'The keys of "austral_content_block.areas" are short classnames'];
    yield 'unknown option' => [['unknown' => true], 'Unrecognized option "unknown" under "austral_content_block"'];
    yield 'tools of the models not a boolean' => [['mcp' => ['models' => 'yes']], 'Invalid type for path "austral_content_block.mcp.models"'];
    yield 'unknown MCP option' => [['mcp' => ['blocks' => true]], 'Unrecognized option "blocks" under "austral_content_block.mcp"'];
  }

  /**
   * testAnInvalidConfigurationIsRefused
   *
   * @param array<string, mixed> $config
   * @param string               $message
   *
   * @return void
   */
  #[DataProvider('invalidConfigurations')]
  public function testAnInvalidConfigurationIsRefused(array $config, string $message): void
  {
    $this->expectException(InvalidConfigurationException::class);
    $this->expectExceptionMessage($message);

    self::process([$config]);
  }

  /**
   * testMergeStyleAxes
   * Key by key: a partial axis keeps the other keys of the default axis.
   *
   * @return void
   */
  public function testMergeStyleAxes(): void
  {
    self::assertSame(Configuration::DEFAULT_STYLE_AXES, Configuration::mergeStyleAxes([]));

    $axes = Configuration::mergeStyleAxes([
      'align' => ['values' => ['start', 'end']],
      'color' => ['responsive' => true],
      'size' => ['enabled' => false],
      'shadow' => ['values' => ['soft']],
      'border' => ['enabled' => false],
    ]);

    self::assertSame(['enabled' => true, 'responsive' => true, 'values' => ['start', 'end']], $axes['align']);
    self::assertSame(['enabled' => true, 'responsive' => true, 'values' => ['primary', 'secondary', 'tertiary']], $axes['color'], 'Without values: the default values.');
    self::assertArrayNotHasKey('size', $axes);
    self::assertSame(['enabled' => true, 'responsive' => false, 'values' => ['soft']], $axes['shadow']);
    self::assertArrayNotHasKey('border', $axes, 'A new axis disabled is not added.');
  }

  /**
   * @return iterable<string, array{array<string, array<string, mixed>>}>
   */
  public static function axesWithoutValues(): iterable
  {
    yield 'new axis without values' => [['border' => []]];
    yield 'new axis enabled without values' => [['border' => ['enabled' => true, 'responsive' => true]]];
  }

  /**
   * testAnEnabledAxisWithoutValuesIsRefusedByTheMerge
   *
   * @param array<string, array<string, mixed>> $axes
   *
   * @return void
   */
  #[DataProvider('axesWithoutValues')]
  public function testAnEnabledAxisWithoutValuesIsRefusedByTheMerge(array $axes): void
  {
    $this->expectException(InvalidConfigurationException::class);
    $this->expectExceptionMessage('The style axis "border" of "austral_content_block.style_axes" has no values: give its values, or "enabled: false" to remove it.');

    Configuration::mergeStyleAxes($axes);
  }

  /**
   * testExplicitEmptyValuesAreRefusedOnAnEnabledAxis
   * "values: []" written by the project is refused, unless the axis is removed with "enabled: false".
   *
   * @return void
   */
  public function testExplicitEmptyValuesAreRefusedOnAnEnabledAxis(): void
  {
    $axes = self::process([['style_axes' => ['align' => ['enabled' => false, 'values' => []], 'border' => ['enabled' => false, 'values' => []]]]])['style_axes'];
    self::assertArrayNotHasKey('align', $axes);
    self::assertArrayNotHasKey('border', $axes);
    self::assertSame(['color' => ['values' => [], 'enabled' => false]], Configuration::checkExplicitValues(['color' => ['values' => [], 'enabled' => false]]));
    self::assertSame(['color' => ['responsive' => true]], Configuration::checkExplicitValues(['color' => ['responsive' => true]]), 'Without values: the default ones.');

    foreach ([['align' => ['values' => []]], ['align' => ['enabled' => true, 'values' => []]], ['border' => ['values' => []]]] as $config)
    {
      try
      {
        self::process([['style_axes' => $config]]);
        self::fail('Empty values are refused: '.json_encode($config));
      }
      catch (InvalidConfigurationException $exception)
      {
        self::assertStringContainsString(\sprintf('The style axis "%s" of "austral_content_block.style_axes" has no values', array_key_first($config)), $exception->getMessage());
      }
    }
  }

  /**
   * testANewAxisWithoutValuesIsRefused
   *
   * @return void
   */
  public function testANewAxisWithoutValuesIsRefused(): void
  {
    $this->expectException(InvalidConfigurationException::class);
    $this->expectExceptionMessage('The style axis "border" of "austral_content_block.style_axes" has no values');

    self::process([['style_axes' => ['border' => ['responsive' => true]]]]);
  }

  /**
   * testTheWysiwygSanitizer
   *
   * @return void
   */
  public function testTheWysiwygSanitizer(): void
  {
    $config = self::process([['wysiwyg' => ['sanitizer' => 'html_sanitizer.sanitizer.app']]]);

    self::assertSame('html_sanitizer.sanitizer.app', $config['wysiwyg']['sanitizer']);
    self::assertArrayNotHasKey('links', $config);
  }

  /**
   * testTheTemplateNamespaces
   * The namespaces allowed in the templates of the components: the one of the bundle always.
   *
   * @return void
   */
  public function testTheTemplateNamespaces(): void
  {
    self::assertSame(['AustralContentBlock', 'App'], self::process([['template_namespaces' => ['@App']]])['template_namespaces'], 'Without "@".');
    self::assertSame(['AustralContentBlock', 'App', 'Design'], self::process([['template_namespaces' => ['App', 'AustralContentBlock']], ['template_namespaces' => ['Design', 'App']]])['template_namespaces'], 'Once each.');
    self::assertSame(['AustralContentBlock'], self::process([['template_namespaces' => []]])['template_namespaces']);
  }

  /**
   * testTheNamesAndTheHosts
   *
   * @return void
   */
  public function testTheNamesAndTheHosts(): void
  {
    self::assertTrue(Configuration::isValidNames(['web' => [], 'mobile-app' => [], 'a_1' => []]));
    self::assertTrue(Configuration::isValidNames([]));
    self::assertFalse(Configuration::isValidNames(['web', 'email']), 'A list has no name.');
    self::assertFalse(Configuration::isValidNames(['-web' => []]));
    self::assertFalse(Configuration::isValidNames(["web\n" => []]));
    self::assertFalse(Configuration::isValidHosts(["www.youtube.com\n"]));
    self::assertTrue(Configuration::isValidHosts(['www.youtube.com', 'a.b.co']));
    self::assertTrue(Configuration::isValidHosts([]));
    self::assertFalse(Configuration::isValidHosts([12]));
    self::assertFalse(Configuration::isValidHosts(['-bad.example.com']));
  }

  /**
   * process
   *
   * @param array<int, array<string, mixed>> $configs
   *
   * @return array<string, mixed>
   */
  private static function process(array $configs): array
  {
    return new Processor()->processConfiguration(new Configuration(), $configs);
  }
}
