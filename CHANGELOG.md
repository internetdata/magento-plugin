# Changelog

What each release changed for you, newest first. Each line is a commit's summary, linked to its full description and diff.

## 1.1.2 - 2027-01-02

### Fixes

- Close an order of virtual products that is refunded in full while on hold. It ended as Complete, as though somebody had released it ([`d082f1e`](https://github.com/internetdata/magento-plugin/commit/d082f1ea0f8b98a150d4574458998af507851900))
- Keep an order on hold when money is given back for no items and the goods could still go out ([`d082f1e`](https://github.com/internetdata/magento-plugin/commit/d082f1ea0f8b98a150d4574458998af507851900))
- Leave an order alone once all its goods have shipped. One that a payment module had taken off hold could go back on hold as it was shipped ([`d082f1e`](https://github.com/internetdata/magento-plugin/commit/d082f1ea0f8b98a150d4574458998af507851900))
- Give an order a processing status on **Unhold** where a payment module had changed its state alone ([`d082f1e`](https://github.com/internetdata/magento-plugin/commit/d082f1ea0f8b98a150d4574458998af507851900))

## 1.1.1 - 2027-01-02

**Update if you hold orders, or if you take PayPal Payflow Link or Advanced.** A buyer who had paid by Payflow could be told that the payment was declined, and pay twice. An order that a payment module had taken off hold by itself goes back on hold the next time it's saved, so look for those under **On Hold** and release them with **Unhold**.

### Fixes

- Send a buyer back from PayPal Payflow Link or Advanced to the success page when their paid order is on hold ([`0d59776`](https://github.com/internetdata/magento-plugin/commit/0d59776d683a2a63485cac708248f5fbf59f39f9))
- Keep an order on hold until somebody releases it with **Unhold**, when a payment module or another system sets it to processing, and say so in a note ([`0d59776`](https://github.com/internetdata/magento-plugin/commit/0d59776d683a2a63485cac708248f5fbf59f39f9))
- Check a customer's app that orders with a token through a payment module's route ([`0d59776`](https://github.com/internetdata/magento-plugin/commit/0d59776d683a2a63485cac708248f5fbf59f39f9))
- Check a guest who pays with the PayPal, Apple Pay or Google Pay button on a product page ([`0d59776`](https://github.com/internetdata/magento-plugin/commit/0d59776d683a2a63485cac708248f5fbf59f39f9))
- Never take a trusted proxy's own address for the buyer's ([`0d59776`](https://github.com/internetdata/magento-plugin/commit/0d59776d683a2a63485cac708248f5fbf59f39f9))
- Release an order that was paid while on hold to processing, no longer to pending ([`d99e3b7`](https://github.com/internetdata/magento-plugin/commit/d99e3b79b9c0bf168a96de9fa67416d2b1633edf))
- Close an order that is refunded in full while on hold ([`d99e3b7`](https://github.com/internetdata/magento-plugin/commit/d99e3b79b9c0bf168a96de9fa67416d2b1633edf))

## 1.1.0 - 2027-01-01

### Features

- Turn on **Skip Proxy Checks on Carrier Networks** in **InternetData Order Check** when shoppers share an IP address with a proxy. This also skips proxies on a carrier’s home connections. The setting starts off. ([`a863d1a`](https://github.com/internetdata/magento-plugin/commit/a863d1a0f5a79162c1f97ab0ebb0186febe96a8d))

### Fixes

- The hosting rule no longer catches orders from a VPN. Select the VPN rule to keep checking those orders. ([`a863d1a`](https://github.com/internetdata/magento-plugin/commit/a863d1a0f5a79162c1f97ab0ebb0186febe96a8d))

## 1.0.1 - 2026-12-25

**Update from 1.0.0.** It placed orders sent through Magento's asynchronous REST API, which is on by default and open to guests, with no check at all, and it stopped every order on a store with Magento's Login as Customer turned off.

### Fixes

- Check an order sent through Magento's asynchronous API as it is sent, and refuse one you would refuse or hold ([`22399bd`](https://github.com/internetdata/magento-plugin/commit/22399bde4206b523dcfb7e25fc670911bab2556a))
- Work on a store without Magento's Login as Customer ([`3855c6f`](https://github.com/internetdata/magento-plugin/commit/3855c6f4b7ec584f1df7a6432acfe9e4bc10ccdd))
- Check a customer's Instant Purchase ([`3855c6f`](https://github.com/internetdata/magento-plugin/commit/3855c6f4b7ec584f1df7a6432acfe9e4bc10ccdd))
- Behind Cloudflare, never take its own address for the buyer's where `CF-Connecting-IP` doesn't reach Magento ([`3855c6f`](https://github.com/internetdata/magento-plugin/commit/3855c6f4b7ec584f1df7a6432acfe9e4bc10ccdd))
- Keep a paid order on hold when its payment module moves it on in the same request ([`3855c6f`](https://github.com/internetdata/magento-plugin/commit/3855c6f4b7ec584f1df7a6432acfe9e4bc10ccdd))

## 1.0.0 - 2026-12-23

### Features

- Refuse, hold or note Magento orders by where their buyers connect from ([`7484314`](https://github.com/internetdata/magento-plugin/commit/74843146026d5c93a1cf8c0fe3358be61e288f6f))
