<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Api\ConnectionTest;

final readonly class ConnectionTestResult
{
    /**
     * @param array<string, FeatureAvailability> $features AccountFeature value => availability
     */
    public function __construct(
        public bool $successful,
        public ?string $accountName = null,
        public ?string $accountUrl = null,
        public ?string $userEmail = null,
        public array $features = [],
        public ?string $errorCode = null,
        public ?string $errorMessage = null,
    ) {
    }

    public static function failed(string $errorCode, string $errorMessage): self
    {
        return new self(false, errorCode: $errorCode, errorMessage: $errorMessage);
    }

    public function feature(AccountFeature $feature): FeatureAvailability
    {
        return $this->features[$feature->value] ?? FeatureAvailability::Unknown;
    }

    /**
     * @return array{successful: bool, accountName: ?string, accountUrl: ?string, userEmail: ?string, features: array<string, string>, errorCode: ?string, errorMessage: ?string}
     */
    public function toArray(): array
    {
        return [
            'successful' => $this->successful,
            'accountName' => $this->accountName,
            'accountUrl' => $this->accountUrl,
            'userEmail' => $this->userEmail,
            'features' => array_map(static fn (FeatureAvailability $availability): string => $availability->value, $this->features),
            'errorCode' => $this->errorCode,
            'errorMessage' => $this->errorMessage,
        ];
    }
}
