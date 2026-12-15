# FAQ

**Does the plugin work with Shopware SaaS?**
No. It needs a message worker, scheduled tasks and its own database tables, which only self-hosted
shops and Shopware PaaS offer.

**Does it slow down my storefront or checkout?**
No. Nothing is sent to ActiveCampaign during a page view or checkout; changes are queued and sent by
the worker. Rule Builder conditions read stored data only.

**Can I connect several ActiveCampaign accounts?**
Yes. Create one connection per account and assign the sales channels. A sales channel belongs to one
connection.

**Will existing customers and orders be imported?**
Yes, with a full synchronisation (*Sync* tab) and *Import historical orders*. Historical orders start
no automations.

**Will the plugin send double opt-in mails twice?**
No. Shopware sends its own confirmation mail; the plugin never sends a second one.

**What happens to tags I added by hand in ActiveCampaign?**
They stay. The plugin only removes tags it added itself.

**Does the plugin delete anything in ActiveCampaign?**
Only what it is set up to: contacts of deleted customers (delete mode), DeepData orders and customers
of deleted records, its webhooks, and the DeepData connection when you delete a connection. Lists,
fields, deals, schemas and tracking domains are never deleted.

**Is personal data sent to the plugin vendor?**
No. Data goes directly from your shop to ActiveCampaign.

**Which languages does the administration support?**
English, German and Polish.

Next: [Uninstalling](16-uninstall.md)
