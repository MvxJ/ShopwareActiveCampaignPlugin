# Troubleshooting

| Symptom | Cause | Fix |
|---|---|---|
| "ActiveCampaign rejected the API key" when saving | Wrong key, or the key of another user was revoked | Copy the key again from *Settings > Developer* in ActiveCampaign |
| "Invalid API URL" | The application address (`*.activehosted.com`) was entered | Use the API URL from *Settings > Developer* (`https://<account>.api-us1.com`) |
| Connection status *Invalid credentials* | ActiveCampaign rejected the key during sync (401/403) | Enter a valid key and test; syncing resumes automatically |
| Connection status *API key unreadable* | `APP_SECRET` or `MVX_ACTIVE_CAMPAIGN_SECRET_KEY` changed (server move, restored backup) | Enter the API key again; keep the variable identical on all servers |
| Nothing reaches ActiveCampaign, records stay *pending* | No message worker consumes the plugin queues | Start `messenger:consume ... activecampaign activecampaign_bulk` and `scheduled-task:run` ([Installation](01-installation.md#message-worker-and-scheduled-tasks)) |
| Dashboard shows a *rate limit pause* | ActiveCampaign answered 429 (5 requests per second per account) | Nothing to do: the plugin waits and continues. Large imports simply take longer |
| Records *skipped* with `no_consent` | The contact has no newsletter consent for a consent list | Expected. The customer must subscribe (double opt-in) |
| Records *skipped* with `erased` | The address was erased or deleted before | Expected. It is sent again after a new registration or consent |
| Records *failed* with 402 or 403 for DeepData, CRM or custom objects | The ActiveCampaign plan does not include the feature | Upgrade the plan or switch the module off; then run the connection test |
| Webhook card warns about the URL | The shop is not reachable over https on port 443 | Set *Webhook base URL* to the public https address |
| Webhook deliveries are rejected (403 in the log) | Token rotated or URL changed by a proxy | Choose *Register now*; let `POST /api/mvx-active-campaign/webhook/*` through the proxy |
| Admin login fails on a test shop after installing | The test image's `APP_SECRET` is too short for Shopware 6.7 | Set a 64 character `APP_SECRET` in `.env.local` (`openssl rand -hex 32`) |
| Tracking does not start | Cookie *ActiveCampaign* not accepted, tracking account id or event key missing, module off on the connection | Accept the cookie in the storefront, check the *Site and event tracking* card, run the tracking setup |
| Embedded form shows a placeholder | The visitor has not allowed the cookie *ActiveCampaign forms* | Expected. Use a native form if it must always be visible |
| Changed mappings have no effect on existing contacts | Contacts are only sent when they change | Choose *Synchronise contacts* on the mapping page |
| Rule Builder condition does not match | No stored ActiveCampaign data for the customer yet, or webhooks off | Switch webhooks on; data arrives after the next login or within an hour |
| Tracking or a form element does not appear right after the setup | A reverse proxy or CDN in front of the shop still serves old pages (Shopware's own HTTP cache is cleared automatically when you change the plugin configuration or a connection) | Purge the proxy or CDN cache; if it persists, clear the cache in *Settings > Caches & indexes* |

Still stuck? Look at *Marketing > ActiveCampaign > Event log*, run `bin/console
mvx-active-campaign:status` and contact support with the output (it contains no personal data).

Next: [FAQ](15-faq.md)
