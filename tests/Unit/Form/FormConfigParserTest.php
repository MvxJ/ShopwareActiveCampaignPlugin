<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Tests\Unit\Form;

use Mvx\ActiveCampaign\Api\Resource\Field\FieldType;
use Mvx\ActiveCampaign\Form\Definition\FormConfigParser;
use Mvx\ActiveCampaign\Form\Definition\FormFieldType;
use Mvx\ActiveCampaign\Form\Definition\FormVisibility;
use Mvx\ActiveCampaign\Mapping\Field\Remote\RemoteField;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(FormConfigParser::class)]
final class FormConfigParserTest extends TestCase
{
    private const CONNECTION = '0190aaaa000070008000000000000001';

    public function testParsesTheSlotConfig(): void
    {
        $config = FormConfigParser::parse('slot', 'mvx-ac-form', self::config([
            'fields' => [
                ['target' => 'firstName', 'label' => ' First ', 'required' => true, 'width' => 'half'],
                ['target' => 'email', 'label' => 'Mail', 'width' => 'bogus'],
                ['target' => 'field:7', 'label' => 'Size'],
                ['target' => 'field:8'],
                ['target' => 'field:99'],
                ['target' => 'unknown'],
                ['target' => 'firstName'],
            ],
            'listId' => '3',
            'tags' => [' a ', 'A', '', 'b'],
            'automationId' => 'x',
            'visibility' => 'guests',
        ]), [
            7 => new RemoteField(7, 'Size', FieldType::Dropdown, 'SIZE', ['s' => 'Small', 'm' => 'Medium']),
            8 => new RemoteField(8, 'Hidden', FieldType::Hidden, 'HIDDEN'),
        ]);

        static::assertNotNull($config);
        static::assertSame(self::CONNECTION, $config->connectionId);
        static::assertSame(['email', 'firstName', 'field:7'], array_map(static fn ($field) => $field->target, $config->fields), 'e-mail first, unknown and hidden fields dropped, no duplicates');
        static::assertTrue($config->fields[0]->required);
        static::assertSame('full', $config->fields[0]->width);
        static::assertSame('First', $config->fields[1]->label);
        static::assertSame('half', $config->fields[1]->width);
        static::assertSame(FormFieldType::Select, $config->fields[2]->type);
        static::assertSame(['s' => 'Small', 'm' => 'Medium'], $config->fields[2]->options);
        static::assertSame(3, $config->listId);
        static::assertSame(['a', 'b'], $config->tags);
        static::assertNull($config->automationId);
        static::assertTrue($config->consentRequired, 'a list always needs the consent');
        static::assertSame(FormVisibility::Guests, $config->visibility);
    }

    public function testDefaultsAndConsent(): void
    {
        $config = FormConfigParser::parse('slot', 'mvx-ac-newsletter', self::config(['consent' => false]), []);

        static::assertNotNull($config);
        static::assertSame(['email'], array_map(static fn ($field) => $field->target, $config->fields));
        static::assertFalse($config->consentRequired, 'no list and the checkbox switched off');
        static::assertSame(FormVisibility::All, $config->visibility);

        static::assertTrue(FormConfigParser::parse('slot', 'mvx-ac-form', self::config([]), [])?->consentRequired, 'on by default');
    }

    public function testWithoutAValidConnectionThereIsNoForm(): void
    {
        static::assertNull(FormConfigParser::parse('slot', 'mvx-ac-form', [], []));
        static::assertNull(FormConfigParser::parse('slot', 'mvx-ac-form', ['connectionId' => ['value' => 'nope']], []));
    }

    /**
     * @param array<string, mixed> $values
     *
     * @return array<string, array{source: string, value: mixed}>
     */
    private static function config(array $values): array
    {
        $config = [];
        foreach (['connectionId' => self::CONNECTION] + $values as $name => $value) {
            $config[$name] = ['source' => 'static', 'value' => $value];
        }

        return $config;
    }
}
