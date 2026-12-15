# App variant proof of concept

Throwaway proof of concept for [the App variant spike](../../docs/developer/app-variant-spike.md).
It is not part of the plugin: `spike/` is excluded from the plugin zip (`.shopware-extension.yml`,
`.gitattributes`) and from the plugin's PHPStan, ECS and Composer autoload.

- `MvxActiveCampaignApp/manifest.xml`: registration, Admin API permissions (read customer, order,
  newsletter recipient), webhooks `customer.written`, `checkout.order.placed`, `app.deleted`, an
  action button on the customer detail page and an admin module under *Marketing*.
- `server/index.php`: plain PHP app server without dependencies. It answers the registration
  handshake, stores the shop secret and the Admin API credentials per shop in a JSON file, verifies
  the signature of webhooks, the action button and the admin module request, and logs them. It never
  calls ActiveCampaign.

## Run against a throwaway shop

Only against a disposable container, never against a shop with data.

```bash
php -S 0.0.0.0:8080 spike/app/server/index.php      # APP_URL, APP_SECRET, APP_DATA_DIR are optional
docker run -d --name mvx-ac-app-spike -p 18431:80 dockware/shopware:6.7.17.0
docker cp spike/app/MvxActiveCampaignApp mvx-ac-app-spike:/var/www/html/custom/apps/MvxActiveCampaignApp
docker exec -u root mvx-ac-app-spike chown -R www-data:www-data /var/www/html/custom/apps
docker exec mvx-ac-app-spike bin/console app:install --activate MvxActiveCampaignApp
# change a customer in the administration (http://localhost:18431/admin) and watch the server log
docker rm -f -v mvx-ac-app-spike
```

The manifest points to `http://host.docker.internal:8080`. The development secret in `<setup>` is
allowed only for local shops; the validation ignore in `MvxActiveCampaignApp/.shopware-extension.yml`
covers it.

## Validate

```bash
shopware-cli extension validate --store-compliance spike/app/MvxActiveCampaignApp
```
