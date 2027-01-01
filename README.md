# Magento 2 Guest Cart Guard

Free Magento 2 module from M-Connect Media. It helps you stop card testing through the guest cart API: it can block the direct guest place-order route, limit failed order attempts per cart and per IP address, and it keeps a log of everything it refused.

- Product page: [mconnectmedia.com/magento-2-guest-cart-guard.html](https://www.mconnectmedia.com/magento-2-guest-cart-guard.html)
- Background and manual checks: [Magento carding attacks through the guest cart](https://www.mconnectmedia.com/blog/magento-carding-attack-guest-cart/)

## The problem

Card testers rarely use your checkout page. They script the guest cart REST API instead: create a guest cart, add one cheap product, set an address and a shipping method, then try to place the order with a stolen card. When the card fails, they keep the same cart and send the next card. Each try costs you a gateway fee and can raise your fraud ratio with the card networks.

Three gaps in Magento make this easy:

- `PUT /V1/guest-carts/:cartId/order` places a guest order in one call. The Luma checkout never uses it, and Magento's reCAPTCHA for checkout does not check it. The reCAPTCHA web API check covers `savePaymentInformationAndPlaceOrder` and the GraphQL `placeOrder` resolvers only.
- Magento keeps no count of failed order attempts per cart, so one cart can be used for hundreds of cards.
- On Magento 2.4.4, 2.4.5 and 2.4.6 up to 2.4.6-p10, guest orders go through REST and SOAP even when Allow Guest Checkout is set to No ([issue 36691](https://github.com/magento/magento2/issues/36691)). Core added a check in 2.4.6-p11 and 2.4.7.

Magento 2.4.7 and later have order rate limiting under Stores > Configuration > Sales > Sales > Rate limiting. It counts every order request, not failures, it needs a Redis logger in `app/etc/env.php`, and it keeps no record you can read. You can use it together with this module.

## What this module does

Every blocking feature is off after install. With all switches off the module changes nothing.

- **Block guest order routes.** Refuse `PUT /V1/guest-carts/:cartId/order` (and the SOAP call for the same service) with a 404 "Request does not match any route." or a 403. A second switch can also block `POST /V1/guest-carts/:cartId/payment-information`, but the Luma checkout places guest orders through that route, so leave it off unless your guests never check out on a Luma-based storefront. Both switches also cover the same calls sent through Magento's asynchronous API, `/rest/async/V1/...` and `/rest/async/bulk/V1/...`.
- **Trusted IPs.** IP addresses and CIDR ranges (IPv4 and IPv6) that pass the route block and never count toward the per-IP limit. The per-cart limit and the guest checkout setting still apply to them. Put the server IP of a headless front end, an ERP or an order import here.
- **Failed attempt limit.** Counts failed guest place-order calls on REST, SOAP and GraphQL (`placeOrder`, `setPaymentMethodAndPlaceOrder`). When one cart reaches 5 failures, or one IP address reaches 10 failures, within 30 minutes, the module refuses further guest place-order calls from that cart or IP for 60 minutes with a generic message. All four numbers can be changed. It does not matter which payment method failed: any exception, and any error the GraphQL resolver returns, counts. While the limit is on, guest orders through the asynchronous API are refused with the response set for the route block, because Magento places them later from a queue, where a failure cannot be counted per IP. Trusted IPs can still use it.
- **Guest checkout setting on REST and SOAP.** On releases without the core check, refuse guest REST and SOAP orders when Allow Guest Checkout is No, with core's own message "Sorry, guest checkout is not available.". On releases that have the core check, the switch does nothing, and the settings page tells you which case applies to your store.
- **Log and admin page.** Every refusal and every counted failure goes into `mconnect_guest_cart_guard_log`. **Sales > Operations > Guest Cart Guard** shows counts for the last 24 hours, the carts and IPs locked right now with a Release action (confirm page, then a POST with form key), and the event log with filters for event type, IP and cart, 50 rows per page.
- A daily cron job deletes log rows older than 30 days (configurable) and old lock rows.

Customer checkouts (`/V1/carts/mine/...` and GraphQL calls with a customer token) are never blocked or counted. Nothing runs on storefront page requests: the checks run only on guest place-order API calls, with one to three indexed queries.

Any error inside the module (for example a missing table) is written to `var/log/guest_cart_guard.log` and the order call goes on as if the module were not there. When an order fails, the original exception is passed back unchanged.

<!-- mcm-screenshots:start -->
## Video guide

[![Guest Cart Guard for Magento 2 video guide](docs/guide-poster.jpg)](docs/guide.mp4)

Click the image to watch the video guide (MP4).

## Screenshots

![Guest Cart Guard for Magento 2: Every guard starts switched off](docs/settings.png)
*Every guard starts switched off* Each guard has its own switch. You can block the direct guest order routes, check guest checkout on REST and SOAP, and limit failed attempts. Nothing changes until you turn one on.

![Guest Cart Guard for Magento 2: Active locks and the event log](docs/log-and-locks.png)
*Active locks and the event log* Locked carts and IPs sit at the top with a Release link. Below, every failed attempt, lockout and blocked route is listed with the time, channel, IP, cart and error message.

![Guest Cart Guard for Magento 2: Release a lock after checking it](docs/release-confirm.png)
*Release a lock after checking it* Before a lock is lifted you see the cart or IP, its failure count and when the lock ends. Releasing it also clears the earlier failed attempts.

![Guest Cart Guard for Magento 2, step by step](docs/flow.gif)

<!-- mcm-screenshots:end -->

## What it does not do

- It does not stop card testing through the customer routes or through a payment module's own storefront controllers (for example PayPal Express redirects).
- It cannot tell a declined card from other failures. A missing shipping method, an out of stock item or a wrong CAPTCHA also counts as a failed attempt.
- It is not a firewall. Attackers who rotate IP addresses get past the per-IP limit; the per-cart limit still stops the one-cart-many-cards pattern. Keep your gateway's card-testing rules and a WAF or CDN rate limit in place.
- If Magento sees the IP of a proxy or CDN instead of the shopper, every shopper shares one IP. Configure the real client IP header for `Magento\Framework\HTTP\PhpEnvironment\RemoteAddress` first, or set Failed Attempts Per IP to 0 and rely on the per-cart limit. If you configure the header, also pass the exact IP addresses of your proxies as `trustedProxies` to that class (ranges are not supported). With only `alternativeHeaders` set, Magento uses the first address in `X-Forwarded-For`, which any visitor can fake, so the per-IP limit can be bypassed. Block direct access to the web server too, or a visitor can skip the proxy and send the header themselves.
- It does not cancel orders, block customer accounts or send email.
- It never reads card fields. The log keeps the IP address, the cart ID, the payment method code and the first 255 characters of the error message. That message comes from Magento or the payment extension and is stored as it is.
- Nothing is sent to any outside server.

## Settings

Stores > Configuration > M-Connect Media > Guest Cart Guard. Settings can be set at default and website scope. The log settings are global.

| Setting | Config path | Default |
|---|---|---|
| Trusted IPs | `mconnect_guest_cart_guard/general/trusted_ips` | empty |
| Block Guest Order Routes: Enabled | `mconnect_guest_cart_guard/route_block/enabled` | `0` |
| Block PUT /V1/guest-carts/:cartId/order | `mconnect_guest_cart_guard/route_block/put_order` | `1` |
| Block POST /V1/guest-carts/:cartId/payment-information | `mconnect_guest_cart_guard/route_block/payment_information` | `0` |
| Response | `mconnect_guest_cart_guard/route_block/response_code` | `404` |
| Guest Checkout Setting on REST and SOAP: Enabled | `mconnect_guest_cart_guard/guest_checkout/enabled` | `0` |
| Failed Attempt Limit: Enabled | `mconnect_guest_cart_guard/attempt_limit/enabled` | `0` |
| Failed Attempts Per Cart | `mconnect_guest_cart_guard/attempt_limit/cart_limit` | `5` |
| Failed Attempts Per IP (0 = off) | `mconnect_guest_cart_guard/attempt_limit/ip_limit` | `10` |
| Counting Window (Minutes) | `mconnect_guest_cart_guard/attempt_limit/window_minutes` | `30` |
| Lockout (Minutes) | `mconnect_guest_cart_guard/attempt_limit/lockout_minutes` | `60` |
| Apply to GraphQL placeOrder | `mconnect_guest_cart_guard/attempt_limit/graphql` | `1` |
| Message When Locked | `mconnect_guest_cart_guard/attempt_limit/message` | "We could not place your order. Please try again later or contact us." |
| Log Refused Requests | `mconnect_guest_cart_guard/log/enabled` | `1` |
| Keep Log For (Days) | `mconnect_guest_cart_guard/log/retention_days` | `30` |

The route block and the failed attempt limit only act while their own Enabled switch is Yes. Failed attempts are stored while the limit is on, because the table is the counter.

## Requirements

| | |
|---|---|
| Magento | Open Source or Adobe Commerce 2.4.4 or later |
| Tested on | 2.4.8 and 2.4.9 |
| PHP | 7.4 or later (any version your Magento release supports) |
| Modules | `Magento_Quote`, `Magento_Checkout`, `Magento_QuoteGraphQl`, `Magento_Sales`, `Magento_Backend`, `Magento_Config`, `Magento_Store` |

Magento cron must run for the log cleanup.

## Install with Composer

The module is on [Packagist](https://packagist.org/packages/mconnect/module-guest-cart-guard), so Composer finds it without extra settings.

```bash
composer require mconnect/module-guest-cart-guard:^1.0
bin/magento module:enable Mconnect_GuestCartGuard
bin/magento setup:upgrade
bin/magento setup:di:compile        # production mode only
bin/magento cache:flush
```

## Install manually

Copy the repository contents to `app/code/Mconnect/GuestCartGuard`, then run the same `bin/magento` commands as above.

## Check that it works

1. First see whether the direct route is used on your store at all. On nginx or Apache:

```bash
grep -E 'PUT /rest/[^ ]*V1/guest-carts/[^/ ]+/order' /var/log/nginx/access.log | awk '{print $1}' | sort | uniq -c | sort -rn | head
```

If the only callers are scripts you do not know, it is safe to block. If your headless front end or ERP shows up, add its IP to Trusted IPs.

To see if one cart is already being used for many attempts, count the order requests per guest cart. The columns are attempts, IP addresses and cart ID:

```bash
awk '$6 ~ /POST|PUT/ && $7 ~ /guest-carts\/[^\/]+\/(payment-information|order)([?]|$)/ {
  split($7, a, "guest-carts/"); split(a[2], b, "/"); cart = b[1]
  tries[cart]++
  if (!seen[cart, $1]++) ips[cart]++
} END { for (c in tries) print tries[c], ips[c], c }' /var/log/nginx/access.log | sort -rn | head
```

This needs the standard access log format, with the visitor's address first. GraphQL orders are not in it, because they all go to `/graphql`.

2. Confirm the module and its tables:

```bash
bin/magento module:status Mconnect_GuestCartGuard
mysql -e "SHOW TABLES LIKE 'mconnect_guest_cart_guard%'" your_database
```

3. Switch on the route block and try the route against your store with a new guest cart:

```bash
bin/magento config:set mconnect_guest_cart_guard/route_block/enabled 1
bin/magento cache:clean config
CART=$(curl -s -X POST https://your-store.example/rest/default/V1/guest-carts | tr -d '"')
curl -s -w ' HTTP %{http_code}\n' -X PUT "https://your-store.example/rest/default/V1/guest-carts/$CART/order" \
  -H 'Content-Type: application/json' -d '{"paymentMethod":{"method":"checkmo"}}'
```

You get `{"message":"Request does not match any route."} HTTP 404`. A guest order through the normal Luma checkout still works.

4. Open **Sales > Operations > Guest Cart Guard** and find the "Route blocked" row, or query the table:

```bash
mysql -e "SELECT created_at, event_type, channel, ip, LEFT(cart_key,12) AS cart, message FROM mconnect_guest_cart_guard_log ORDER BY entity_id DESC LIMIT 10" your_database
```

Times in the tables are UTC. The admin page shows them in your store time zone.

## Uninstall

```bash
bin/magento module:disable Mconnect_GuestCartGuard
composer remove mconnect/module-guest-cart-guard
bin/magento setup:upgrade
bin/magento cache:flush
```

If the tables `mconnect_guest_cart_guard_log` and `mconnect_guest_cart_guard_lock` are still there and you do not need the log, drop them with `DROP TABLE mconnect_guest_cart_guard_log, mconnect_guest_cart_guard_lock;`.

## Need help with your store?

This module is free under the MIT license and comes without warranty. Report problems in [GitHub issues](https://github.com/mcsventures/magento2-guest-cart-guard/issues).

M-Connect Media builds and maintains Magento 2 stores and extensions. If a carding attack is running right now, or you want someone to check every route a bot could use to place orders, see our [Magento security audit](https://www.mconnectmedia.com/magento-security-audit), our [Magento support plans](https://www.mconnectmedia.com/magento-support-services), or [contact us](https://www.mconnectmedia.com/contact).

Need a rule this module does not have, such as a block by country or by BIN? Our [Magento module development](https://www.mconnectmedia.com/magento-module-development) team can add it.

## More free extensions from M-Connect Media

- Payflow Guard: [GitHub](https://github.com/mcsventures/magento2-payflow-guard), [product page](https://www.mconnectmedia.com/magento-2-payflow-guard.html)
- Failed Payment Log: [GitHub](https://github.com/mcsventures/magento2-failed-payment-log), [product page](https://www.mconnectmedia.com/magento-2-failed-payment-log.html)
- Pending Order Cancel: [GitHub](https://github.com/mcsventures/magento2-pending-order-cancel), [product page](https://www.mconnectmedia.com/magento-2-pending-order-cancel.html)
- API Token Audit: [GitHub](https://github.com/mcsventures/magento2-api-token-audit), [product page](https://www.mconnectmedia.com/magento-2-api-token-audit.html)
- Spam Registration Blocker: [GitHub](https://github.com/mcsventures/magento2-spam-registration-blocker), [product page](https://www.mconnectmedia.com/magento-2-spam-registration-blocker.html)
- Store Health Check: [GitHub](https://github.com/mcsventures/magento2-store-health-check), [product page](https://www.mconnectmedia.com/magento-2-store-health-check.html)

- Admin Action Log: [GitHub](https://github.com/mcsventures/magento2-admin-action-log) | [Product page](https://www.mconnectmedia.com/magento-2-admin-action-log.html)

- Admin Session Manager: [GitHub](https://github.com/mcsventures/magento2-admin-session-manager) | [Product page](https://www.mconnectmedia.com/magento-2-admin-session-manager.html)

- Category Mass Assign: [GitHub](https://github.com/mcsventures/magento2-category-mass-assign) | [Product page](https://www.mconnectmedia.com/magento-2-category-mass-assign.html)

- Order Fraud Hold: [GitHub](https://github.com/mcsventures/magento2-order-fraud-hold) | [Product page](https://www.mconnectmedia.com/magento-2-order-fraud-hold.html)

- Guest Coupon Limit: [GitHub](https://github.com/mcsventures/magento2-guest-coupon-limit) | [Product page](https://www.mconnectmedia.com/magento-2-guest-coupon-limit.html)

- Order Comment Author: [GitHub](https://github.com/mcsventures/magento2-order-comment-author) | [Product page](https://www.mconnectmedia.com/magento-2-order-comment-author.html)

- Group Minimum Order: [GitHub](https://github.com/mcsventures/magento2-group-minimum-order) | [Product page](https://www.mconnectmedia.com/magento-2-group-minimum-order.html)

- Salable Qty Fixer: [GitHub](https://github.com/mcsventures/magento2-salable-qty-fixer) | [Product page](https://www.mconnectmedia.com/magento-2-salable-qty-fixer.html)

- Promo Mass Actions: [GitHub](https://github.com/mcsventures/magento2-promo-mass-actions) | [Product page](https://www.mconnectmedia.com/magento-2-promo-mass-actions.html)

All our Magento 2 extensions: [https://www.mconnectmedia.com/magento-2-extensions.html](https://www.mconnectmedia.com/magento-2-extensions.html)

## License

MIT. See [LICENSE](LICENSE).
