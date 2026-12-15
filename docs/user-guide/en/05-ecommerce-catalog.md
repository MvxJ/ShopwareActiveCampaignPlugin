# E-commerce (DeepData) and product catalog

> **Admin path**: connection > *E-commerce and CRM*
> **ActiveCampaign plan**: a plan with e-commerce (DeepData)
> **Modules**: *DeepData*, *Abandoned carts*, *Product catalog* (off by default)

## DeepData: customers and orders

Saving the connection with DeepData on creates the e-commerce connection in ActiveCampaign (name and
link: the domain of the first sales channel). Then

- every customer (also guest customers of a checkout) becomes an e-commerce customer; *accepts
  marketing* is the newsletter consent;
- every order is sent with its amounts, products (name, SKU, price, quantity, category, image, URL),
  shipping method, order number and a guest-safe order link, and is updated on payment and delivery
  changes;
- a cancelled order or a refunded payment is sent with amount 0 (default) or deleted (option).

The connection page warns when the plan has no DeepData or when the e-commerce connection is
missing (assign a sales channel with a domain and save again).

## Historical orders

*Import historical orders* sends all orders of the connected sales channels on the bulk queue. Orders
placed before the start of the live sync are marked as historical, so they **start no automations**
and do not appear on the dashboard as new revenue. Orders older than the import window (default 24
months, 0 = all) are skipped.

## Abandoned carts

With *Abandoned carts* on, the cart of a customer with an e-mail address is sent after it has not
changed for the delay (default 60 minutes, 15–1440) and while it is younger than the maximum age
(default 7 days). It starts ActiveCampaign's *Abandons cart* automation trigger.

- By default only carts of customers with marketing consent are sent. *All customers with an e-mail
  address* is your legal responsibility.
- The **recovery link** in the e-mail restores the products into the visitor's cart (signed, valid
  for 30 days by default). It never logs anybody in.
- An order placed from the cart converts it in ActiveCampaign.

## Product catalog

With *Product catalog* on, products are sent to ActiveCampaign's e-commerce catalog, which feeds the
product blocks and recommendations of e-mails: name, description, SKU, EAN, brand, categories, tags,
images, URL, price, sale flag and stock status. Simple products and variants are sent; parents with
variants are not.

- **Catalog sales channel**: language, currency, price and URL come from one sales channel.
- **Filters**: categories and *Only available products*.
- Deactivated, hidden or deleted products are hidden in ActiveCampaign.
- After changing the catalog options choose **Synchronise catalog**.

A full catalog of 50,000 products needs about 1,000 requests (4 per second per account).

Next: [Site and event tracking](06-tracking.md)
