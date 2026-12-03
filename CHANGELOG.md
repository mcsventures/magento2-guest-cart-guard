# Changelog

## 1.0.0 - 2026-12-20
- First release.
- Block the direct guest place-order route `PUT /V1/guest-carts/:cartId/order` (and its SOAP twin), with an optional switch for `POST /V1/guest-carts/:cartId/payment-information`. Trusted IPs and CIDR ranges are never blocked. Off by default.
- Refuse guest REST/SOAP orders when Allow Guest Checkout is No, on Magento releases that do not check this in core (core checks it from 2.4.6-p11 and 2.4.7). Off by default.
- Limit failed guest place-order attempts per cart and per IP within a time window, then refuse that cart or IP for a set time. Covers REST, SOAP and GraphQL `placeOrder`. Off by default.
- Log of every refusal and counted failure in `mconnect_guest_cart_guard_log`, shown under Sales > Operations > Guest Cart Guard with active locks and a Release action.
- Daily cron that deletes log rows older than 30 days (configurable) and old lock rows.
- Errors go to `var/log/guest_cart_guard.log` and never stop an order from being placed.
