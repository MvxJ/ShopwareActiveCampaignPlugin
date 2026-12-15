# ActiveCampaign integration for Shopware 6

Shopware 6 plugin that connects a shop directly with ActiveCampaign: contacts and lists,
custom fields, tags, e-commerce DeepData, product catalog, site and event tracking,
webhooks, CMS forms, Flow Builder and Rule Builder integration.

Status: in development. See [docs/architecture.md](docs/developer/architecture.md) for the structure.

## Requirements

- Shopware 6.6 or 6.7 (self-hosted or PaaS)
- PHP 8.2 or newer
- For development: Composer 2, Node.js 22+, Docker, [shopware-cli](https://developer.shopware.com/docs/products/tools/cli/)

## Installation

Copy or clone the plugin to `custom/plugins/MvxActiveCampaign` of the shop, then:

```bash
bin/console plugin:refresh
bin/console plugin:install --activate MvxActiveCampaign
bin/console cache:clear
```

Configuration: *Extensions > My extensions > ActiveCampaign Integration > Configure*.
The module is under *Marketing > ActiveCampaign* (also linked from *Settings > Extensions*), see
[Administration](docs/developer/reference.md#administration); on the command line see [Command line](docs/developer/cli.md#command-line):

```bash
bin/console mvx-active-campaign:status [--sales-channel=<id>] [--connection=<id>] [--format=json]
```


The module reference is in [docs/developer/reference.md](docs/developer/reference.md), the command
line and monitoring in [docs/developer/cli.md](docs/developer/cli.md) and the development setup in
[docs/developer/development.md](docs/developer/development.md).
