# One Stop Store Admin — MCP connector

Lets Claude read store orders for reports, create orders, change order status, add order notes, find, create and change products, and make quotations. You sign in once with your **admin** account; no secret or token is ever pasted into the chat.

- MCP endpoint: `https://<your-domain>/mcp/orders`
- Sign-in: OAuth (Laravel Passport) — consent screen at `/oauth/authorize`, logs in with the normal admin login.
- Only users with the `admin` role can use it (others get 403). Tokens last 7 days, refresh for 30 days.
- Mobile app / React frontend are untouched: the `api` guard is still Sanctum; Passport is only used by the new `mcp` guard.

## Order tools (read-only)

| Tool | What it does |
|---|---|
| `order-summary` | Counts + revenue, optionally grouped by `day`, `month`, `year`, `status`, `payment_status`, `payment_method`. Filters: `from`, `to`, `status`, `payment_status`, `payment_method`, `customer`, `consumer_id`. `revenue_paid` = paid and not cancelled/refunded. |
| `get-order` | One order by `order_number`, with customer, items, addresses, coupon, payments, status history, public notes, sub-orders. |
| `list-orders` | Paginated orders (max 50/page) with the same detail and the same filters, plus `page`, `per_page`, `sort`. |

## Creating orders

| Tool | What it does |
|---|---|
| `find-customers` | Search by name, email or phone. Returns saved addresses, wallet balance and points. |
| `order-options` | Delivery methods, payment methods, currencies, countries and states. |
| `create-order` | Place an order for an existing or new customer. Previews unless `dry_run` is `false`. |

`create-order` needs `order.create` (and `user.create` for a new customer). It uses the same checkout code as the admin Create Order page, offers the same payment methods (cash at the office and bank transfer), and notifies the customer and admin. A new customer gets no password: they use "Forgot password". No sign-up points are given. An identical order for the same customer within 10 minutes is refused unless `allow_duplicate` is set.

## Order tools that change things

| Tool | What it does |
|---|---|
| `update-order-status` | Set the status (slug) of up to 25 orders. Previews unless `dry_run` is `false`. |
| `add-order-note` | Add a `private` (staff only) or `public` (customer can read it) note to an order. |

`update-order-status` runs the same code as the admin order page, so applying it can email or message the customer, mark a pending payment as completed, update item statuses, award loyalty points, calculate commission and sync to the CRM. The preview lists these. Both tools need `order.edit`, and the status history, order note and activity log record the signed-in admin.

Never exposed: feedback tokens, passwords, private admin notes.

## Quotation tools

| Tool | What it does |
|---|---|
| `create-quotation` | Save a draft quotation for an existing customer or anyone else, with product SKUs or manual lines. Previews unless `dry_run` is `false`. |
| `list-quotations` | Search by number, customer, status or issue date. |
| `get-quotation` | One quotation with its lines, totals and a PDF download link. |
| `send-quotation` | Email it to the client with the PDF attached. Previews unless `dry_run` is `false`. |

`create-quotation` follows the admin Invoices & Quotations form: the checkout's price rule (sale price only while the sale is on and in date), the fastest delivery option unless another is named, prices converted to the quotation currency, the price-based shipping rule, VAT on by default, optional delivery method and discount. Nothing is sent to the customer and no account is created. It needs `invoice-quotation.create`; listing needs `.index`, viewing `.show`, and the link `.download-pdf`. Editing and converting stay in the admin.

`send-quotation` sends the same email as the admin page and records it in the quotation's history. It needs `invoice-quotation.edit`. The recipient is the quotation's customer email unless another is given, and the same address is not emailed twice within 10 minutes without `allow_resend`.

The PDF is the one the admin **Download PDF** button makes. The link is signed and lasts 30 minutes. It opens without signing in, so only share it with someone who may see the quotation.

## Product tools

| Tool | What it does |
|---|---|
| `list-products` | Search by name/SKU, brand, category, on/off, stock status, low stock. Max 50/page. |
| `get-product` | One product by `id` or `sku`: every edit-page field, images, gallery, categories, tags, variations, delivery options. |
| `list-catalog` | Category, tag, brand, tax and attribute value ids. |
| `update-products` | Everything on the edit product page. Bulk: `skus` + `set` (same change, up to 200 per call). Individual: `products`. |
| `create-product` | New simple product, created switched off with no images. |

Safety rules:

- `update-products` only previews unless `dry_run` is `false`.
- Products cannot be deleted. Variations, delivery options and gallery images can be removed, as on the edit page. Orders cannot be deleted. Existing orders can only have their status and notes changed.
- Needs the `admin` role; changes also check `product.edit` / `product.create`.
- Every saved change is written to the activity log with the signed-in admin's name (`via: mcp`).
- For products with delivery options, price and stock are changed through `delivery_options`.
- Images are given as `https` URLs and are linked, not copied to the media service, so the URL must stay online. Files cannot be uploaded through the connector.
- Renaming a product changes its URL, as on the edit page.

## Handovers (WhatsApp bot)

The bot calls `create-handover` when a customer needs a person. It appears on **Admin → Handover** (`/admin/handovers`), which refreshes itself every 10 seconds.

| Field | Required | Meaning |
|---|---|---|
| `category` | yes | `order_follow_up`, `sales_enquiry` or `other` |
| `phone` | yes | The number the customer wrote from |
| `summary` | yes | One line saying what they need |
| `customer_name`, `order_number`, `urgent` | no | |
| `details`, `conversation` | no | Full text for staff |
| `extra` | no | Any other name/value pairs |

The same request sent again within 10 minutes is not added twice. Staff press **Mark attended**; it moves to the **Attended** tab with their name, the time and their note. `list-handovers` lets the bot check.

**Replies to the customer.** Staff press **Reply to customer** (or fill the reply box when marking attended). The connector cannot push messages, so the bot must ask: call `list-handover-replies` regularly, send each `reply` to its `phone`, then call `confirm-handover-reply` with the `handover_id` and `reply_version`. The page shows **Waiting for the bot** until then. The staff note is private and is not for the customer. WhatsApp only allows a free-form message within 24 hours of the customer's last one; later than that the bot needs an approved template.

Admins see the page; other roles need `handover.index` (view) and `handover.edit` (mark attended). The bot signs in with an admin account, like any user of this connector.

## Deploy checklist

1. Run `./deploy.sh` in the `onestopstore` folder on the server. It installs the new packages (`laravel/mcp`, `laravel/passport`), runs the migrations (the `oauth_*` tables) and rebuilds the config and route caches.
2. Create the OAuth signing keys **once**, as the web user so PHP can read them:
   `docker compose -f docker-compose.production.yml exec -u www-data onestopstore-laravel-api php artisan passport:keys`
   They are written to `storage/`, which persists across deploys and is not in git. If they change, everyone has to sign in again.
3. The site must be reachable over public HTTPS. `https://<your-domain>/.well-known/oauth-authorization-server` should return JSON.

## Add it to Claude

Claude → Settings → Connectors → **Add custom connector** → name `One Stop Store Admin`, URL `https://<your-domain>/mcp/orders` → sign in with your admin account on the page that opens → **Authorize**.

Then ask, e.g. "How many orders and how much paid revenue per month this year?" or "Show order 48390".

To cut access: delete the connector in Claude, or revoke it in the `oauth_access_tokens` table.
