# Changelog draft: 1.0.0 (English)

Draft of the entry for `CHANGELOG_en-GB.md` for the first Shopware Store release. At release time,
put it at the top of the changelog (see [release-checklist.md](release-checklist.md)).

```markdown
# 1.0.0

* First Shopware Store release for Shopware 6.6 and 6.7 (self-hosted and PaaS)
* Connections: one or more ActiveCampaign accounts, assigned per sales channel, with connection test and encrypted API keys
* Contacts and lists: customers and newsletter recipients with consent from Shopware's double opt-in, list mappings, default list, guest option, delete or anonymise on delete
* Newsletter topics: customers manage their lists in the account, at registration and at checkout; also through the Store API
* Field mapping with transformations, preview and field creation; tags from Rule Builder rules and events
* E-commerce DeepData: customers and orders with refunds and cancellations, historical import without automations, abandoned carts with recovery link
* Product catalog for product blocks and recommendations in e-mails
* Site and event tracking only after cookie consent, server-side events, custom events and a bridge for consent tools
* Two-way sync with webhooks: unsubscribes, subscribes, field and tag changes and bounces
* CMS forms: native and embedded ActiveCampaign forms in Shopping Experiences with consent and double opt-in, also headless
* Flow Builder actions and triggers, Rule Builder conditions on tags, lists, bounces and scores
* CRM: deals with stage rules, accounts, notes and tasks; custom objects for wishlists and reviews
* Reports for campaigns, automations, goals and e-commerce revenue with campaign attribution
* Dashboard, sync records, event log, outage alerts, health check and console commands
* Privacy: data export and erasure per customer, retention settings, masked logs
```
