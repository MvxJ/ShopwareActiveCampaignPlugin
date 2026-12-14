<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Flow\Validation;

use Doctrine\DBAL\Connection;
use Mvx\ActiveCampaign\Flow\Config\FlowActionConfig;
use Mvx\ActiveCampaign\Flow\FlowActionType;
use Shopware\Core\Content\Flow\Aggregate\FlowSequence\FlowSequenceDefinition;
use Shopware\Core\Framework\DataAbstractionLayer\Write\Command\DeleteCommand;
use Shopware\Core\Framework\DataAbstractionLayer\Write\Command\WriteCommand;
use Shopware\Core\Framework\DataAbstractionLayer\Write\Validation\PreWriteValidationEvent;
use Shopware\Core\Framework\Uuid\Uuid;
use Shopware\Core\Framework\Validation\WriteConstraintViolationException;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\Validator\ConstraintViolation;
use Symfony\Component\Validator\ConstraintViolationList;

/**
 * Validates the config of the plugin's flow actions on every write of flow_sequence (administration,
 * Admin API, imports): required keys, tag and event names and an existing connection. Remote ids are
 * not checked (they may change in ActiveCampaign; the queue handler copes with unknown ids).
 */
final readonly class FlowSequenceConfigValidator implements EventSubscriberInterface
{
    public function __construct(
        private Connection $connection,
    ) {
    }

    public static function getSubscribedEvents(): array
    {
        return [PreWriteValidationEvent::class => 'validate'];
    }

    public function validate(PreWriteValidationEvent $event): void
    {
        foreach ($event->getCommandsForEntity(FlowSequenceDefinition::ENTITY_NAME) as $command) {
            if ($command instanceof DeleteCommand) {
                continue;
            }
            $payload = $command->getPayload();
            if (!\array_key_exists('action_name', $payload) && !\array_key_exists('config', $payload)) {
                continue;
            }
            $actionName = \array_key_exists('action_name', $payload) ? $payload['action_name'] : $this->stored($command, 'action_name');
            $type = \is_string($actionName) ? FlowActionType::fromActionName($actionName) : null;
            if ($type === null) {
                continue;
            }
            $config = \array_key_exists('config', $payload) ? $payload['config'] : $this->stored($command, 'config');
            $config = \is_string($config) ? json_decode($config, true) : $config;

            $violations = new ConstraintViolationList();
            ['config' => $normalized, 'errors' => $errors] = FlowActionConfig::normalize($type, \is_array($config) ? $config : []);
            foreach ($errors as $error) {
                [$key, $message] = explode(': ', $error, 2) + [1 => $error];
                $violations->add(new ConstraintViolation($message, $message, [], null, '/config/' . $key, null));
            }
            $connectionId = $normalized['connectionId'] ?? null;
            if (\is_string($connectionId) && Uuid::isValid($connectionId) && !$this->connectionExists($connectionId)) {
                $violations->add(new ConstraintViolation('Unknown connection.', 'Unknown connection.', [], null, '/config/connectionId', $connectionId));
            }

            if ($violations->count() > 0) {
                $event->getExceptions()->add(new WriteConstraintViolationException($violations, $command->getPath()));
            }
        }
    }

    private function stored(WriteCommand $command, string $column): mixed
    {
        $id = $command->getPrimaryKey()['id'] ?? null;
        if (!\is_string($id)) {
            return null;
        }
        $value = $this->connection->fetchOne('SELECT `' . $column . '` FROM `flow_sequence` WHERE `id` = ?', [$id]);

        return $value === false ? null : $value;
    }

    private function connectionExists(string $connectionId): bool
    {
        return $this->connection->fetchOne('SELECT 1 FROM `activecampaign_connection` WHERE `id` = ?', [Uuid::fromHexToBytes($connectionId)]) !== false;
    }
}
