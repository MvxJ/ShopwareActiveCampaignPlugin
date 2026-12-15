# Migration from another integration

> **Admin path**: connection > *Sync* tab > *Migration from another integration*
> **ActiveCampaign plan**: every plan (DeepData modes: plan with e-commerce)
> **Command line**: `mvx-active-campaign:migration:*` (see the [developer documentation](../../developer/cli.md#command-line))

When your shop used another ActiveCampaign integration before (for example Mothership, Automation
People or ActiveCampaign's own app), the account already holds contacts, e-commerce customers, orders
and fields. The migration links them with your Shopware records, so the plugin **updates** them instead
of creating duplicates, and the automations that use the old fields keep working.

The migration **never deletes or changes anything in ActiveCampaign** by itself. It writes a report
first (dry run) and only links records after you confirm.

## Before you start

1. Connect the account and assign the sales channels as usual ([Connecting ActiveCampaign](02-connection.md)).
   Run the migration **before** the first full synchronisation if you can.
2. **Switch the previous integration off** (plugin, app or connector) before you apply the migration.
   If both run at the same time, contacts and orders are written twice. The wizard warns when the old
   integration wrote an order within the last hour, but it does not block you.

## Step 1: detect

Open the connection, tab *Sync*, card *Migration from another integration*, and click **Detect**.
The plugin reads (nothing is written):

- the **DeepData connections** of other integrations with their number of orders and customers and the
  date of the latest order;
- the number of **contacts** in the account;
- **contact fields** of shop integrations (last order date, total spent, number of orders, cart link …)
  with the Shopware value the plugin can fill them with;
- tags named after the detected integration (reported only).

Detection is a best guess. Check the name and the number of orders and **choose the DeepData
connection yourself**.

## Step 2: choose the mode and the fields

| Mode | What happens | When to use |
|---|---|---|
| **Take over the DeepData connection** (default) | The plugin writes into the old DeepData connection from now on. Customers, orders, revenue and abandoned carts of the old integration stay; old orders are updated, never created twice. The old connection is never deleted by the plugin, not even when you delete the plugin connection. | You switch completely to this plugin. |
| **Keep both DeepData connections** | The plugin keeps its own DeepData connection and leaves the old one untouched. Orders that are already in the old connection are **not** sent again (no double revenue); later changes of those orders are not sent either. | You want to keep the old history separate. |
| **Contacts and fields only** | No change to DeepData. | The old integration had no e-commerce data, or you do not use DeepData. |

Fields: every detected field with a Shopware source is selected. Selected fields are fed by the plugin
from now on (a new field mapping to the **existing** field, see [Field mapping](04-field-mapping-tags.md));
the field itself, its personalization tag and the automations that use it are kept. Fields without a
source (e.g. the product of an abandoned cart) stay as they are.

Leave *Start a synchronisation after the migration* on, so the linked records are updated right away.

## Step 3: dry run and report

**Start dry run.** The run reads the contacts, e-commerce customers and orders of the previous
integration page by page in the background (bulk queue, at most about half of the account's request
rate, so live changes keep flowing). About 100 records per request: 100,000 contacts take roughly ten
minutes. The page updates by itself; when a worker stopped, **Resume** continues where the run was.

The report shows four numbers for contacts and orders:

| Result | Meaning | What the synchronisation does |
|---|---|---|
| **Matched** | Found in Shopware and in ActiveCampaign (contacts by e-mail address, orders by order id or order number) | updates the existing record |
| **New** | Only in Shopware | creates it |
| **Conflicts** | Needs your attention: an order number used by several orders or by another e-mail address, or a contact unsubscribed in ActiveCampaign but subscribed in Shopware | conflicting orders are not linked; the ActiveCampaign opt-out is kept |
| **Only in ActiveCampaign** | Not found in Shopware | nothing, it stays as it is |

Filter the lines by kind and result, and export them as **CSV** (opens in a spreadsheet) or **JSON**.

## Step 4: apply

**Apply migration** asks for a confirmation and is only possible for a finished dry run younger than
24 hours (otherwise start a new one) and while no full synchronisation of the connection runs. It:

- takes over the old DeepData connection (first mode); your own empty DeepData connection stays and is
  listed in the result;
- links the matched contacts, e-commerce customers and orders, so the next synchronisation updates them.
  Orders keep the external id of the previous integration;
- creates the field mappings for the selected fields;
- starts a synchronisation (when selected).

The result shows how many records were linked and how many already were.

## Good to know

- Contacts in ActiveCampaign are always matched by e-mail address, so the plugin never creates a second
  contact for an address. The migration only makes the report and the links visible.
- Abandoned carts and products of the previous integration are not linked; their history stays in the
  old DeepData connection. Tags are only reported.
- An order or e-commerce customer taken over from the previous integration is never deleted in
  ActiveCampaign by the plugin (also not when the order is deleted in Shopware). A data subject erasure
  still anonymises the person's data ([Privacy](12-privacy.md)).
- The report holds e-mail addresses; it is deleted 30 days after the run and with an erasure.
