import { registerConditions } from './conditions';
import './mvx-ac-condition-list';
import './mvx-ac-condition-score';

Shopware.Application.addServiceProviderDecorator('ruleConditionDataProviderService', registerConditions);
