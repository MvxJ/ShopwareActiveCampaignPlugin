<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\IntegrationMigration\Run;

/**
 * Steps of a run in their order. Each step works in pages and keeps its cursor in the run, so a
 * run continues where it stopped.
 */
enum MigrationPhase: string
{
    case Contacts = 'contacts';
    case OptOuts = 'opt_outs';
    case Customers = 'customers';
    case Orders = 'orders';
    case Fields = 'fields';
    case Summary = 'summary';
    case ApplyConnection = 'apply_connection';
    case ApplyItems = 'apply_items';
    case ApplyFields = 'apply_fields';

    /**
     * The step after this one for the mode; null after the last step of the dry run or the apply.
     */
    public function next(MigrationMode $mode): ?self
    {
        $order = [self::Contacts, self::OptOuts, self::Customers, self::Orders, self::Fields, self::Summary];
        $apply = [self::ApplyConnection, self::ApplyItems, self::ApplyFields];
        $steps = \in_array($this, $apply, true) ? $apply : $order;
        $index = array_search($this, $steps, true);
        foreach (\array_slice($steps, $index === false ? \count($steps) : $index + 1) as $step) {
            if ($step->appliesTo($mode)) {
                return $step;
            }
        }

        return null;
    }

    public function appliesTo(MigrationMode $mode): bool
    {
        return match ($this) {
            self::Customers => $mode === MigrationMode::Adopt,
            self::Orders => $mode->needsLegacyConnection(),
            default => true,
        };
    }
}
