# Changelog

## Unreleased
- Fixed: guest orders sent through Magento's asynchronous API (`/rest/async/bulk/V1/guest-carts/byCartId/order` and the same for `payment-information`) were not checked. They went past the route block and the failed attempt limit, and one call can hold many orders. They are now refused before they reach the queue when the route is blocked or the failed attempt limit is on. Trusted IPs can still use them. Orders that are already in the queue when you update are not stopped.

## 1.0.1 - 2026-12-18
- Release Lock now acts only on a lock that is still active. Before this fix, the Release page of an expired or already released lock still showed the Release button, and pressing it said "The lock was released." even though nothing was locked. Now the admin sees "This lock is no longer active." and the lock row is left as it is.
- The IP address check no longer hides PHP warnings with the @ operator. Each address and range is first checked with filter_var, so an invalid entry in Trusted IPs is skipped before inet_pton runs. Matching results are the same as in 1.0.0.

## 1.0.0 - 2026-12-20
- First release.
- Block the direct guest place-order route `PUT /V1/guest-carts/:cartId/order` (and its SOAP twin), with an optional switch for `POST /V1/guest-carts/:cartId/payment-information`. Trusted IPs and CIDR ranges are never blocked. Off by default.
- Refuse guest REST/SOAP orders when Allow Guest Checkout is No, on Magento releases that do not check this in core (core checks it from 2.4.6-p11 and 2.4.7). Off by default.
- Limit failed guest place-order attempts per cart and per IP within a time window, then refuse that cart or IP for a set time. Covers REST, SOAP and GraphQL `placeOrder`. Off by default.
- Log of every refusal and counted failure in `mconnect_guest_cart_guard_log`, shown under Sales > Operations > Guest Cart Guard with active locks and a Release action.
- Daily cron that deletes log rows older than 30 days (configurable) and old lock rows.
- Errors go to `var/log/guest_cart_guard.log` and never stop an order from being placed.
