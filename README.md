# waiter24 for Shopware 6: AI waiter chat for restaurants

[waiter24.ai](https://waiter24.ai) answers guests' menu questions and takes orders. This plugin (`Waiter24Export`) connects it to Shopware 6: it sends your product catalog to your waiter24 account and shows the chat on your storefront, where guests can add dishes to the Shopware cart.

## Features

- **Export on demand**: one console command sends the catalog.
- **Automatic Sync**: a daily export by scheduled task. While it is on, product changes are also sent about once a minute.
- **Catalog mapping**: categories and subcategories, variants, list prices as sale prices, and stock.
- **Only products guests can reach**: a product must be active and visible in the sales channel.
- **Real cart**: the chat adds products to the visitor's own Shopware cart.
- **Several sales channels**: each one can use its own waiter24 account.
- **Demo Mode**: preview the chat on a live store before guests see it.

## Requirements

- Shopware 6.6.x
- PHP 8.2 or newer
- Scheduled task and message queue workers running, for automatic sync
- Outbound HTTPS access from your server to `https://waiter24.ai`
- A [waiter24](https://waiter24.ai) account

## Installation

### Composer

The plugin is not on Packagist, so add this repository first. From the Shopware root:

```bash
composer config repositories.waiter24 vcs https://github.com/waiter24ai/waiter24-shopware.git
composer require waiter24/shopware-export:dev-main
bin/console plugin:refresh
bin/console plugin:install --activate Waiter24Export
bin/console cache:clear
```

### Manual

1. Copy the contents of this repository to `custom/plugins/Waiter24Export`.
2. From the Shopware root, run:

```bash
bin/console plugin:refresh
bin/console plugin:install --activate Waiter24Export
bin/console cache:clear
```

## Configuration

In the Shopware admin, open **Extensions → My extensions → Plugins**, find the plugin and click **Configure**.

| Setting | What it does |
|---|---|
| **Import Token** | Secret token. Authorizes the catalog export. |
| **Widget Key** | Public key. Loads the chat on your storefront. |
| **Storefront Base URL** | Your store address, used to build product links. |
| **Automatic Sync** | Turns on the daily export. Off by default. |
| **Simple Stock Mode** | Exports every product as available. On by default. |
| **Enable Chat Widget** | Shows the chat on your storefront. Off by default. |
| **Demo Mode** | Shows the chat only on links with `?waiter24_demo=1`. |

Leave **Import Endpoint URL** and **Widget Script URL** at their defaults.

Both keys are in your waiter24 dashboard under **Site Integration**. The Import Token is in its **Menu auto-import** section.

First run:

1. Fill in both keys and the Storefront Base URL, then save.
2. Run `bin/console waiter24:export`. Nothing is exported before this.
3. Turn on **Enable Chat Widget**. To preview it privately first, turn on **Demo Mode** too.
4. Turn on **Automatic Sync** once the menu looks right.

Settings can differ per sales channel. Technical details are in [docs/DEVELOPMENT.md](docs/DEVELOPMENT.md).

## Support

Visit [waiter24.ai](https://waiter24.ai).

## License

Proprietary. You may install and use the plugin to connect your own store to waiter24. See [LICENSE](LICENSE).

## Other integrations

- [waiter24 for WooCommerce](https://github.com/waiter24ai/waiter24-woocommerce)
- [waiter24 for Magento 2](https://github.com/waiter24ai/waiter24-magento2)
- [waiter24 for Shopify](https://github.com/waiter24ai/waiter24-shopify)

## About

[waiter24.ai](https://waiter24.ai) is an AI waiter for restaurants and food delivery: it answers menu questions and takes orders on the website, in messengers and through QR menus.

Built by [IT Worker](https://itworker.info), a web studio for [Magento and Hyvä](https://itworker.info/services/magento-development/), [Laravel and CRM](https://itworker.info/services/crm-development/), [AI agents](https://itworker.info/services/ai-agents/) and [WordPress](https://itworker.info/services/wordpress-woocommerce-development/). See the [waiter24 case study](https://itworker.info/work/waiter24/).
