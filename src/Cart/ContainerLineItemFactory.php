<?php declare(strict_types=1);

namespace Waiter24\Export\Cart;

use Shopware\Core\Checkout\Cart\CartException;
use Shopware\Core\Checkout\Cart\LineItem\LineItem;
use Shopware\Core\Checkout\Cart\LineItemFactoryHandler\LineItemFactoryInterface;
use Shopware\Core\System\SalesChannel\SalesChannelContext;

/**
 * Lets the guest change the quantity of a container in the cart.
 *
 * LineItemFactoryRegistry sets the new quantity itself, but refuses any type
 * without a handler, and Shopware ships none for containers. Registered with a
 * low priority, so another plugin's container handler wins.
 */
class ContainerLineItemFactory implements LineItemFactoryInterface
{
    public function supports(string $type): bool
    {
        return $type === LineItem::CONTAINER_LINE_ITEM;
    }

    /** @param array<string, mixed> $data */
    public function create(array $data, SalesChannelContext $context): LineItem
    {
        // Containers are only built server-side by CartBridgeController.
        throw CartException::lineItemTypeNotSupported(LineItem::CONTAINER_LINE_ITEM);
    }

    /** @param array<string, mixed> $data */
    public function update(LineItem $lineItem, array $data, SalesChannelContext $context): void
    {
        // Nothing but the quantity may change, and the registry has set it.
    }
}
