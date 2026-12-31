# Changelog — onestopstore-api

All notable changes to this folder are recorded here, newest first.
Update this file in the same commit as every change.

## Tagging convention
- Semantic versioning tags `vMAJOR.MINOR.PATCH` (patch: fixes, minor: features, major: breaking). Versions start at 1.
- After a release-worthy commit: `git tag -a vX.Y.Z -m "summary" && git push origin vX.Y.Z`.
- `v1.0.0` is the first tag: tracking starts here. Earlier history is in `git log`.
- Never remove or rename existing API response fields (mobile app depends on them); only add.

---

## [v1.9.3] — 2026-12-31

### Fixed
- Handovers on phones: an open conversation fills the screen, the reply buttons sit beside the box, and the filters and tabs take two compact lines. (`resources/views/admin/handovers/index.blade.php`)

---

## [v1.9.2] — 2026-12-31

### Fixed
- An agent number named in the "From:" line of a handover's details is now picked up, for new and existing handovers (run the migration).

---

## [v1.9.1] — 2026-12-31

### Fixed
- Handover agents are identified only by the WhatsApp number the customer messaged (`agent_number`), never by the account the bot signs in with. "My agents only" follows the user linked to each Chat Agent; replies carry `agent_number`.

---

## [v1.9.0] — 2026-12-31

### Added
- Each handover shows its bot as a coloured badge named from the WhatsApp Chat Agents list (Display Name, Job Title, "Bot"), matched on the bot's own number (`agent_number` on `create-handover`; run the migration), else on the account it signs in with.

---

## [v1.8.0] — 2026-12-31

### Added
- Handovers can be filtered by bot, including "My bots only"; the choice is remembered in your browser.

### Changed
- Everyone with access to Handovers sees all bots' handovers again. Replies still go only to the bot that sent the conversation.

---

## [v1.7.0] — 2026-12-31

### Added
- Admin Handovers page fed by the WhatsApp bot through MCP (`create-handover`, `list-handovers`, `list-handover-replies`, `confirm-handover-reply`): staff reply and mark attended; each account sees its own bot, admins see all; customer names come from our records. Run `php artisan migrate --force` and `php artisan permissions:sync-admin`.
- New admin design in the store's red with a per-user light/dark switch, phone layout, a One Stop Store loading animation (replaceable under Settings) and a cart that circles busy buttons.

### Fixed
- Order links in the admin use the order number. The page loader no longer stays up after in-page links.

---

## [v1.6.1] — 2026-12-27

### Fixed
- The MCP sign-in keys keep private permissions when the container restarts. (`docker-entrypoint-app.sh`)

---

## [v1.6.0] — 2026-12-27

### Added
- MCP connector at `/mcp/orders` with admin OAuth sign-in (Laravel Passport): order reports, creating orders, status changes and notes; finding, creating and editing products; creating, finding, downloading and emailing quotations. Ported from the Raines API. (`app/Mcp/`, `routes/ai.php`, `docs/mcp-orders-connector.md`; needs `passport:keys` once)

### Fixed
- Saving an order or product no longer overwrites who created it. (`app/Models/Order.php`, `app/Models/Product.php`)
- A cash or bank transfer order fully paid by wallet or points stays paid, and the order note from the admin Create Order page is saved. (`app/Payments/`, `app/Http/Controllers/Admin/AdminOrderController.php`)
- Product pictures show on invoice and quotation PDFs. (`app/Support/PdfImages.php`, `config/dompdf.php`)

---

## [v1.5.6] — 2026-12-01

### Fixed
- Delivery options now sort by the admin "Min. days (sorting)" number, fastest first (blank last, ties keep admin order). `app/Models/Product.php`, `app/Console/Commands/ReindexProducts.php` (run `es:reindex-products` after deploy)

### Changed
- Prefilled text for the 2nd delivery option is now "Ships in 5 - 10 work days". `resources/views/admin/products/edit.blade.php`

## [v1.5.5] — 2026-12-01

### Changed
- Marketing feedback page: the Recent Feedback table is now at the top, with the stats cards and charts below it. `resources/views/admin/marketing-feedback/index.blade.php`

## [v1.5.4] — 2026-12-01

### Changed
- Marketing feedback list: Date, Country and Source are merged into one column, and the customer comment shows inside the existing Customer column (no extra column); long comments show a short preview and the "more" link expands the full text, "less" collapses it. `resources/views/admin/marketing-feedback/index.blade.php`

## [v1.5.3] — 2026-12-01

