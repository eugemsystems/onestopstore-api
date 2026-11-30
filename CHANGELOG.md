# Changelog — onestopstore-api

All notable changes to this folder are recorded here, newest first.
Update this file in the same commit as every change.

## Tagging convention
- Semantic versioning tags `vMAJOR.MINOR.PATCH` (patch: fixes, minor: features, major: breaking). Versions start at 1.
- After a release-worthy commit: `git tag -a vX.Y.Z -m "summary" && git push origin vX.Y.Z`.
- `v1.0.0` is the first tag: tracking starts here. Earlier history is in `git log`.
- Never remove or rename existing API response fields (mobile app depends on them); only add.

---

## [v1.4.1] — 2026-11-30

### Fixed
- Coupons were discounting TWICE in the checkout total and the saved order total: the calculator reported `sub_total` already net of the coupon, while order placement, `Order::summary`, repayment and the PayFast fallback all subtract `coupon_total_discount` from it again. So a 10% coupon gave about 20% off, and a capped coupon (e.g. 5% up to $100) gave $200 off while the discount line said $100. `sub_total` is now the amount before the coupon, so `sub_total - coupon_total_discount + tax + shipping = total` and the discount is taken off once. A discount above the coupon's maximum is reduced to the maximum (never removed). Only coupon orders are affected; per-line `order_products.subtotal` is unchanged. (`app/Http/Traits/CheckoutTrait.php`)

## [v1.4.0] — 2026-11-30

### Added
- Admin **Customers → Coupons** page (list with search / state filter / stats, create, edit, activate-deactivate, delete). A coupon has: code, title, percentage or fixed discount, **maximum discount per order** (e.g. `COMIC` = 5% off, never more than $100), minimum spend, start and end date, total uses, uses per customer, and either all products (with optional exclusions) or specific products. New column `coupons.max_discount` (migration `2026_11_30_000001_...` - run `php artisan migrate`). Uses the existing `coupon.index/create/edit/destroy` permissions. (`AdminCouponController.php`, `resources/views/admin/coupons/*`, `routes/web.php`, `admin/layout.blade.php`, `Coupon.php`)
- Checkout: the cap is applied to the coupon's TOTAL discount across all cart lines (both cost calculators), so taxes and line totals stay consistent. (`app/Http/Traits/CheckoutTrait.php`, `CouponTrait::capCouponDiscount`)

### Fixed
- Coupon lookup was a `LIKE '%text%'` search on code and id, so part of a code, or a number matching a coupon id, could apply a different coupon. It is now an exact, case-insensitive code match (a purely numeric value still falls back to an exact id for older clients). Unknown codes now return "This coupon code is not valid." instead of an error. (`Helpers::getCoupon`, `CouponTrait`)
- Per-customer coupon limit never worked (arguments to `getCountUsedPerConsumer` were swapped) and was skipped entirely when total uses were unlimited. Fixed. (`CouponTrait`)
- Coupons with only a start date or only an end date were always treated as expired; date windows are now open-ended correctly and the end date is inclusive. (`CouponTrait::isOptimumDate`)
- Coupon usage: `used` is now incremented per order, and the remaining-uses counter is no longer decremented for unlimited coupons. (`CouponTrait::updateCouponUsage`)

## [v1.3.1] — 2026-11-30

### Fixed
- Products list (DB path): price filters and price sorting now use the price a customer actually pays (the sale price while a sale is enabled and lower than the price, otherwise the regular price) instead of the raw `sale_price` column, which is NULL for products not on sale and ignored by the storefront when a sale is disabled. Applies to the min/max filter, the price range filter, LOW_TO_HIGH / HIGH_TO_LOW sorts and ascending/descending sorts on `price`/`sale_price`; ties are broken by id. (`app/Http/Controllers/ProductController.php`)

## [v1.3.0] — 2026-11-30

### Added
- Admin **Orders → Export** (ported from Raines): downloads an Excel file with one row per order line item (order number, product name, SKU, price, order-product status, order date, order status, Zambia/Zimbabwe/SA-only flags). It honours the list filters (status, search, dates, branch, city) plus new export filters: product status (multi-select) and region/currency. The sheet has an Excel AutoFilter on the header row. Uses the existing `order.index` permission. (`app/Exports/OrderProductsExport.php`, `AdminOrderController::export`, route `admin.orders.export`, `resources/views/admin/orders/index.blade.php`)

