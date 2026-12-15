<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Contact\ChannelConsent\Validation;

use Mvx\ActiveCampaign\Contact\Phone\PhoneNormalizer;
use Symfony\Component\Validator\Constraint;
use Symfony\Component\Validator\ConstraintValidator;
use Symfony\Component\Validator\Exception\UnexpectedTypeException;

final class E164PhoneValidator extends ConstraintValidator
{
    public function __construct(
        private readonly PhoneNormalizer $normalizer,
    ) {
    }

    public function validate(mixed $value, Constraint $constraint): void
    {
        if (!$constraint instanceof E164Phone) {
            throw new UnexpectedTypeException($constraint, E164Phone::class);
        }
        $phone = \is_string($value) && trim($value) !== '' ? $value : $constraint->fallback;
        if ($this->normalizer->normalize($phone, $constraint->country) === null) {
            $this->context->buildViolation($constraint->message)
                ->setCode(E164Phone::INVALID)
                ->addViolation();
        }
    }
}
