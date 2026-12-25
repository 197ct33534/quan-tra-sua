# Copilot instructions for this repo

## Project shape
- This is a Laravel 12 + PHP 8.2 storefront/admin app for a bubble tea shop, not a SPA. Core routing is in `routes/web.php`; storefront and admin are Blade views, with `auth` and `staff` middleware splitting access.
- Main business flow is cart -> checkout -> order tracking/admin workflow. See `app/Services/CartService.php`, `app/Services/PricingService.php`, `app/Http/Controllers/CheckoutController.php`, and `app/Models/Order.php`.
- Do not introduce Inertia/Livewire/React/Vue/Filament/Sanctum/Redis or new payment SDKs unless explicitly requested; this repo intentionally uses Laravel Blade + session cart.

## Key business rules
- Prices are stored as integers in VND; formatting is via `@vnd($amount)` in `AppServiceProvider` and is the canonical display format.
- `CartService` is the source of truth for cart row identity and prices. `CartService::refresh()` re-reads names, prices and option surcharges from the DB on the cart page, the checkout page and when ordering, and reports every line whose price or names changed. A row is keyed by `product_id + sorted option IDs`, so same item with different options is a different line.
- Everything a customer chooses (size, sugar, ice, spice level, toppings, cake base...) is data: `option_groups` with `options`, attached to products through `option_group_product`. A group is single or multiple choice, required or optional, shared (`product_id` null) or owned by one product. A product may have no group at all.
- `OptionSelection::resolve()` is the only place that validates a selection. It returns the snapshot stored in cart lines and in `order_items.options`. Line price = `(product price + sum of option prices) * quantity`.
- Menu templates by trade live in `config/menu_templates` and are turned into unsaved products by `MenuDraft`, which both the preview page and the writer use. Always convert presets with `OptionGroupWriter::fromPreset()` before `save()`; passing a preset directly saves every option as sold out with no default. Applying a template never changes existing categories, products or groups, and runs inside the shop-wide `menu-template` cache lock.
- Products created from a template wait in the `menu_template_pending` settings row (`PendingProducts`). Any code that turns a product on or off must call `PendingProducts::forget()` in the same transaction, so the bulk "turn on" button never revives a product staff switched off.
- The snapshot has two renderings. Customers and the K80 bill get group names with full option names (`OrderItem::customerLine()`, `billLines()`); staff screens, cup labels, Telegram and Zalo get the short print text (`OrderItem::variantLine()`). The staff order detail page deliberately uses the customer text, so staff can phone the customer and look up what a short label means. Never show `label` to customers. The checkout and quick-add digests follow what customers read, so a print-text change alone never asks them to confirm again.
- `product_sizes`, `toppings`, `products.has_options` and `order_items.size/sugar/ice/spice/toppings` are legacy data kept for the upgrade. Do not read or write them.
- `PricingService` handles coupon validation and shipping: shipping is `0` for takeaway, `0` for delivery when the subtotal reaches the free-shipping threshold, otherwise the flat fee; both amounts come from `ShopSettings` (admin settings page); coupon discount does not reduce shipping.
- `Order` status flow is `pending -> confirmed -> preparing -> delivering -> completed`; cancellations are only allowed for `pending` or `confirmed`.

## Data and integration patterns
- Cart and coupon state live in the session (`cart`, `coupon_code`, `tracked_order`, `recent_order`), not in a DB cart table.
- Checkout refreshes the cart prices from the DB, recomputes the quote, and compares it with the `seen[delivery|takeaway]` digest the customer submitted (`PricingService::digests()`). On any mismatch, or a missing or malformed digest, no order is created and the customer confirms the new total. Otherwise it writes order snapshot rows to `orders` and `order_items` inside a DB transaction.
- Guest checkout is supported; `user_id` is nullable and guest order lookup is by `order_code + phone`.
- Admin operations are split roughly by role: `admin` can CRUD categories/products/option groups/coupons; `staff` can view/update orders and toggle availability.

## UI conventions
- Storefront views extend `resources/views/layouts/app`, admin views extend `resources/views/layouts/admin`.
- Option text comes from `OrderItem::variantLine()` / `billLines()` and `Option::printLabel()`, displayed prices from `Product::priceLabel()`. Do not hardcode group names or surcharges in Blade.
- The print bill is a dedicated print view with `@media print`; admin polling checks for new orders every ~20s and only plays the bell after user interaction.

## Workflow and commands
- Setup: `composer install`, copy `.env.example` to `.env` if needed, `php artisan key:generate`, `php artisan migrate`, `npm install`, then `npm run build`.
- Local app: `php artisan serve` for the Laravel app, and `npm run dev` for Vite assets; `composer run dev` starts both plus queue and pail in one command.
- Tests: use `php artisan test` (or `composer test`); focus feature tests around cart/checkout/coupon/shipping and admin role rules.
- Keep validation in `app/Http/Requests` with Vietnamese attributes and redirect with `success`/`error` flashes instead of silently swallowing exceptions.

## Examples to follow
- The correct pattern for cart logic is `CartService::add()` / `update()` / `subtotal()` rather than re-deriving totals in controllers.
- The correct pattern for order pricing is `PricingService::quote($subtotal, $fulfillment)` rather than hardcoded fee math inside blade or controller methods.
- The correct pattern for reading a product's choices is `Product::optionGroups` with `optionGroups.options` eager loaded, not checks on a group name such as `if ($group->name === 'Size')`.
