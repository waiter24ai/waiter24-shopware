<?php declare(strict_types=1);

namespace Waiter24\Export\Cart;

use Shopware\Core\Checkout\Cart\Cart;
use Shopware\Core\Checkout\Cart\CartBehavior;
use Shopware\Core\Checkout\Cart\CartDataCollectorInterface;
use Shopware\Core\Checkout\Cart\CartProcessorInterface;
use Shopware\Core\Checkout\Cart\LineItem\CartDataCollection;
use Shopware\Core\Checkout\Cart\LineItem\LineItem;
use Shopware\Core\Checkout\Cart\Price\Struct\CalculatedPrice;
use Shopware\Core\System\SalesChannel\SalesChannelContext;

/**
 * Keeps a "dish + add-ons" container consistent on every cart calculation.
 *
 * Shopware validates stock on the dish inside the container only: it lowers
 * the dish's quantity (or drops the dish) and leaves the add-ons alone, so the
 * guest would pay for the extras of dishes they are not getting. collect() runs
 * right after Shopware's own product collector (priority 5000).
 *
 * process() runs right after ContainerCartProcessor (priority 3800), which sums
 * the children's unit prices and so counts "2x Bacon per dish" only once in the
 * unit price shown in the cart and saved with the order.
 */
class AddonContainer implements CartDataCollectorInterface, CartProcessorInterface
{
    /** Payload flag: containers of other plugins must stay untouched. */
    public const PAYLOAD_KEY = 'waiter24Addons';

    public function collect(CartDataCollection $data, Cart $original, SalesChannelContext $context, CartBehavior $behavior): void
    {
        foreach ($original->getLineItems()->filterType(LineItem::CONTAINER_LINE_ITEM) as $container) {
            if (! $container->hasPayloadValue(self::PAYLOAD_KEY)) {
                continue;
            }

            $dish = $container->getChildren()->filterType(LineItem::PRODUCT_LINE_ITEM_TYPE)->first();
            if ($dish === null) {
                $original->getLineItems()->remove($container->getId());
                continue;
            }

            $allowed = $dish->getQuantity();
            if ($allowed !== $container->getQuantity()) {
                // setQuantity() scales children by their per-container ratio,
                // so the dish has to be back at 1:1 before it runs.
                $dish->setQuantity($container->getQuantity());
                $container->setQuantity($allowed);
            }

            // The storefront shows the quantity field only for items that have
            // quantity information (stock limit, purchase steps).
            $container->setQuantityInformation($dish->getQuantityInformation());
        }
    }

    public function process(CartDataCollection $data, Cart $original, Cart $toCalculate, SalesChannelContext $context, CartBehavior $behavior): void
    {
        foreach ($toCalculate->getLineItems()->filterType(LineItem::CONTAINER_LINE_ITEM) as $container) {
            $price = $container->getPrice();
            if ($price === null || ! $container->hasPayloadValue(self::PAYLOAD_KEY)) {
                continue;
            }

            $container->setPrice(new CalculatedPrice(
                round($price->getTotalPrice() / $container->getQuantity(), $context->getItemRounding()->getDecimals()),
                $price->getTotalPrice(),
                $price->getCalculatedTaxes(),
                $price->getTaxRules(),
                $container->getQuantity(),
            ));
        }
    }
}