## [v1.2.0] — 2026-11-26

### Added
- Admin **Categories** edit modal: upload, preview, replace or remove the category image. Saved as an attachment on the category itself (not copied to child categories), served via `/api/auction-files/category-images/...`; the category list/API cache version is bumped so the new image shows. Edit response gains an additive `image_url`. (`app/Http/Controllers/Admin/AdminCategoryController.php`, `resources/views/admin/categories/index.blade.php`)

## [v1.1.0] — 2026-11-25

### Added
- Admin **Create Order**: products with delivery options open a "Select Delivery Option" picker (label, delivery time, price, stock); the chosen option sets the line price, shows on the cart/checkout lines and is sent as `delivery_option_id` so stock, price and the order-line snapshot work like the storefront. Same product with another option = separate line. (`resources/views/admin/orders/create.blade.php`, `AdminOrderController.php`)
- Admin **Invoices & Quotations**: products with delivery options show one button per option (name, delivery time, price, stock) in the product search; the chosen option sets the line price and is saved on the item (`invoice_quotation_items.delivery_option_id`, new migration - run `php artisan migrate`). It survives autosave/resume, edit, quotation -> invoice copy, and "convert to order" (the order line gets the frozen option label/text/price). The product search API gains an additive `delivery_options` array. (`AdminInvoiceQuotationController.php`, `InvoiceQuotationItem.php`, `invoices-quotations/create|edit.blade.php`, migration `2026_11_25_000001_...`)

## [v1.0.0] — 2026-11-23

### Added
- **Delivery options per product** (ported from raines laravel-api v1.3.1) — one product can be sold at several prices for different delivery times (e.g. local stock delivered fast vs imported stock delivered later). Option names are admin-editable; the first two rows added in admin are pre-named "Fastest Delivery" and "Best Price".
  - New table `product_delivery_options`; new columns `carts.delivery_option_id` and `order_products.delivery_option_id/label/text/price` (frozen snapshot). Migration `2026_11_23_100000_create_product_delivery_options_table`. (`app/Models/ProductDeliveryOption.php`)
  - Admin product edit: new **Delivery Options** tab (add/remove repeater); saving re-derives the product's own price/sale price/quantity/stock status from the cheapest in-stock option so search, filters, sorting, feeds and layby keep working. (`AdminProductController::update/syncDeliveryOptions`, `admin/products/edit.blade.php`)
  - Pricing/stock: `Helpers::getSalePrice` uses the chosen option's (sale) price; option stock is checked and decremented per option; the cart and checkout refuse a product that has options unless a valid in-stock option is chosen; guest-cart merge skips such lines instead of failing. (`Helpers.php`, `UtilityTrait`, `CartRepository`, `CheckoutTrait`)
  - Cart lines keyed by product + variation + delivery option; order lines store the option snapshot. (`Cart`, `OrderProductPivot`, `config/enums.php`)
  - Product API/search: `delivery_options` (and `has_delivery_options` in the search index) returned on lists and details — additive only; reindex with `php artisan es:reindex-products`. (`Product`, `ReindexProducts`)
  - Order emails/admin order page show the chosen option; CRM webhook payload carries `delivery_option_*`; CRM item-status sync/matching accepts `delivery_option_id`. (`orders-table.blade.php`, `admin/orders/show.blade.php`, `Crm/OrderResource`, `SyncOrderItemStatusToCrm`, `OrderController::updateItemStatus`)
- Not included: layby (uses the lowest option price), refund restocking per option, manual admin order creation, invoices/quotations. This repo has no order idempotency signature (`orderItemsSignature`), so that part of the Raines change was not needed.
- Verified locally against the dev database: option pricing, per-option stock decrement, separate cart lines per option, order lines with the option snapshot, product reindex, admin edit page render.

### Rollout
Run the migration, deploy onestopstore-crm migration first, then `php artisan es:reindex-products`, then deploy onestopstore-main.