### Fixed
- **AI Analytics** (`/admin/ai-analytics`) failing for every question. Causes fixed:
  - The provider was read with `env('AI_PROVIDER')` inside the service, which returns nothing after `php artisan config:cache`, so the page silently fell back to Gemini (often with no key) whatever `.env` said. It now comes from `config('services.ai_analytics.provider')`.
  - Gemini 2.5 "thinking" counted against the small 600-token budget of the query-writing step and could leave an EMPTY answer ("Could not generate a query"). Thinking is now capped and the budget has headroom; an empty Gemini answer is reported as such.
  - A failure (no credit, bad key, quota) was cached for 10 minutes, so the question kept failing after the cause was fixed. Only successful answers are cached now (per provider).
  - Provider errors now include a plain next step (no credit, key rejected, rate limit, wrong model) and a busy provider (429/5xx) is retried once. The request time limit is raised for the two-step AI call.
### Added
- AI provider **switch and Test connection** on the AI Analytics page (admin only): choose Gemini / Claude / Groq / OpenRouter (shows which have a key); saved in the database (`chatbot_settings`, same migration as the chatbot) and used by everyone; `AI_PROVIDER` is only the starting default. (`AIAnalyticsService`, `AIAnalyticsController`, `ChatbotSettings`, `config/services.php`, `routes/web.php`, `admin/ai-analytics/index.blade.php`)

## [v1.5.2] — 2026-12-01

### Added
- Admin **Marketing Feedback** list: new **Comment** column showing the customer's comment right in the table, so there is no need to open each entry. Short comments show in full; long ones show the first part with a "more / less" toggle; entries with no comment (or only spaces) show a dash. Comments are HTML-escaped. The empty-state row now spans all columns. (`resources/views/admin/marketing-feedback/index.blade.php`)

## [v1.5.1] — 2026-12-01

### Fixed
- `GET /api/category` (and `index_optimized`) returned `category_image: null` for EVERY category, even ones with an image or a fresh admin upload: the query selected `category_image_id` but the image relation joins on `category_image_uuid`, which was not selected (same for `category_icon_uuid`). Both are now selected; the response cache key changed (`categories_page_v2_`) so responses cached without images are not served for the next 10 minutes. (`app/Http/Controllers/CategoryController.php`)
- An image record with no file behind it (empty `file_name`, URL ending in `/auction-files/`) is now returned as `null` instead of a dead link. (`CategoryController::hasUsableFile`)
- Admin category image upload: a failed disk write (`store()` returns `false` silently) was saved as an empty image record and reported as success. It now creates the folder, checks the file really exists, refuses interrupted uploads, and shows a clear error ("The image could not be saved on the server. Check that storage/app/public is writable by the web server...") without saving anything. (`AdminCategoryController::storeCategoryImage`)
- Existing broken records can be found with: `select c.id, c.name from categories c join attachments a on a.uuid = c.category_image_uuid where a.file_name = '' or a.file_name is null;` - re-upload the image for those categories.

## [v1.5.0] — 2026-11-30

### Added
- Admin **Ask Raines** chatbot page (sidebar "Chat", `/admin/chatbot`), ported from Raines (`laravel-api` v1.6.0). An AI assistant that answers questions about orders from live data. It never writes SQL: the AI can only call a fixed set of read-only lookups and the role scope is applied server-side in every lookup.
  - **admin / developer**: full read-only access (orders, late orders, items, notes/address/payment/history on demand, revenue, top products, staff leaderboard, customer lookup). No product cost data exists, so profit is reported as unavailable.
  - **Staff Raines** (if that role is created on this site; today only `admin` exists here): limited to orders they handled (credited to them, created by them, or where they changed the status); revenue/profit/other people's data are declined.
  - Anyone else gets 403.
  - **Switchable AI provider**: Gemini (default) or Claude, chosen by an admin/developer in the page's "AI settings" panel (saved in the new `chatbot_settings` table, migration `2026_11_30_000002_...` - run `php artisan migrate`), with per-provider model override, a **Test connection** button per provider and an optional automatic switch to the other provider when one is busy or out of quota. Keys: `GEMINI_API_KEY` / `ANTHROPIC_API_KEY` (+ optional `ANTHROPIC_WORKSPACE_ID`).
  - **Everyday language and follow-ups**: written for non-technical staff; the AI picks how to present each answer, remembers the last lookups of the chat so "the one with the lowest price" / "those" work, and never shows an answer that names orders without a lookup behind it.
  - **Limits**: oversized results are trimmed (counts kept), paging for "show me more", 20 s database time limit per lookup, 60 s cache of identical lookups, 20 questions/minute and `ADMIN_CHATBOT_DAILY_LIMIT` (default 300) per day per person, a busy AI provider is retried once and shown as a plain message. Questions are written to the activity log.
  (`AdminChatbotController.php`, `AdminChatbotService.php`, `ChatbotSettings.php`, `ChatbotBusyException.php`, `resources/views/admin/chatbot/index.blade.php`, `routes/web.php`, `config/services.php`, `admin/layout.blade.php`, `.env.example`)

### Changed
- `AdminLateOrdersController` rule constants (`EXCLUDED_ORDER_SLUGS`, `PAID_STATUSES`, `EXCLUDED_ITEM_STATUSES`) are now public so the chatbot uses the identical "late" definition.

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
