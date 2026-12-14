# Architecture

The integration is a Shopware 6 **plugin** (not an app). Only a plugin can use the DAL, entity
indexers, event subscribers, Flow Builder and Rule Builder extensions and the message queue inside
the shop process, which lets data flow directly from the shop to ActiveCampaign without a
middleware server. Target platforms are self-hosted and PaaS shops; Shopware SaaS is not supported.

All calls to ActiveCampaign are asynchronous (message queue).

## Layers

Root namespace `Mvx\ActiveCampaign\` maps to `src/`; the namespace always equals the directory.
Only layers that contain code exist as directories. Planned layers:

| Namespace     | Responsibility                                                              |
|---------------|-----------------------------------------------------------------------------|
| `Api`         | HTTP client for the ActiveCampaign API v3, request/response objects, errors |
| `Sync`        | Synchronisation use cases and message handlers (queue)                       |
| `Mapping`     | Mapping of Shopware entities to ActiveCampaign payloads                     |
| `Indexer`     | Entity indexers that detect changes and dispatch sync messages              |
| `Subscriber`  | Event subscribers that dispatch sync messages                                |
| `Flow`        | Flow Builder actions                                                         |
| `Rule`        | Rule Builder conditions                                                      |
| `Cms`         | CMS elements (forms)                                                         |
| `Admin`       | Administration API controllers                                               |
| `Storefront`  | Storefront controllers, page extensions and tracking                        |
| `StoreApi`    | Store API routes                                                             |
| `Command`     | Console commands                                                             |
| `Config`      | Module flags and plugin configuration access                                |
| `Lifecycle`   | Install, update and uninstall logic                                         |
| `Migration`   | Database migrations                                                          |

Present in 0.1.0: `Admin`, `Command`, `Config`, `Lifecycle`.

### Dependency direction

```
Subscriber, Indexer, Flow, Rule, Cms ──► Sync ──► Api
                                          └────► Mapping
Admin, Storefront, StoreApi, Command ──► Sync, Config
```

- `Api` depends on nothing else in the plugin; `Mapping` depends only on Shopware entities.
- Nothing depends on `Admin`, `Storefront` or `StoreApi`; they are entry points only.
- Every layer may read `Config`.

## Module flags

Every feature module (`Config\Module`) has a global boolean flag in the plugin configuration
(`MvxActiveCampaign.config.<module>`). The flag is a kill switch: when it is off, the module does
nothing. Values can be overridden per sales channel. Later tasks combine the flag with settings of
the individual ActiveCampaign connection. Only `contacts` is enabled by default.

## Service configuration

`src/Resources/config/services.php` autowires and autoconfigures every class under `src/` except
`Resources`, `Migration`, `Lifecycle` and the plugin class. Commands register via `#[AsCommand]`,
message handlers via `#[AsMessageHandler]`. Shopware tags (entity definitions, entity indexers,
scheduled tasks) are added explicitly by the code that introduces them. Routes are imported from
controller attributes in `src/Resources/config/routes.php`. No XML service or route files are used.

## Lifecycle

- **Install / update**: Shopware writes the defaults from `config.xml`; migrations run automatically.
- **Uninstall with "keep user data"**: nothing is removed.
- **Full uninstall**: Shopware removes the plugin migrations and the configuration keys from
  `config.xml`; the plugin then runs its uninstall cleaner chain.

### Uninstall cleaners

During uninstall the plugin is already deactivated, so its own services are not in the container.
`Lifecycle\Uninstall\UninstallCleanerFactory` therefore builds all cleaners by hand from public core
services; it is the single place to register a new cleaner.

Cleaners run by descending priority:

| Priority | Kind   | Behaviour on failure            | Examples                                         |
|----------|--------|---------------------------------|--------------------------------------------------|
| >= 100   | remote | logged, uninstall continues     | remove webhooks registered in ActiveCampaign     |
| <= 0     | local  | uninstall aborts                | scheduled tasks, system config, message queue, tables |

Remote cleaners run first, while credentials and local data still exist.

Current local cleaners: `ScheduledTaskCleaner` (`scheduled_task` rows in the plugin namespace),
`SystemConfigCleaner` (every key `MvxActiveCampaign.%`, also keys written by code) and
`DropTablesCleaner` (tables in `PluginTables::ALL`).

### Tables

Plugin tables use the prefix `activecampaign_`. Every table created by a migration must be listed
explicitly in `Lifecycle\Uninstall\PluginTables::ALL`, child tables first; there is no wildcard
drop. A unit test fails if a migration creates a table that is missing from the list.
