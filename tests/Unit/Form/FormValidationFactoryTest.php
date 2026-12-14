<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Tests\Unit\Form;

use Mvx\ActiveCampaign\Form\Definition\FormConfig;
use Mvx\ActiveCampaign\Form\Definition\FormFieldDefinition;
use Mvx\ActiveCampaign\Form\Definition\FormFieldType;
use Mvx\ActiveCampaign\Form\Definition\FormVisibility;
use Mvx\ActiveCampaign\Form\Validation\FormValidationFactory;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Shopware\Core\Framework\Validation\DataValidator;
use Shopware\Core\Framework\Validation\Exception\ConstraintViolationException;
use Symfony\Component\Validator\Validation;

#[CoversClass(FormValidationFactory::class)]
final class FormValidationFactoryTest extends TestCase
{
    public function testValidDataPasses(): void
    {
        static::assertSame([], $this->violations([
            'fields' => ['email' => 'a@example.com', 'firstName' => 'Ann', 'field:1' => 'm', 'field:2' => ['x', 'y'], 'field:3' => '2026-01-31', 'field:4' => str_repeat('a', 2000)],
            'consent' => true,
        ]));
        static::assertSame([], $this->violations(['fields' => ['email' => 'a@example.com', 'firstName' => 'Ann'], 'consent' => true]), 'optional fields may be missing');
    }

    public function testEveryRuleReportsAtItsField(): void
    {
        $violations = $this->violations([
            'fields' => ['email' => 'nope', 'field:1' => 'xl', 'field:2' => ['x', 'evil'], 'field:3' => '31.01.2026', 'field:4' => str_repeat('a', 2001)],
            'consent' => false,
        ]);

        static::assertSame(['/consent', '/fields/email', '/fields/field:1', '/fields/field:2', '/fields/field:3', '/fields/field:4', '/fields/firstName'], $violations);
    }

    public function testConsentIsOnlyRequiredWhenConfigured(): void
    {
        static::assertSame([], $this->violations(['fields' => ['email' => 'a@example.com', 'firstName' => 'A']], false));
    }

    /**
     * @param array<string, mixed> $data
     *
     * @return list<string> sorted property paths of the violations
     */
    private function violations(array $data, bool $consent = true): array
    {
        $config = new FormConfig('slot', 'mvx-ac-form', 'connection', [
            new FormFieldDefinition('email', FormFieldType::Email, 'E-mail', required: true),
            new FormFieldDefinition('firstName', FormFieldType::Text, 'First name', required: true),
            new FormFieldDefinition('field:1', FormFieldType::Select, 'Size', options: ['s' => 'S', 'm' => 'M']),
            new FormFieldDefinition('field:2', FormFieldType::Checkbox, 'Topics', options: ['x' => 'X', 'y' => 'Y']),
            new FormFieldDefinition('field:3', FormFieldType::Date, 'Birthday'),
            new FormFieldDefinition('field:4', FormFieldType::Textarea, 'Note'),
        ], $consent ? 3 : null, [], null, $consent, '', '', '', '', FormVisibility::All);

        try {
            (new DataValidator(Validation::createValidator()))->validate($data, FormValidationFactory::create($config));
        } catch (ConstraintViolationException $e) {
            $paths = [];
            foreach ($e->getViolations() as $violation) {
                $paths[] = $violation->getPropertyPath();
            }
            $paths = array_values(array_unique($paths));
            sort($paths);

            return $paths;
        }

        return [];
    }
}
