<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Form\Validation;

use Mvx\ActiveCampaign\Form\Definition\FormConfig;
use Mvx\ActiveCampaign\Form\Definition\FormFieldDefinition;
use Mvx\ActiveCampaign\Form\Definition\FormFieldType;
use Shopware\Core\Framework\Validation\DataValidationDefinition;
use Symfony\Component\Validator\Constraint;
use Symfony\Component\Validator\Constraints\All;
use Symfony\Component\Validator\Constraints\Choice;
use Symfony\Component\Validator\Constraints\Date;
use Symfony\Component\Validator\Constraints\Email;
use Symfony\Component\Validator\Constraints\IsTrue;
use Symfony\Component\Validator\Constraints\Length;
use Symfony\Component\Validator\Constraints\NotBlank;
use Symfony\Component\Validator\Constraints\Type;

/**
 * Validation of a form submit, built from the server-side field definitions: required fields, the
 * e-mail format, lengths, the option whitelist of choice fields, the date format and the consent.
 * Violations carry the pointers /fields/<target> and /consent.
 */
final class FormValidationFactory
{
    public const NAME = 'mvx_active_campaign.form.submit';

    private function __construct()
    {
    }

    public static function create(FormConfig $config): DataValidationDefinition
    {
        $fields = new DataValidationDefinition(self::NAME . '.fields');
        foreach ($config->fields as $field) {
            $fields->add($field->target, ...self::constraints($field));
        }

        $definition = (new DataValidationDefinition(self::NAME))->addSub('fields', $fields);
        if ($config->consentRequired) {
            $definition->add('consent', new IsTrue());
        }

        return $definition;
    }

    /**
     * @return list<Constraint>
     */
    private static function constraints(FormFieldDefinition $field): array
    {
        $constraints = $field->required ? [new NotBlank()] : [];
        $options = array_map(strval(...), array_keys($field->options));

        return match ($field->type) {
            FormFieldType::Email => [...$constraints, new Type('string'), new Email(mode: Email::VALIDATION_MODE_HTML5), new Length(max: 255)],
            FormFieldType::Checkbox => [...$constraints, new Type('array'), new All(constraints: [new Type('string'), new Choice(choices: $options)])],
            FormFieldType::Select, FormFieldType::Radio => [...$constraints, new Type('string'), new Choice(choices: $options)],
            FormFieldType::Date => [...$constraints, new Type('string'), new Date()],
            default => [...$constraints, new Type('string'), new Length(max: $field->type->maxLength())],
        };
    }
}
