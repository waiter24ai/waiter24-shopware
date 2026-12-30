<?php declare(strict_types=1);

namespace Waiter24\Export\Storefront\Controller;

use Shopware\Core\Checkout\Cart\LineItem\LineItem;
use Shopware\Core\Checkout\Cart\LineItemFactoryRegistry;
use Shopware\Core\Checkout\Cart\Price\Struct\QuantityPriceDefinition;
use Shopware\Core\Checkout\Cart\SalesChannel\CartService;
use Shopware\Core\Content\Product\ProductEntity;
use Shopware\Core\Framework\DataAbstractionLayer\Search\Criteria;
use Shopware\Core\Framework\Uuid\Uuid;
use Shopware\Core\System\SalesChannel\Entity\SalesChannelRepository;
use Shopware\Core\System\SalesChannel\SalesChannelContext;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Attribute\Route;
use Waiter24\Export\Cart\AddonContainer;
use Waiter24\Export\Service\PluginConfig;

/**
 * Waiter24 cart-bridge: the platform-neutral cart contract the chat widget
 * speaks on every CMS.
 *
 *   POST /waiter24/cart/add   {"product_id": "<uuid>", "qty": 2, "addons": [{"name","price","qty"}]} → {"success": true}
 *   GET  /waiter24/cart       → {"items": [{"name", "qty", "price"}]}
 *
 * product_id may be a variant id — Shopware variants are ordinary products,
 * and the export ships each variation's id as external_id. Everything acts on
 * the visitor's own cart token (session cookie), theme-independent. Shopware
 * 6.5+ storefront POSTs need no CSRF token (SameSite cookies), and the widget
 * only calls these routes same-origin.
 *
 * Add-ons (see docs/addons.md in the main waiter-saas repo) are quantity-priced
 * dish extras, not real products. A dish with add-ons becomes one CONTAINER
 * line item that holds the dish itself (an ordinary PRODUCT child, priced and
 * stock-checked by Shopware) plus one CUSTOM child per add-on. Shopware sums
 * the children, so the line costs dish + add-ons. Add-on `qty` is per one
 * dish, as in the Magento and WooCommerce integrations, and add-ons are taxed
 * with the dish's own tax rules. Cart\AddonContainer keeps the add-ons in step
 * with the dish on later cart calculations.
 */
#[Route(defaults: ['_routeScope' => ['storefront']])]
class CartBridgeController
{
    public function __construct(
        private readonly CartService $cartService,
        private readonly LineItemFactoryRegistry $lineItemFactory,
        private readonly PluginConfig $config,
        private readonly SalesChannelRepository $productRepository,
    ) {
    }

    #[Route(path: '/waiter24/cart/add', name: 'frontend.waiter24.cart.add', methods: ['POST'], defaults: ['XmlHttpRequest' => true])]
    public function add(Request $request, SalesChannelContext $context): JsonResponse
    {
        if (! $this->config->isWidgetEnabled($context->getSalesChannelId())) {
            return new JsonResponse(['success' => false, 'error' => 'disabled'], 404);
        }

        [$productId, $qty, $addons] = $this->parseInput($request);
        if ($productId === '') {
            return new JsonResponse(['success' => false, 'error' => 'product_id is required']);
        }

        try {
            $dish = $this->lineItemFactory->create([
                'type'         => LineItem::PRODUCT_LINE_ITEM_TYPE,
                'referencedId' => $productId,
                'quantity'     => $qty,
            ], $context);

            $lineItem = $addons === [] ? $dish : $this->withAddons($dish, $productId, $qty, $addons, $context);
            if ($lineItem === null) {
                return new JsonResponse(['success' => false, 'error' => 'product not available']);
            }

            $cart = $this->cartService->getCart($context->getToken(), $context);
            $cart = $this->cartService->add($cart, $lineItem, $context);

            // The cart calculation silently drops unknown/unsellable products —
            // confirm the dish actually landed instead of trusting the add call.
            if ($addons !== []) {
                // Look up this very line: the same dish may already be in the
                // cart without add-ons.
                $added = $cart->get($lineItem->getId());
                if ($added !== null && $added->getQuantity() < $qty) {
                    // Fewer dishes in stock than asked for: refuse instead of
                    // confirming an order the guest did not make.
                    $this->cartService->remove($cart, $added->getId(), $context);

                    return new JsonResponse(['success' => false, 'error' => 'not enough stock']);
                }
                if ($added !== null) {
                    return new JsonResponse(['success' => true]);
                }
            } else {
                foreach ($cart->getLineItems()->filterType(LineItem::PRODUCT_LINE_ITEM_TYPE) as $item) {
                    if ($item->getReferencedId() === $productId) {
                        return new JsonResponse(['success' => true]);
                    }
                }
            }

            return new JsonResponse(['success' => false, 'error' => 'product not available']);
        } catch (\Throwable $e) {
            return new JsonResponse(['success' => false, 'error' => $e->getMessage()]);
        }
    }

