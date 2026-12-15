# CRM and custom objects

## CRM (deals, accounts, notes, tasks)

> **Admin path**: connection > *E-commerce and CRM* > *CRM*
> **ActiveCampaign plan**: a plan with deals (CRM)
> **Module**: *CRM* (off by default)

- **Pipeline**: choose one, or *Create pipeline "Shopware Orders"* with the stages New, Paid, Shipped and
  Completed and matching stage rules.
- **Deals**: one deal per order ("Order #10001", order total, currency, contact, company account).
  By default only B2B orders (with a company); option *All orders* and a minimum amount.
- **Stage rules**: move the deal when the order, payment or delivery state changes (for example
  delivery shipped → stage Shipped; order completed → won). A deal moved by hand stays where it is
  until the order reaches the next rule. Deals are never deleted by the plugin.
- **Accounts**: the company of a B2B customer becomes an ActiveCampaign account with its contacts.
- **Notes and tasks**: the customer's order comment becomes a deal note; orders above an amount get a
  follow-up task.
- Flow Builder actions *Create deal*, *Add deal note* and *Create deal task*.

## Custom objects

> **Admin path**: connection > *Custom objects*
> **ActiveCampaign plan**: Enterprise (custom objects)
> **Module**: *Custom objects* (off by default)

Switch the types on and save:

| Type | One record per | Fields |
|---|---|---|
| Wishlist item | product on a customer's wishlist | product, number, name, URL, price, currency, added at, sales channel |
| Product review | review of a registered customer | product, title, content, rating, approved, created at, language |

The plugin creates the schemas in ActiveCampaign and keeps records in sync with the shop. When the
plan does not offer custom objects, the module pauses and the tab shows a notice; the connection keeps
working. Schemas are never deleted by the plugin.

Next: [Reports and dashboard](11-reports-dashboard.md)
