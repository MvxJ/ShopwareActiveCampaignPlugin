# 0.8.0

* Contacts and lists: customers and newsletter recipients are synchronised as ActiveCampaign contacts (one contact per e-mail address) with their list statuses from the list mappings per sales channel, language and customer group, newsletter consent from Shopware's double opt-in (no list before the confirmation, unsubscribed on opt-out), list mappings that may add customers without consent only when explicitly allowed, e-mail changes that update the contact or merge it into the owner of the new address, optional guest contacts without lists, a note with the customer link, deletion of the contact when its last Shopware record is deleted, historical import through the bulk import and a contact import card with failed rows and retry in the administration

# 0.7.0

* Business events: customer registration, customer group decisions, newsletter subscription, confirmation and unsubscription, order placed and order, payment and delivery state changes queue the affected records right away on the live lane without duplicate messages, each event can be switched off per connection, and the ActiveCampaign ids of deleted records are captured before the delete

# 0.6.0

* Entity indexers for contacts, orders and products: changed records are queued with one message per real change and none for unchanged saves, drafts or disabled channels, imports and the Sync API are indexed in batches on the bulk lane, full historical synchronisation with `dal:refresh:index` and from the administration, customer order statistics for payloads
* Sync state dates are stored in UTC regardless of the PHP and database time zone

# 0.5.0

* Queue and sync engine: own Messenger transports for live and bulk syncs, debounced and coalesced changes, payload builders and writers per record type with an event to change payloads, retries with backoff by a scheduled task, bulk import lane, metadata refresh and pruning tasks, and removal of queued messages on uninstall

# 0.4.0

* Sync data model: sync state per record, connection and ActiveCampaign object with change detection by payload hash, field, list and tag mappings per connection, and the sync state of customers, newsletter recipients, orders and products in the Admin API

# 0.3.0

* ActiveCampaign connections per sales channel: several accounts, encrypted API keys, connection test on save, DeepData connection, module switches and removal of the ActiveCampaign data on delete

# 0.2.0

* ActiveCampaign API client: v3 REST and Ecom GraphQL, shared rate limiter, retries, typed errors, masked logging and connection test

# 0.1.0

* Initial plugin skeleton: lifecycle with full uninstall cleanup, module feature flags, status page and CI