    #[Route(path: '/waiter24/cart', name: 'frontend.waiter24.cart', methods: ['GET'], defaults: ['XmlHttpRequest' => true])]
    public function cart(SalesChannelContext $context): JsonResponse
    {
        if (! $this->config->isWidgetEnabled($context->getSalesChannelId())) {
            return new JsonResponse(['items' => []], 404);
        }

        $items = [];
        try {
            $cart = $this->cartService->getCart($context->getToken(), $context);
            foreach ($cart->getLineItems() as $item) {
                // A dish with add-ons is added as a CONTAINER (see add() above),
                // not a plain PRODUCT — both are top-level dish lines here;
                // add-on children live nested under getChildren(), never at
                // this level, so there is no double-counting.
                if ($item->getType() !== LineItem::PRODUCT_LINE_ITEM_TYPE
                    && $item->getType() !== LineItem::CONTAINER_LINE_ITEM) {
                    continue;
                }
                $items[] = [
                    'name'  => (string) $item->getLabel(),
                    'qty'   => $item->getQuantity(),
                    // A container's unit price is a plain sum of its children's
                    // unit prices and ignores how many of each add-on there are.
                    'price' => $item->getType() === LineItem::CONTAINER_LINE_ITEM && $item->getPrice() !== null
                        ? round($item->getPrice()->getTotalPrice() / max(1, $item->getQuantity()), 2)
                        : $item->getPrice()?->getUnitPrice(),
                ];
            }
        } catch (\Throwable) {
            // An unreadable cart must not break the chat — report it empty.
        }

        return new JsonResponse(['items' => $items]);
    }

    /**
     * Wrap the dish and its add-ons into one container line item.
     *
     * @param list<array{name:string,price:float,qty:int}> $addons
     */
    private function withAddons(LineItem $dish, string $productId, int $qty, array $addons, SalesChannelContext $context): ?LineItem
    {
        $product = $this->productRepository->search(new Criteria([$productId]), $context)->first();
        if (! $product instanceof ProductEntity || $product->getTaxId() === null) {
            return null;
        }

        $taxRules  = $context->buildTaxRules($product->getTaxId());
        $container = new LineItem(Uuid::randomHex(), LineItem::CONTAINER_LINE_ITEM, $productId, $qty);
        $container->setLabel((string) ($product->getTranslation('name') ?? $product->getName()));
        $container->setStackable(true);
        $container->setRemovable(true);
        $container->setPayloadValue(AddonContainer::PAYLOAD_KEY, true);
        $container->addChild($dish);

        foreach ($addons as $addon) {
            // A child's quantity must be a multiple of its container's.
            $childQty = $addon['qty'] * $qty;
            $child    = new LineItem(Uuid::randomHex(), LineItem::CUSTOM_LINE_ITEM_TYPE, null, $childQty);
            $child->setLabel($addon['name']);
            $child->setGood(false);
            $child->setStackable(true);
            $child->setRemovable(false);
            $child->setPriceDefinition(new QuantityPriceDefinition($addon['price'], $taxRules, $childQty));
            $container->addChild($child);
        }

        return $container;
    }

    /** @return array{0: string, 1: int, 2: list<array{name:string,price:float,qty:int}>} */
    private function parseInput(Request $request): array
    {
        $body = [];
        try {
            $body = json_decode($request->getContent(), true, 8, JSON_THROW_ON_ERROR);
            $body = is_array($body) ? $body : [];
        } catch (\Throwable) {
            // Fall through to form fields.
        }

        $productId = (string) ($body['product_id'] ?? $request->request->get('product_id', ''));
        $qty       = (int) ($body['qty'] ?? $request->request->get('qty', 1));

        // Every add-on value comes from the shopper's browser, so it is
        // untrusted: an add-on is its own priced child line here, so a negative
        // price would be a straight discount on the dish. Same normalisation as
        // the WooCommerce plugin (w24_sanitize_addons).
        $addons = [];
        foreach ((array) ($body['addons'] ?? []) as $a) {
            if (! is_array($a) || ! isset($a['name']) || ! is_scalar($a['name'])) {
                continue;
            }
            $name = mb_substr(trim(strip_tags((string) $a['name'])), 0, 120);
            if ($name === '') {
                continue;
            }
            $addons[] = [
                'name'  => $name,
                'price' => isset($a['price']) && is_numeric($a['price']) ? max(0.0, (float) $a['price']) : 0.0,
                'qty'   => isset($a['qty']) && is_numeric($a['qty']) ? min(99, max(1, (int) $a['qty'])) : 1,
            ];
            if (count($addons) >= 20) {
                break;
            }
        }

        return [trim($productId), min(999, max(1, $qty)), $addons];
    }
}
