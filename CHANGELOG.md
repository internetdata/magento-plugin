# Changelog

What each release changed for you, newest first. Each line is a commit's summary, linked to its full description and diff.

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
