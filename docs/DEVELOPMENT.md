# Developer notes: waiter24 for Shopware 6

For installation and settings, see the [README](../README.md).

The export uses the same JSON format as the other waiter24 integrations. See
[`examples/menu-import-sample.json`](../examples/menu-import-sample.json).

## How it works

- **Mapping** (`Service/MenuExporter`): Shopware categories are a tree, so the
  shallowest → `category` and the next → `subcategory`. Simple products map
  directly; variant children become `variations` (named from their options).
  A `listPrice` above the price becomes `sale_price`. Stock drives
  `is_available` unless Simple Stock Mode is on. Only parent/standalone products
  are exported (variant children are nested as variations). Prices carry the
  store's default-currency ISO code (e.g. `EUR`), resolved from the context.
- **What is exported**: `active` products that are also **visible in the sales
  channel** being pushed (`visibilities.salesChannelId`). Active alone is not
  enough — a product with no visibility in that channel 404s in its storefront,
  and the assistant must not offer it.
- **Sync**: `bin/console waiter24:export` pushes on demand, and the daily
  `ScheduledTask` (`waiter24.export`) pushes on its own **once `autoSync` is
  switched on** — it ships off, so a store that has only just installed the
  plugin never exports until someone asks it to. The task still runs on
  Shopware's schedule; it simply returns without exporting. Stores configured
  before 1.2.0 are switched on explicitly by `Waiter24Export::update()` (any
  scope with a token saved), so their nightly push survives the upgrade.
  The catalogue goes out in
  slices of 200 products that share one `import_session`, ending with a `final`
  call — neither side holds the whole catalogue, and only that closing call hides
  what the store no longer sells, so an export that dies half way leaves the
  previous menu alone.
- **Realtime sync** (1.3.0+, rides the same `autoSync` switch): any product write
  (`product.written` — price, description, stock, `active`, or a brand new
  product) is queued by `Subscriber\ProductWrittenSubscriber` and flushed about
  once a minute by `RealtimePushTask`. A variant write is resolved to its parent,
  since `variations[]` is always rebuilt in full. A product that just went
  inactive is pushed as `is_available: false` rather than dropped — `upsert`
  never hides an absent item on its own. An outright deletion has nothing left to
  re-read at flush time, so it is only picked up by the next scheduled export.
- **Widget**: `base.html.twig` is extended to inject `widget.js` (with the public
  widget key) before `</body>` when enabled — except in Demo Mode, where the tag
  is rendered only on requests carrying `?waiter24_demo=1`.
- **Cart bridge** (`Storefront/Controller/CartBridgeController`): two storefront
  endpoints implementing the platform-neutral contract the chat widget speaks on
  every CMS. They act on the visitor's own cart token (session cookie), so
  add-to-cart from chat is theme-independent:
  - `POST /waiter24/cart/add` — body `{"product_id": "<uuid>", "qty": 2}` →
    `{"success": true}`. `product_id` may be a variant id (the variation picked
    in chat) — variants are ordinary Shopware products. With `addons` the dish
    goes in as one container line item: the dish itself plus one child per
    add-on, so the line costs dish + add-ons. Add-on `qty` is per one dish.
    If fewer dishes are in stock than requested, nothing is added and the reply
    is `{"success": false, "error": "not enough stock"}`. `Cart/AddonContainer`
    keeps add-ons in step with the dish when stock or quantity changes later.
  - `GET /waiter24/cart` — → `{"items": [{"name", "qty", "price"}]}`, read-only,
    feeds the AI's cart-aware upsell.
  Both return 404 while **Enable Chat Widget** is off. The export announces them
  via `site_config` (`platform_preset: shopware`, `ajax_add_url`,
  `cart_read_url`), so the tenant panel is prefilled automatically.

## Limitations

- The storefront header cart badge does not refresh automatically after a
  bridge add — it updates on the next page navigation. If live refresh is
  needed, a theme-specific snippet can be set in the Waiter24 panel
  (Site Integration → DOM selectors → After-add JavaScript).
- Manual export is a console command; there is no button in the administration.
- Product links use `/detail/{id}`, not SEO URLs.
- Prices are exported in the default currency only.
